<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * 08 §5 (D3) — `tenant_domains.last_error` as a sentence in the reader's own
 * language.
 *
 * The column stores a **code**, not prose: `not_found`, `points_to:1.2.3.4`,
 * `other_ip:1.2.3.4`. A code is what the verifier can honestly write and what
 * the next run can overwrite; a sentence belongs to the reader, and which
 * sentence depends on who is reading — the owner on their French screen, the
 * operator in the console.
 *
 * Both screens go through here, so a code printed raw anywhere is a bug and
 * there is one place to add the next code.
 */
final class DomainErrorText
{
    /**
     * The translation key and its variables for a stored code.
     *
     * @return array{key:string,vars:array<string,string>}
     */
    public static function fromCode(?string $code): array
    {
        $code = (string) $code;

        if (str_starts_with($code, 'points_to:')) {
            return ['key' => 'domain_msg_points_to', 'vars' => ['{target}' => substr($code, 10)]];
        }

        if (str_starts_with($code, 'other_ip:')) {
            return ['key' => 'domain_msg_other_ip', 'vars' => ['{ip}' => substr($code, 9)]];
        }

        return ['key' => 'domain_msg_not_found_dns', 'vars' => []];
    }
}
