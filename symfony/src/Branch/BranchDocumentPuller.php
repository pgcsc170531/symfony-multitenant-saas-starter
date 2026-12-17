<?php

declare(strict_types=1);

namespace App\Branch;

use App\Tenancy\TenantContext;

/**
 * The receiving side of the GET document API (docs/online/BRANCH_NETWORK.md §6.2).
 *
 * The receiver pulls; the sender never writes into another tenant's database.
 * A pull is idempotent (`stock_transfers.supply_ref` is unique), so a repeated
 * tick or a lost response cannot duplicate a transfer.
 *
 * `pull()` fetches outbound transfer documents from every active link.
 * `pollStatus()` asks each linked receiver what it has confirmed so the sender's
 * own row can move from `dispatched` to `received`.
 */
final class BranchDocumentPuller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly BranchLinkRepository $links,
        private readonly StockTransferRepository $transfers,
        private readonly SupplyRepository $supplies,
        private readonly BranchTransport $transport,
    ) {
    }

    /**
     * Pulls both kinds over each active link:
     *   • transfers — branch links only (grade='group');
     *   • supply    — every active link (independent businesses and branches).
     *
     * @return list<array{link_id:int,peer:string,created:int,updated:int,cancelled:int,error:?string}>
     */
    public function pull(): array
    {
        $myKey = $this->tenant->key();
        $results = [];

        foreach ($this->links->activeDocumentLinks() as $link) {
            $entry = [
                'link_id' => $link['link_id'],
                'peer' => $link['peer_key'],
                'created' => 0,
                'updated' => 0,
                'cancelled' => 0,
                'error' => null,
            ];

            if (!\in_array('documents:read', $link['scopes'], true)) {
                $entry['error'] = 'scope denied';
                $this->transfers->saveSyncError($link['link_id'], $link['peer_key'], $entry['error']);
                $results[] = $entry;

                continue;
            }

            if ($link['url'] === null || trim((string) $link['url']) === '' || $link['token'] === null) {
                $entry['error'] = 'no endpoint';
                $this->transfers->saveSyncError($link['link_id'], $link['peer_key'], $entry['error']);
                $results[] = $entry;

                continue;
            }

            if ($link['grade'] === 'group') {
                $this->pullKind($link, 'transfer', $myKey, $entry);
            }

            $this->pullKind($link, 'supply', $myKey, $entry);

            $results[] = $entry;
        }

        return $results;
    }

    /**
     * @param array{link_id:int,peer_key:string,grade:string,url:?string,token:?string} $link
     * @param array{link_id:int,peer:string,created:int,updated:int,cancelled:int,error:?string} $entry
     */
    private function pullKind(array $link, string $kind, string $myKey, array &$entry): void
    {
        $cursor = $kind === 'transfer'
            ? $this->transfers->cursorFor($link['link_id'])
            : $this->supplies->cursorFor($link['link_id']);

        $url = rtrim((string) $link['url'], '/') . '/api/branch/v1/documents?'
            . http_build_query(['kind' => $kind, 'since' => $cursor, 'limit' => 50], '', '&', PHP_QUERY_RFC3986);

        $responses = $this->transport->send([[
            'id' => $kind,
            'url' => $url,
            'token' => (string) $link['token'],
        ]]);

        $parsed = BranchDocument::pullResponse(
            $responses[$kind] ?? ['status' => 0, 'body' => '', 'error' => 'unreachable']
        );

        if ($parsed['error'] !== null) {
            $entry['error'] ??= $kind . ': ' . $parsed['error'];
            $this->saveError($link, $kind, $parsed['error']);

            return;
        }

        foreach ($parsed['documents'] as $doc) {
            if (!\is_array($doc)) {
                continue;
            }

            try {
                $outcome = $kind === 'transfer'
                    ? $this->transfers->mirrorFromDocument($doc, $link['link_id'], $myKey)
                    : $this->supplies->mirrorFromDocument($doc, $link['link_id'], $myKey);

                if ($outcome === 'created') {
                    $entry['created']++;
                } elseif ($outcome === 'cancelled') {
                    $entry['cancelled']++;
                } else {
                    $entry['updated']++;
                }
            } catch (\Throwable $e) {
                $entry['error'] ??= $kind . ': ' . $e->getMessage();
            }
        }

        $next = $parsed['next_since'] !== '' ? $parsed['next_since'] : $cursor;

        if ($next !== $cursor) {
            if ($kind === 'transfer') {
                $this->transfers->saveCursor($link['link_id'], $link['peer_key'], $next);
            } else {
                $this->supplies->saveCursor($link['link_id'], $link['peer_key'], $next);
            }
        }

        if ($entry['error'] !== null && $kind === 'transfer') {
            $this->transfers->saveSyncError($link['link_id'], $link['peer_key'], $entry['error']);
        }
    }

    /** @param array{link_id:int,peer_key:string} $link */
    private function saveError(array $link, string $kind, string $error): void
    {
        if ($kind === 'transfer') {
            $this->transfers->saveSyncError($link['link_id'], $link['peer_key'], $error);
        } else {
            $this->supplies->saveError($link['link_id'], $link['peer_key'], $error);
        }
    }

    /**
     * @return list<array{link_id:int,peer:string,checked:int,received:int,error:?string}>
     */
    public function pollStatus(): array
    {
        $results = [];

        foreach ($this->links->activeDocumentLinks() as $link) {
            if ($link['grade'] !== 'group') {
                continue;
            }

            $entry = [
                'link_id' => $link['link_id'],
                'peer' => $link['peer_key'],
                'checked' => 0,
                'received' => 0,
                'error' => null,
            ];

            if (!\in_array('status:read', $link['scopes'], true)) {
                $entry['error'] = 'scope denied';
                $this->transfers->touchStatusPoll($link['link_id'], $link['peer_key'], $entry['error']);
                $results[] = $entry;

                continue;
            }

            $pending = $this->transfers->pendingOutbound($link['peer_key']);

            if ($pending === []) {
                $this->transfers->touchStatusPoll($link['link_id'], $link['peer_key'], null);
                $results[] = $entry;

                continue;
            }

            if ($link['url'] === null || trim((string) $link['url']) === '' || $link['token'] === null) {
                $entry['error'] = 'no endpoint';
                $this->transfers->touchStatusPoll($link['link_id'], $link['peer_key'], $entry['error']);
                $results[] = $entry;

                continue;
            }

            $requests = [];

            foreach ($pending as $row) {
                $requests[] = [
                    'id' => (string) $row['id'],
                    'url' => rtrim((string) $link['url'], '/')
                        . '/api/branch/v1/documents/' . rawurlencode((string) $row['ref']) . '/status',
                    'token' => (string) $link['token'],
                ];
            }

            $responses = $this->transport->send($requests);

            foreach ($pending as $row) {
                $entry['checked']++;
                $parsed = BranchDocument::statusResponse(
                    $responses[(string) $row['id']] ?? ['status' => 0, 'body' => '', 'error' => 'unreachable'],
                    (string) $row['ref']
                );

                if ($parsed['error'] !== null) {
                    $entry['error'] ??= $parsed['error'];
                    continue;
                }

                if ($parsed['status'] === 'received') {
                    $this->transfers->markReceived((string) $row['ref'], $parsed['at']);
                    $entry['received']++;
                }
            }

            $this->transfers->touchStatusPoll($link['link_id'], $link['peer_key'], $entry['error']);
            $results[] = $entry;
        }

        return $results;
    }
}
