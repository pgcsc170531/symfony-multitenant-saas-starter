<?php

namespace App\Tenancy;

use App\Http\Json;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A read-only business can look, not write.
 *
 * `Tenant::isReadOnly()` (status not `active` — suspended, provisioning,
 * pending activation) was enforced case by case in some controllers and missed
 * in others: `/api/pos/sale` had no check, so a suspended shop could still take
 * money over the counter. A rule that has to be repeated in 124 write routes
 * will be forgotten again, so it is enforced once, here, for every request.
 *
 * What a read-only shop may still do: sign in and out, switch language, read
 * every screen, and mark its own notifications read. Everything else that is
 * not a GET/HEAD/OPTIONS is refused with the same sentence the per-controller
 * checks already used, so the shop sees one consistent answer.
 *
 * Priority 90: after `TenantSubscriber` (100) has resolved the tenant.
 */
final class TenantReadOnlySubscriber implements EventSubscriberInterface
{
    /** The sentence the till, the API and this guard all print. */
    public const MESSAGE = 'This shop is read-only right now, so nothing can be saved.';

    /**
     * What the client is told so it can open ONE dialogue with a way out of the
     * state, instead of a dead end on the form: `reason` drives the shell's
     * subscription gate, `subscribe_url` is where renewing happens.
     */
    public const META = [
        'reason' => 'subscription_expired',
        'subscribe_url' => '/subscription',
    ];

    /**
     * Writes that are not business data: the door, the language, the bell, the
     * till's heartbeat. Everything else on a read-only business is refused.
     *
     * @var array<int,string>
     */
    private const ALLOWED_PREFIXES = [
        '/auth/',
        '/langswitch',
        '/api/notifications',
        '/notification/mark_all_read',
        '/shop/mark_notification',
        '/api/shop/notifications',
        '/pos/device_ping',
        // Paying for the subscription is the way OUT of read-only: the desk
        // itself must stay reachable while the shop is suspended.
        '/subscription',
    ];

    public function __construct(private readonly TenantContext $context)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => [['onRequest', 90]]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // Reading is always allowed — that is what "read-only" means.
        if (\in_array(strtoupper($request->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        if (!$this->context->isResolved() || !$this->context->isReadOnly()) {
            return;
        }

        $path = strtolower($request->getPathInfo());

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return;
            }
        }

        $event->setResponse(Json::fail(self::MESSAGE, [], Json::FORBIDDEN, self::META));
    }
}
