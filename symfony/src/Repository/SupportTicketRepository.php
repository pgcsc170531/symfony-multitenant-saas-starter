<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — the support desk: a thread between one business and the platform.
 *
 * Lives in the REGISTRY, not in a business's own database: a ticket is a
 * conversation with us, and the console must read every business's tickets from
 * one place without opening anybody's books.
 *
 * The state is derived from who spoke last, not set by hand:
 *   tenant writes  → `open`     (the platform owes an answer)
 *   console writes → `answered` (the business owes one)
 *   console closes → `closed`   (still readable by the business)
 */
final class SupportTicketRepository
{
    public const STATUSES = ['open', 'answered', 'closed'];

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /** @return array<int,array<string,mixed>> */
    public function forTenant(int $tenantId, int $limit = 50): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM support_tickets WHERE tenant_id = ? ORDER BY updated_datetime DESC, id DESC LIMIT ' . max(1, $limit),
            [$tenantId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function forConsole(string $status = '', int $limit = 100): array
    {
        $sql = 'SELECT * FROM support_tickets WHERE 1 = 1';
        $params = [];

        if (\in_array($status, self::STATUSES, true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }

        return $this->db()->fetchAllAssociative(
            $sql . ' ORDER BY FIELD(status, \'open\', \'answered\', \'closed\'), updated_datetime DESC, id DESC LIMIT ' . max(1, $limit),
            $params
        );
    }

    /** @return array<string,mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM support_tickets WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> */
    public function messages(int $ticketId): array
    {
        return $this->db()->fetchAllAssociative(
            'SELECT * FROM support_messages WHERE ticket_id = ? ORDER BY id ASC',
            [$ticketId]
        );
    }

    /** Open a ticket and its first message in one transaction. */
    public function open(int $tenantId, string $tenantKey, string $subject, string $body, string $email): int
    {
        return $this->db()->transactional(function () use ($tenantId, $tenantKey, $subject, $body, $email): int {
            $now = date('Y-m-d H:i:s');

            $this->db()->insert('support_tickets', [
                'tenant_id' => $tenantId,
                'tenant_key' => substr($tenantKey, 0, 60),
                'subject' => substr($subject, 0, 190),
                'status' => 'open',
                'opened_email' => substr($email, 0, 190),
                'messages' => 1,
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);

            $id = (int) $this->db()->lastInsertId();

            $this->db()->insert('support_messages', [
                'ticket_id' => $id,
                'side' => 'tenant',
                'author_email' => substr($email, 0, 190),
                'body' => $body,
                'created_datetime' => $now,
            ]);

            return $id;
        });
    }

    /** Add a message and move the ticket to the state the answer expects. */
    public function reply(int $ticketId, string $side, string $body, string $email): void
    {
        $this->db()->transactional(function () use ($ticketId, $side, $body, $email): void {
            $now = date('Y-m-d H:i:s');
            $isConsole = $side === 'console';

            $this->db()->insert('support_messages', [
                'ticket_id' => $ticketId,
                'side' => $isConsole ? 'console' : 'tenant',
                'author_email' => substr($email, 0, 190),
                'body' => $body,
                'created_datetime' => $now,
            ]);

            $this->db()->executeStatement(
                'UPDATE support_tickets SET messages = messages + 1, updated_datetime = ?,'
                . ' status = CASE WHEN status = \'closed\' THEN \'closed\' ELSE ? END WHERE id = ?',
                [$now, $isConsole ? 'answered' : 'open', $ticketId]
            );
        });
    }

    public function close(int $ticketId): void
    {
        $this->db()->update('support_tickets', [
            'status' => 'closed',
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $ticketId]);
    }

    /** How many tickets are waiting for the platform to answer. */
    public function waitingCount(): int
    {
        try {
            return (int) $this->db()->fetchOne("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'");
        } catch (\Throwable) {
            return 0;
        }
    }
}
