<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * The smallest outbound-mail seam the port has.
 *
 * The legacy app used CodeIgniter's Email library, whose default transport was
 * PHP's `mail()` (no SMTP settings exist in the product's own configuration).
 * The port keeps that behaviour: hand the composed message to `mail()` and say
 * whether the transport accepted it. A development box without sendmail returns
 * false instead of throwing, so the till still gets a truthful JSON answer.
 */
final class Mailer
{
    public function send(string $to, string $subject, string $html, string $fromName, string $fromEmail): bool
    {
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
        ]);

        return @mail($to, $subject, $html, $headers);
    }
}
