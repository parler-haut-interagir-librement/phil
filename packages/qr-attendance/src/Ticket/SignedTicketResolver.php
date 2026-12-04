<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use Override;
use Phil\Checkin\Contract\CredentialResolver;
use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\CredentialStatus;
use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;

/**
 * Finds the credential a signed ticket code carries, for the check-in desk: the code is read only when its signature
 * holds under the verifying key it names, and the credential comes back revoked when the revocation list holds it.
 *
 * Any other code — the application's own, a code signed by a key it does not hold, a code altered by one byte — is
 * answered with null, so that the next resolver is asked. Reading a code costs one Ed25519 verification and is bounded
 * by the 512 bytes of a credential code. The resolver keeps nothing between codes: it is safe to share across the
 * requests of a long-running worker.
 */
final readonly class SignedTicketResolver implements CredentialResolver
{
    public const int MAX_KEYS = 16;

    /**
     * @var array<string, VerifyingKey>
     */
    private array $keys;

    /**
     * @param iterable<VerifyingKey> $keys the keys whose codes are accepted: the current one and those replaced whose
     *                                     tickets have not closed yet; 1 to 16, each name once
     *
     * @throws InvalidQrAttendance
     */
    public function __construct(
        iterable $keys,
        private RevocationListInterface $revocations = new RevocationList(),
    ) {
        $byId = [];
        foreach ($keys as $key) {
            if (isset($byId[$key->id->value])) {
                throw InvalidQrAttendance::because(\sprintf('The verifying key "%s" is given twice.', $key->id->value));
            }
            $byId[$key->id->value] = $key;
        }

        if ([] === $byId || \count($byId) > self::MAX_KEYS) {
            throw InvalidQrAttendance::because(\sprintf('A signed ticket resolver holds 1 to %d verifying keys.', self::MAX_KEYS));
        }

        $this->keys = $byId;
    }

    #[Override]
    public function resolve(CredentialCode $code): ?Credential
    {
        if (!str_starts_with($code->value, SignedTicketIssuer::PREFIX)) {
            return null;
        }

        $parts = explode('~', substr($code->value, \strlen(SignedTicketIssuer::PREFIX)));
        if (3 !== \count($parts)) {
            return null;
        }

        [$keyId, $encodedPayload, $encodedSignature] = $parts;
        $key = $this->keys[$keyId] ?? null;
        $payload = Base64Url::decode($encodedPayload);
        $signature = Base64Url::decode($encodedSignature);
        if (!$key instanceof VerifyingKey || null === $payload || null === $signature || !$key->verifies(SignedTicketIssuer::message($keyId, $payload), $signature)) {
            return null;
        }

        $credential = TicketPayload::decode($payload);
        if (!$credential instanceof Credential || !$this->revocations->isRevoked($credential->id)) {
            return $credential;
        }

        return Credential::of(
            $credential->id,
            checkpoints: $credential->checkpoints,
            validFrom: $credential->validFrom,
            validUntil: $credential->validUntil,
            maxEntries: $credential->maxEntries,
            status: CredentialStatus::Revoked,
        );
    }
}
