<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use Phil\Checkin\Credential;
use Phil\Checkin\CredentialCode;
use Phil\Checkin\CredentialStatus;
use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;

/**
 * Writes the code of a ticket that carries its credential signed inside it: `T1~<key>~<payload>~<signature>`, each part
 * in URL-safe base64 without padding but the key's name. A device that holds the {@see VerifyingKey} admits it offline
 * from the moment it is issued, without a manifest entry and without asking the server.
 *
 * The code signs the identifier, the checkpoints, the opening and closing instants and the entries allowed. It never
 * carries the credential's label: a holder's name stays on the server and off the devices; the application adds it
 * when it is online, by a resolver of its own placed before {@see SignedTicketResolver}.
 *
 * The issuer keeps nothing between codes: it is safe to share across the requests of a long-running worker.
 */
final readonly class SignedTicketIssuer
{
    public const string PREFIX = 'T1~';

    public function __construct(
        private SigningKey $key,
    ) {
    }

    /**
     * @throws InvalidQrAttendance when the credential is revoked, opens more than 16 checkpoints, opens or closes out
     *                             of range, or makes a code longer than a credential code may be
     */
    public function issue(Credential $credential): CredentialCode
    {
        if (CredentialStatus::Revoked === $credential->status) {
            throw InvalidQrAttendance::because('A revoked credential gets no signed ticket.');
        }

        $payload = TicketPayload::encode($credential);
        $code = self::PREFIX.$this->key->id->value.'~'.Base64Url::encode($payload).'~'.Base64Url::encode($this->key->sign(self::message($this->key->id->value, $payload)));
        if (\strlen($code) > CredentialCode::MAX_LENGTH) {
            throw InvalidQrAttendance::because(\sprintf('A signed ticket code is at most %d bytes: fewer or shorter checkpoints, or a shorter identifier.', CredentialCode::MAX_LENGTH));
        }

        return CredentialCode::of($code);
    }

    /**
     * What the signature covers: the purpose and version of the code, the key's name and the payload, so that a
     * signature made for anything else with the same key never passes for a ticket.
     *
     * @internal
     */
    public static function message(string $keyId, string $payload): string
    {
        return "phil/qr-attendance ticket v1\0".$keyId."\0".$payload;
    }
}
