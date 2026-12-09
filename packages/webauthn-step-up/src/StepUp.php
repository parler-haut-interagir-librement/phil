<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use Phil\WebauthnStepUp\Contract\ChallengeStore;
use Phil\WebauthnStepUp\Contract\ConfirmationStore;
use Phil\WebauthnStepUp\Contract\CredentialSource;
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\Exception\NoPasskey;
use Phil\WebauthnStepUp\Exception\Refused;
use Phil\WebauthnStepUp\Internal\AssertionResponse;
use Phil\WebauthnStepUp\Internal\AuthenticatorData;
use Phil\WebauthnStepUp\Internal\Base64Url;
use Phil\WebauthnStepUp\Internal\ClientData;
use Psr\Clock\ClockInterface;

/**
 * Passkey confirmation before a sensitive action, for a person who is already signed in.
 *
 * `options()` gives the options of `navigator.credentials.get()` for one action: a challenge made of 16 random bytes
 * and the digest of the action, the person's passkeys, and user verification required — touching a key is not enough.
 * `confirm()` reads the browser's answer and checks, in order: that the challenge was issued for this person and this
 * action and is used once within the timeout, the client data (a `webauthn.get` ceremony, the challenge, an allowed
 * origin, no cross-origin frame), the authenticator data (the hash of the relying party identifier, the user present
 * and verified), that the passkey is one of the person's, the user handle when both sides know it, the signature over
 * the authenticator data and the hash of the client data, and a counter that moves forward when the authenticator
 * keeps one. Any failure is the same `Refused`, so that a page tells nothing an attacker could use.
 *
 * `isConfirmed()` tells whether the action holds a confirmation fresh enough for its `maxAge`; `spend()` uses up the
 * confirmation of an action, the gate of an action confirmed for each use.
 */
final readonly class StepUp
{
    public function __construct(
        private RelyingParty $relyingParty,
        private CredentialSource $credentials,
        private ChallengeStore $challenges,
        private ConfirmationStore $confirmations,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The options of `navigator.credentials.get()`, as `PublicKeyCredential.parseRequestOptionsFromJSON()` reads them.
     *
     * @return array{challenge: string, rpId: string, timeout: int, allowCredentials: list<array{type: string, id: string}>, userVerification: string}
     *
     * @throws NoPasskey when the person has no passkey to confirm with
     */
    public function options(string $user, SensitiveAction $action): array
    {
        $credentials = $this->credentials->credentialsOf($user);

        if ([] === $credentials) {
            throw NoPasskey::none();
        }

        $challenge = Base64Url::encode(random_bytes(16).$action->digest());
        $this->challenges->put($this->key($user, $action), $this->now().' '.$challenge);

        return [
            'challenge' => $challenge,
            'rpId' => $this->relyingParty->id,
            'timeout' => 1000 * $this->relyingParty->timeout,
            'allowCredentials' => array_map(static fn (StoredCredential $credential): array => ['type' => 'public-key', 'id' => Base64Url::encode($credential->id)], $credentials),
            'userVerification' => 'required',
        ];
    }

    /**
     * Verifies the browser's answer, the JSON of `PublicKeyCredential.toJSON()`, and keeps the confirmation.
     *
     * @throws Refused when the challenge expired or the answer does not hold
     */
    public function confirm(string $user, SensitiveAction $action, string $responseJson): Confirmation
    {
        $challenge = $this->takeChallenge($user, $action);

        try {
            $response = AssertionResponse::parse($responseJson);
            $clientData = ClientData::parse($response->clientDataJson);
            $data = AuthenticatorData::parse($response->authenticatorData);
        } catch (MalformedInput $malformedInput) {
            throw Refused::refused($malformedInput->getMessage());
        }

        if ('webauthn.get' !== $clientData->type || !hash_equals($challenge, $clientData->challenge)) {
            throw Refused::refused('The client data answers another ceremony or another challenge.');
        }

        if (!$this->relyingParty->allows($clientData->origin) || $clientData->crossOrigin) {
            throw Refused::refused('The client data comes from an origin that is not allowed.');
        }

        if (!hash_equals(hash('sha256', $this->relyingParty->id, true), $data->rpIdHash)) {
            throw Refused::refused('The answer is for another relying party.');
        }

        if (!$data->has(AuthenticatorData::USER_PRESENT) || !$data->has(AuthenticatorData::USER_VERIFIED)) {
            throw Refused::refused('The person was not present and verified.');
        }

        $credential = $this->credential($user, $response->credentialId);

        if (null !== $response->userHandle && null !== $credential->userHandle && !hash_equals($credential->userHandle, $response->userHandle)) {
            throw Refused::refused('The passkey answers for another user handle.');
        }

        if (!$credential->publicKey->verify($response->authenticatorData.hash('sha256', $response->clientDataJson, true), $response->signature)) {
            throw Refused::refused('The signature of the passkey does not verify.');
        }

        if (($data->signCount > 0 || $credential->signCount > 0) && $data->signCount <= $credential->signCount) {
            throw Refused::refused('The counter of the passkey went back: the authenticator may be cloned.');
        }

        $this->credentials->recordUse($user, $credential->id, $data->signCount);
        $confirmation = new Confirmation($user, $action->digest(), $this->now(), $credential->id, $data->has(AuthenticatorData::BACKED_UP));
        $this->confirmations->save($confirmation);

        return $confirmation;
    }

    /**
     * Whether the person confirmed this action, with these parameters, recently enough for its `maxAge`.
     */
    public function isConfirmed(string $user, SensitiveAction $action): bool
    {
        $confirmation = $this->confirmations->find($user, $action->digest());

        return $confirmation instanceof Confirmation && $action->isFresh($confirmation->confirmedAt, $this->now());
    }

    /**
     * Uses up the confirmation of the action: whether a fresh one was there. An action confirmed for each use calls it
     * as its gate, just before it acts, so that one confirmation never serves twice, even to two requests at once when
     * the store's `consume()` is atomic.
     */
    public function spend(string $user, SensitiveAction $action): bool
    {
        $confirmation = $this->confirmations->consume($user, $action->digest());

        return $confirmation instanceof Confirmation && $action->isFresh($confirmation->confirmedAt, $this->now());
    }

    private function takeChallenge(string $user, SensitiveAction $action): string
    {
        $stored = explode(' ', $this->challenges->take($this->key($user, $action)) ?? '', 2);

        if (2 !== \count($stored) || 1 !== preg_match('/^[0-9]{1,19}$/D', $stored[0])) {
            throw Refused::expired();
        }

        $age = $this->now() - (int) $stored[0];

        if ($age < 0 || $age > $this->relyingParty->timeout) {
            throw Refused::expired();
        }

        return $stored[1];
    }

    private function credential(string $user, string $id): StoredCredential
    {
        foreach ($this->credentials->credentialsOf($user) as $credential) {
            if (hash_equals($credential->id, $id)) {
                return $credential;
            }
        }

        throw Refused::refused("The passkey is not one of the person's.");
    }

    /**
     * The key of a challenge: a digest of the person and the action, so that a store keeps neither in clear.
     */
    private function key(string $user, SensitiveAction $action): string
    {
        return Base64Url::encode(hash('sha256', \strlen($user).':'.$user.$action->digest(), true));
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
