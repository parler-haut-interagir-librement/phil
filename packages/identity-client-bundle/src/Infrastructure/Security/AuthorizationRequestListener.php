<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Phil\IdentityClientBundle\Application\Contract\ReturnToPolicy;
use Phil\IdentityClientBundle\Application\Elevation\AssuranceLevel;
use Phil\IdentityClientBundle\Application\Elevation\AssuranceLevels;
use Phil\IdentityClientBundle\Application\Event\ElevationRequested;
use Phil\IdentityClientBundle\Application\Event\ReturnToDiscarded;
use Psr\EventDispatcher\EventDispatcherInterface;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Event\OidcAuthorizationRequestEvent;

/**
 * Prepares each authorization request: keeps the validated `return_to` in the session, where the provider never sees
 * it, and asks for the `acr_values` of the elevation under way, or of the level every sign-in has to reach, and for the
 * `auth_time` the levels bound to an age are judged on.
 */
final readonly class AuthorizationRequestListener
{
    public function __construct(
        private ReturnToPolicy $policy,
        private AssuranceLevels $levels,
        private ElevationAttempts $attempts,
        private EventDispatcherInterface $dispatcher,
        private string $parameter,
        private bool $asksForAuthTime,
    ) {
    }

    public function __invoke(OidcAuthorizationRequestEvent $event): void
    {
        $request = $event->getRequest();
        $this->keepReturnTo($request, $event->getFirewallName());
        $this->askForLevel($event, $request);
        if ($this->asksForAuthTime) {
            $this->askForAuthTime($event);
        }
    }

    /**
     * Through the `claims` parameter (OpenID Connect Core 1.0, section 5.5), added to the one the application sends.
     * `max_age` would ask for it too, but would also make the provider authenticate again.
     */
    private function askForAuthTime(OidcAuthorizationRequestEvent $event): void
    {
        $claims = json_decode($event->getParams()['claims'] ?? '{}');
        if (!$claims instanceof stdClass) {
            return;
        }

        $claims->id_token ??= new stdClass();
        if (!$claims->id_token instanceof stdClass) {
            return;
        }

        $claims->id_token->auth_time = ['essential' => true];
        $event->setParam('claims', json_encode($claims, \JSON_THROW_ON_ERROR));
    }

    private function keepReturnTo(Request $request, string $firewall): void
    {
        $query = $request->query->all();
        if (!\array_key_exists($this->parameter, $query)) {
            return;
        }

        $candidate = $query[$this->parameter];
        $target = \is_string($candidate) ? $this->policy->resolve($candidate) : null;
        $key = '_security.'.$firewall.'.target_path';
        if (null === $target) {
            $request->getSession()->remove($key);
            $this->dispatcher->dispatch(new ReturnToDiscarded());

            return;
        }

        $request->getSession()->set($key, $target);
    }

    private function askForLevel(OidcAuthorizationRequestEvent $event, Request $request): void
    {
        $name = $request->attributes->get(AssuranceVoter::REQUEST_ATTRIBUTE);
        $level = \is_string($name) ? $this->levels->get($name) : null;
        $classes = $this->levels->requestedClasses($level);
        if ([] !== $classes) {
            $event->setParam('acr_values', implode(' ', $classes));
        }

        if (!$level instanceof AssuranceLevel) {
            $this->attempts->forget($request->getSession());

            return;
        }

        $this->attempts->begin($request->getSession(), $level->name);
        $this->dispatcher->dispatch(new ElevationRequested($level->name));
    }
}
