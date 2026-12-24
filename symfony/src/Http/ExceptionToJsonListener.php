<?php

namespace App\Http;

use App\Health\ErrorLog;
use App\Tenancy\RegistryUnavailableException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Nothing escapes as HTML. Every exception becomes the JSON envelope with an
 * honest status code and a correlation id (docs 01 §2 rule 7).
 *
 * The stack trace goes to the log, never to the browser — and never into the
 * response body, which is how a PHP notice once broke a cash sale in CI3.
 */
final class ExceptionToJsonListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ErrorLog $errors,
        private readonly bool $debug = false,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => [['onKernelException', 0]]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();
        $trace = bin2hex(random_bytes(6));

        $status = Json::SERVER_ERROR;
        if ($e instanceof Refusal) {
            $status = $e->status();
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode() ?: Json::SERVER_ERROR;
        } elseif ($e instanceof RegistryUnavailableException) {
            $status = Json::UNAVAILABLE;
        }

        $this->logger->error(sprintf(
            'Unhandled exception [%s] trace=%s status=%d: %s (%s:%d)',
            $trace,
            '',
            $status,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ), ['trace' => $trace, 'status' => $status, 'exception' => $e]);

        // A server failure is one row in the console's health table. 4xx are
        // the app doing its job (a refused permission, a missing route) — they
        // would drown the real problems.
        if ($status >= 500) {
            $this->errors->record($e, $event->getRequest(), $status);
        }

        $message = '';
        if ($e instanceof Refusal) {
            // Written for the operator: pass it through untouched.
            $message = $e->getMessage();
        } elseif ($status >= 500) {
            // 5xx details are for the log. The user gets an honest, actionable line.
            $message = (string) ($e instanceof HttpExceptionInterface ? $e->getMessage() : '');
        } elseif ($status < 400) {
            $message = (string) $e->getMessage();
        } else {
            // 4xx reaches the screen verbatim, so a framework sentence like
            // `No route found for "GET http://…"` must never be what the operator
            // reads. Known statuses get a plain-English line; anything else keeps
            // the exception text, which for our own HttpExceptions is written for
            // a human on purpose.
            $message = self::plainMessage($status) ?? (string) $e->getMessage();
        }

        $meta = ['trace' => $trace];

        // In dev the operator-facing sentence alone is not enough to fix a bug.
        // The class, file and line go into `meta.debug` — never into `message`,
        // and never at all when debug is off.
        if ($this->debug) {
            $meta['debug'] = [
                'class' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'previous' => $e->getPrevious()?->getMessage(),
            ];
        }

        // A BROWSER gets a page, an API call gets the envelope. Before this, a
        // mistyped URL answered with raw JSON in the tab — technically honest,
        // useless to a cashier, and it looked like the app had crashed.
        if (!$this->wantsJson($event)) {
            $event->setResponse(new Response($this->html($status, $message), $status, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-Trace' => $trace,
            ]));
            $event->stopPropagation();

            return;
        }

        $event->setResponse(Json::fail($message, [], $status, $meta));
        $event->stopPropagation();
    }

    /** Is this an API call (or an explicit JSON request) rather than a screen? */
    private function wantsJson(ExceptionEvent $event): bool
    {
        $request = $event->getRequest();

        if ($request === null) {
            return true;
        }

        if (str_starts_with($request->getPathInfo(), '/api/')) {
            return true;
        }

        if ($request->isXmlHttpRequest()) {
            return true;
        }

        return str_contains((string) $request->headers->get('Accept', ''), 'application/json');
    }

    /** The smallest honest page: the status, the sentence, and a way back. */
    private function html(int $status, string $message): string
    {
        $title = htmlspecialchars($message !== '' ? $message : 'Something went wrong', ENT_QUOTES);
        $code = (string) $status;

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $code . ' — ' . $title . '</title>'
            . '<style>body{font-family:ui-sans-serif,system-ui,sans-serif;background:#f8fafc;color:#0f172a;'
            . 'display:grid;place-items:center;min-height:100vh;margin:0;padding:24px}'
            . 'main{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;max-width:420px;'
            . 'box-shadow:0 1px 2px rgba(15,23,42,.06)}h1{font-size:34px;margin:0 0 6px;color:#0f766e}'
            . 'p{margin:0 0 18px;line-height:1.5}a{display:inline-block;background:#0f766e;color:#fff;'
            . 'text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:600;font-size:14px}</style>'
            . '</head><body><main><h1>' . $code . '</h1><p>' . $title . '</p>'
            . '<a href="/dashboard">Back to the dashboard</a></main></body></html>';
    }

    /** A 4xx line that makes sense to a cashier, or null when we have none. */
    private static function plainMessage(int $status): ?string
    {
        return match ($status) {
            Json::BAD_REQUEST => 'That request could not be understood.',
            Json::UNAUTHENTICATED => 'Your session has ended. Sign in again to continue.',
            Json::FORBIDDEN => 'You do not have permission to do that.',
            Json::NOT_FOUND => 'That page or record does not exist.',
            Json::CONFLICT => 'Someone else changed this record first — reload and try again.',
            default => null,
        };
    }
}
