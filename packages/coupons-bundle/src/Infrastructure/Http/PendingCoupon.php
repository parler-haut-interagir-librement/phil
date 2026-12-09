<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Infrastructure\Http;

use Phil\CouponsBundle\Domain\Code;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The code a link brought, kept in the visitor's session until the purchase: it survives the sign-in, since Symfony
 * moves the session's values to the new session. The checkout reads it, applies it, then forgets it.
 */
final readonly class PendingCoupon
{
    public const string SESSION_KEY = 'phil_coupons.pending';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    public function keep(Code $code): void
    {
        $this->requests->getSession()->set(self::SESSION_KEY, $code->value);
    }

    /**
     * The code kept, if any: `null` without a request or a session.
     *
     * @phpstan-impure
     */
    public function get(): ?Code
    {
        $request = $this->requests->getCurrentRequest();

        if (!$request instanceof Request || !$request->hasSession()) {
            return null;
        }

        $value = $request->getSession()->get(self::SESSION_KEY);

        return \is_string($value) ? Code::tryFrom($value) : null;
    }

    public function forget(): void
    {
        $request = $this->requests->getCurrentRequest();

        if ($request instanceof Request && $request->hasSession()) {
            $request->getSession()->remove(self::SESSION_KEY);
        }
    }
}
