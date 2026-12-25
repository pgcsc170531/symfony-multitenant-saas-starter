<?php

declare(strict_types=1);

namespace App\Domains;

use App\Repository\TenantDomainRepository;

/**
 * 08 §7 (D3) — reading what an operator pasted into the console's bulk attach.
 *
 * The list comes from a spreadsheet, a support ticket or a mailbox, so it is
 * read generously and reported strictly: one hostname and one business key per
 * line, in either order, separated by a tab, a comma, semicolon or spaces, with
 * a pasted URL accepted on the host side (`https://shopx.com/` is `shopx.com`).
 *
 * Two columns rather than one on purpose: a migration list is never a guess.
 * `shopx.com` alone could belong to three businesses — the operator writes the
 * key, and a line with no key is reported back as `no_key`, never attached to
 * whoever it looked like.
 *
 * Pure: what a line means is the one thing that must not drift, so it is
 * unit-tested without a database or a request.
 */
final class BulkDomainLines
{
    /** Lines an operator can paste that are not rows: comments and blanks. */
    private const SKIP = ['#', '//'];

    /**
     * @return list<array{line:int,host:string,tenant_key:string,error:?string}>
     *                                                        `line` is 1-based, as the textarea numbers it;
     *                                                        `error` is one of no_key|bad_line|bad_host|bad_key
     */
    public static function parse(string $text): array
    {
        $out = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $index => $raw) {
            $line = trim((string) $raw);

            if ($line === '') {
                continue;
            }

            foreach (self::SKIP as $prefix) {
                if (str_starts_with($line, $prefix)) {
                    continue 2;
                }
            }

            [$host, $key, $extra] = self::columns($line);

            $error = null;

            if ($host === '' || $key === '') {
                $error = 'no_key';
            } elseif ($extra) {
                // Three columns and more is a line nobody can read the same way
                // twice: refuse it and let the operator write it plainly, rather
                // than silently attaching to the second word.
                $error = 'bad_line';
            } elseif (!TenantDomainRepository::isValid($host)) {
                $error = 'bad_host';
            } elseif (preg_match('/^[a-z0-9][a-z0-9-]{0,38}[a-z0-9]$|^[a-z0-9]$/', $key) !== 1) {
                $error = 'bad_key';
            }

            $out[] = [
                'line' => $index + 1,
                'host' => $host,
                'tenant_key' => $key,
                'error' => $error,
            ];
        }

        return $out;
    }

    /**
     * The two columns of one line, in whichever order they were typed.
     *
     * @return array{0:string,1:string,2:bool} [host, tenant key, more than two columns?]
     *                                        either column may be '' when missing
     */
    private static function columns(string $line): array
    {
        $parts = array_values(array_filter(
            preg_split('/[\s,;|]+/', $line) ?: [],
            static fn (string $part): bool => $part !== ''
        ));

        if ($parts === []) {
            return ['', '', false];
        }

        $first = TenantDomainRepository::normalise($parts[0]);
        $second = TenantDomainRepository::normalise($parts[1] ?? '');
        $extra = \count($parts) > 2;

        // A hostname has a dot in it and a tenant key never does, so the order
        // does not have to be memorised: `shopx.com  shopx` and `shopx
        // shopx.com` are the same instruction.
        if (str_contains($second, '.') && !str_contains($first, '.')) {
            return [$second, strtolower($first), $extra];
        }

        return [$first, strtolower($second), $extra];
    }
}
