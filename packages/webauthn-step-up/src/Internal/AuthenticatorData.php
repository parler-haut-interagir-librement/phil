<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

use Phil\WebauthnStepUp\Exception\MalformedInput;

/**
 * The authenticator data of an assertion: the hash of the relying party identifier, the flags, the signature counter,
 * and the authenticator extensions when the flag says so. An assertion carries no attested credential data.
 *
 * @internal
 */
final readonly class AuthenticatorData
{
    public const int USER_PRESENT = 0x01;

    public const int USER_VERIFIED = 0x04;

    public const int BACKED_UP = 0x10;

    public const int ATTESTED_CREDENTIAL = 0x40;

    public const int EXTENSIONS = 0x80;

    public const int MAX_LENGTH = 1024;

    private function __construct(
        public string $rpIdHash,
        public int $flags,
        public int $signCount,
    ) {
    }

    /**
     * @throws MalformedInput when the bytes are cut short, too long, carry a credential, or leave bytes over
     */
    public static function parse(string $bytes): self
    {
        $length = \strlen($bytes);

        if ($length < 37 || $length > self::MAX_LENGTH) {
            throw MalformedInput::because('The authenticator data holds 37 to 1024 bytes.');
        }

        $flags = \ord($bytes[32]);

        if (0 !== ($flags & self::ATTESTED_CREDENTIAL)) {
            throw MalformedInput::because('The authenticator data of an assertion carries no credential.');
        }

        $end = 37;

        if (0 !== ($flags & self::EXTENSIONS)) {
            [, $end] = Cbor::decodeAt($bytes, $end);
        }

        if ($end !== $length) {
            throw MalformedInput::because('The authenticator data holds bytes after its last part.');
        }

        /** @var array{1: int} $count */
        $count = unpack('N', $bytes, 33);

        return new self(substr($bytes, 0, 32), $flags, $count[1]);
    }

    public function has(int $flag): bool
    {
        return 0 !== ($this->flags & $flag);
    }
}
