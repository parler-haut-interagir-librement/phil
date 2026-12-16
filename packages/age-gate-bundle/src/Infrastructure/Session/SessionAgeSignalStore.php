<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Infrastructure\Session;

use Override;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\AgeSignalStore;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * The visitor's age signal in their Symfony session, for the visit only: it leaves with the session, and is never
 * written on an account.
 */
final readonly class SessionAgeSignalStore implements AgeSignalStore
{
    public const string KEY = 'phil_age_gate.signal';

    public function __construct(
        private RequestStack $requests,
    ) {
    }

    /**
     * A signal the store cannot read back, left by another version, is dropped: the visitor is asked again.
     */
    #[Override]
    public function load(): ?AgeSignal
    {
        $session = $this->openedSession();

        if (!$session instanceof SessionInterface || !$session->has(self::KEY)) {
            return null;
        }

        try {
            return AgeSignal::fromArray($session->get(self::KEY));
        } catch (InvalidAgeSignal) {
            $session->remove(self::KEY);

            return null;
        }
    }

    #[Override]
    public function save(AgeSignal $signal): void
    {
        $this->requests->getSession()->set(self::KEY, $signal->toArray());
    }

    /**
     * The session the visitor already has, if any: reading one they never opened would start it, and make every gated
     * page private to the HTTP caches.
     */
    private function openedSession(): ?SessionInterface
    {
        $request = $this->requests->getMainRequest();

        if (!$request instanceof Request || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        return $session->isStarted() || $request->hasPreviousSession() ? $session : null;
    }
}
