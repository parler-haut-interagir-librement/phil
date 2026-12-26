<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Phil\IdentityClientBundle\Application\Exception\DelegatedSignInRefusedException;
use Phil\IdentityClientBundle\Application\Identity\ActingParty;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Refuses a sign-in whose `act` claim names someone acting for the user, unless the application accepts them; the log
 * and the security token then say who acted.
 *
 * The passport is judged before anything loads its user: a refused sign-in never reaches the provisioner.
 */
final readonly class DelegationGuard
{
    public function __construct(
        private OidcIdToken $idToken,
        private LoggerInterface $logger,
        private bool $accepted,
    ) {
    }

    /**
     * @throws DelegatedSignInRefusedException which fails the sign-in
     */
    public function onPassport(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $actor = $this->actorOf($passport);
        if (!$actor instanceof ActingParty) {
            return;
        }

        if (!$this->accepted || null === $actor->subject) {
            $this->logger->warning('Refused the sign-in of "{subject}": "{actor}" acts for them.', $this->context($passport->getBadge(UserBadge::class)?->getUserIdentifier(), $actor->subject, $actor->issuer));

            throw new DelegatedSignInRefusedException();
        }

        $passport->setAttribute(TokenAttribute::ACTOR, $actor->subject);
        $passport->setAttribute(TokenAttribute::ACTOR_ISSUER, $actor->issuer);
    }

    public function onSignIn(LoginSuccessEvent $event): void
    {
        $token = $event->getAuthenticatedToken();
        $actor = TokenAttribute::string($token, TokenAttribute::ACTOR);
        if (null !== $actor) {
            $this->logger->notice('"{actor}" signed in on behalf of "{subject}".', $this->context($token->getUserIdentifier(), $actor, TokenAttribute::string($token, TokenAttribute::ACTOR_ISSUER)));
        }
    }

    /**
     * Ends the sessions left from when the application accepted them.
     */
    public function onRefreshedUser(CheckRefreshedUserEvent $event): void
    {
        if (!$this->accepted && null !== TokenAttribute::string($event->getToken(), TokenAttribute::ACTOR)) {
            $event->setUserChanged(true, new DelegatedSignInRefusedException());
        }
    }

    /**
     * Whether the ID token of a session, once renewed, names an actor other than the one who signed in. A provider may
     * leave the claim out of a renewed token, which says nothing new.
     */
    public function hasAnotherActor(TokenInterface $token): bool
    {
        $idToken = TokenAttribute::string($token, TokenAttribute::ID_TOKEN);
        $actor = null === $idToken ? null : ActingParty::fromClaims($this->idToken->decode($idToken));

        return $actor instanceof ActingParty && (
            null === $actor->subject
            || $actor->subject !== TokenAttribute::string($token, TokenAttribute::ACTOR)
            || $actor->issuer !== TokenAttribute::string($token, TokenAttribute::ACTOR_ISSUER)
        );
    }

    /**
     * The badge holds the claims of the UserInfo endpoint when they come from there: either place may name the actor.
     */
    private function actorOf(Passport $passport): ?ActingParty
    {
        $tokenData = $passport->getAttribute('oidc_token_data');
        $idToken = \is_array($tokenData) ? ($tokenData['id_token'] ?? null) : null;
        if (!\is_string($idToken)) {
            return null;
        }

        return ActingParty::fromClaims($this->idToken->decode($idToken))
            ?? ActingParty::fromClaims($passport->getBadge(UserBadge::class)?->getAttributes() ?? []);
    }

    /**
     * @return array{subject: ?string, actor: ?string, actor_issuer: ?string}
     */
    private function context(?string $subject, ?string $actor, ?string $issuer): array
    {
        return ['subject' => $subject, 'actor' => $actor, 'actor_issuer' => $issuer];
    }
}
