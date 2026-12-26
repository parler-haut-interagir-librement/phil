<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Oidc;

use DateInterval;
use DateTimeImmutable;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;
use Phil\IdentityProviderBundle\Application\Event\IdentityEventType;
use Phil\IdentityProviderBundle\Application\Journal;
use Phil\IdentityProviderBundle\Domain\Contract\ClientRepository;
use Phil\IdentityProviderBundle\Domain\Contract\GrantRepository;
use Phil\IdentityProviderBundle\Domain\Contract\SecondFactorRepository;
use Phil\IdentityProviderBundle\Domain\Encoding\Base64Url;
use Phil\IdentityProviderBundle\Domain\Exception\AuthorizationError;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\AuthorizationCode;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Client;
use Phil\IdentityProviderBundle\Domain\Model\Oidc\Consent;
use Phil\IdentityProviderBundle\Domain\Oidc\AuthorizationRequest;
use Phil\IdentityProviderBundle\Domain\Oidc\AuthorizationRequestParser;
use Phil\IdentityProviderBundle\Domain\Oidc\QueryString;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The authorization endpoint's decisions: the request read by `AuthorizationRequestParser`, the consent each account
 * gives each client — none asked of a first-party client —, and the code issued once the person is signed in and
 * consented, sent back with the state and the issuer (RFC 9207). When the person acts for another account, the code
 * is about that account and names its actors; a chain the application no longer allows, or longer than the limit, is
 * `access_denied`. Both consent then: the person who acts, on the consent page, and the account acted for, which must
 * have consented to the client itself — else `consent_required`.
 */
final readonly class Authorization
{
    private AuthorizationRequestParser $parser;

    /** The methods that prove a second factor, one-time codes and passkeys. */
    private const array SECOND_FACTORS = ['otp', 'hwk', 'swk', 'mfa', 'sms'];

    private Actors $actors;

    public function __construct(
        private ClientRepository $clients,
        private GrantRepository $grants,
        private ProviderSettings $settings,
        private ClockInterface $clock,
        private Journal $journal,
        ?Delegations $delegations = null,
        private ?SecondFactorRepository $secondFactors = null,
    ) {
        $this->parser = new AuthorizationRequestParser($settings->scopes, $settings->nonceWithoutPkce);
        $this->actors = new Actors($delegations, $settings->actorChainLimit);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public function parse(array $query): AuthorizationRequest
    {
        return $this->parser->parse($query, $this->clients->get(...));
    }

    public function client(AuthorizationRequest $request): Client
    {
        return $this->clients->get($request->clientId) ?? throw AuthorizationError::shown('invalid_client', 'The client is unknown.');
    }

    public function needsConsent(Account $account, AuthorizationRequest $request): bool
    {
        if ($request->prompts('consent')) {
            return true;
        }

        return !$this->consented($account->id(), $request);
    }

    public function grantConsent(Account $account, AuthorizationRequest $request): void
    {
        $now = $this->clock->now();
        $consent = $this->clients->consent($account->id(), $request->clientId);

        if (!$consent instanceof Consent) {
            $consent = Consent::grant($account->id(), $request->clientId, $request->scopes, $now);
        } else {
            $consent->extend($request->scopes, $now);
        }

        $this->clients->saveConsent($consent);
        $this->journal->record(IdentityEventType::ConsentGranted, $account->id(), ['client' => $request->clientId]);
    }

    /**
     * @return list<Consent>
     */
    public function consentsOf(Account $account): array
    {
        return $this->clients->consentsOf($account->id());
    }

    /**
     * Withdraws the consent given to a client and revokes its codes and tokens, those included where the account acts for
     * another.
     */
    public function withdrawConsent(Account $account, string $clientId): void
    {
        $consent = $this->clients->consent($account->id(), $clientId);

        if ($consent instanceof Consent) {
            $this->clients->removeConsent($consent);
        }

        new GrantRevocation($this->grants, $this->settings)->revokeAll($account->id(), $this->clock->now(), $clientId);

        $this->journal->record(IdentityEventType::ConsentWithdrawn, $account->id(), ['client' => $clientId]);
    }

    /**
     * The address the person goes back to, with a new code.
     *
     * @param list<string> $methods
     */
    public function issueCode(AuthorizationRequest $request, Account $account, DateTimeImmutable $authTime, array $methods, ?string $sessionId): string
    {
        // The firewall asks for the second factor before this page; a firewall that forgot to gives no code all the same.
        if ([] === array_intersect($methods, self::SECOND_FACTORS) && true === $this->secondFactors?->totp($account->id())?->isConfirmed()) {
            return $this->errorRedirect($request, 'access_denied');
        }

        $now = $this->clock->now();
        [$subject, $actors] = $this->actors->of($account->id(), $sessionId);

        if (!$this->actors->hold($subject, $actors, $now)) {
            return $this->errorRedirect($request, 'access_denied');
        }

        // The person who acts consented on the page; the account acted for must have consented on its own.
        if ([] !== $actors && !$this->consented($subject, $request)) {
            return $this->errorRedirect($request, 'consent_required');
        }

        $code = Base64Url::encode(random_bytes(32));
        $this->grants->saveCode(AuthorizationCode::issue(
            $code,
            $request->clientId,
            $subject,
            $request->redirectUri,
            $request->scopes,
            $request->nonce,
            $request->codeChallenge,
            $authTime,
            $methods,
            $sessionId,
            new Ulid()->toBase32(),
            $now->add(new DateInterval(\sprintf('PT%dS', $this->settings->codeLifetime))),
            $actors,
        ));

        return QueryString::append($request->redirectUri, array_filter(['code' => $code, 'state' => $request->state, 'iss' => $this->settings->issuer], static fn (?string $value): bool => null !== $value));
    }

    /**
     * The address an error goes back to, for `prompt=none` that cannot be answered without the person.
     */
    public function errorRedirect(AuthorizationRequest $request, string $error): string
    {
        return QueryString::append($request->redirectUri, array_filter(['error' => $error, 'state' => $request->state, 'iss' => $this->settings->issuer], static fn (?string $value): bool => null !== $value));
    }

    /**
     * Whether the account's consent covers the scopes of the request; always for a first-party client.
     */
    private function consented(string $accountId, AuthorizationRequest $request): bool
    {
        return $this->client($request)->isFirstParty() || ($this->clients->consent($accountId, $request->clientId)?->covers($request->scopes) ?? false);
    }
}
