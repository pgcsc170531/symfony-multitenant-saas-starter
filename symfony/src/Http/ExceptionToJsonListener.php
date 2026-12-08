<?php

namespace App\Http;

use App\Tenancy\RegistryUnavailableException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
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

        $event->setResponse(Json::fail($message, [], $status, $meta));
        $event->stopPropagation();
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
