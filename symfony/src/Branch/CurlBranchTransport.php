<?php

declare(strict_types=1);

namespace App\Branch;

/**
 * curl_multi as the branch transport.
 *
 * Deliberate choices:
 *  • a short connect timeout and a hard total timeout — the report must never
 *    wait on a branch (docs/online/BRANCH_NETWORK.md §6.4);
 *  • no redirect following: a 302 could carry the bearer token to another host;
 *  • TLS verification stays on;
 *  • `*.localhost` is resolved to 127.0.0.1 for the development stack, where the
 *    container has no DNS entry for `acme.localhost`. Production hosts resolve
 *    normally and never take this path.
 */
final class CurlBranchTransport implements BranchTransport
{
    public function send(array $requests, int $timeoutMs = 4000): array
    {
        if ($requests === []) {
            return [];
        }

        $multi = curl_multi_init();
        $handles = [];

        foreach ($requests as $request) {
            $headers = [
                'Accept: application/json',
                'User-Agent: Salepoint-Branch/1',
                'Authorization: Bearer ' . $request['token'],
            ];

            $ch = curl_init($request['url']);

            if ($ch === false) {
                continue;
            }

            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT_MS => min(2000, $timeoutMs),
                CURLOPT_TIMEOUT_MS => $timeoutMs,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING => '',
            ]);

            $resolve = $this->localhostResolve($request['url']);

            if ($resolve !== null) {
                curl_setopt($ch, CURLOPT_RESOLVE, [$resolve]);
            }

            curl_multi_add_handle($multi, $ch);
            $handles[$request['id']] = $ch;
        }

        $running = null;

        do {
            $status = curl_multi_exec($multi, $running);

            if ($running > 0) {
                curl_multi_select($multi, 0.25);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $out = [];

        // The per-handle curl_errno() is 0 for a failed multi transfer; the code
        // lives in the multi completion message (`result`).
        $completed = [];

        while (($info = curl_multi_info_read($multi)) !== false) {
            if (($info['msg'] ?? 0) === CURLMSG_DONE) {
                $completed[spl_object_id($info['handle'])] = (int) $info['result'];
            }
        }

        foreach ($handles as $id => $ch) {
            $body = curl_multi_getcontent($ch);
            $result = $completed[spl_object_id($ch)] ?? 0;

            $out[$id] = [
                'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
                'body' => \is_string($body) ? $body : '',
                'error' => $result !== 0 ? (curl_error($ch) ?: curl_strerror($result)) : null,
            ];

            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }

        curl_multi_close($multi);

        return $out;
    }

    /** `https://acme.localhost:8091/...` → `acme.localhost:8091:127.0.0.1`. */
    private function localhostResolve(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $port = parse_url($url, PHP_URL_PORT);

        if (!\is_string($host) || !str_ends_with(strtolower($host), '.localhost')) {
            return null;
        }

        $port = \is_int($port) ? $port : ($scheme === 'https' ? 443 : 80);

        return $host . ':' . $port . ':127.0.0.1';
    }
}
