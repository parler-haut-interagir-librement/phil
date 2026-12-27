<?php

declare(strict_types=1);

namespace Phil\Webauthn;

use JsonException;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\Exception\VerificationFailed;

/**
 * The client data the browser signs over: the ceremony, the challenge and the origin. A `crossOrigin` member other
 * than `false`, or a `topOrigin` member whatever its value, counts as a cross-origin frame: browsers write `topOrigin`
 * only there.
 */
final readonly class ClientData
{
    public const string CREATE = 'webauthn.create';

    public const string GET = 'webauthn.get';

    public const int MAX_LENGTH = 4096;

    /** The deepest nesting read, scalars counted. */
    public const int MAX_DEPTH = 4;

    private function __construct(
        public string $type,
        public string $challenge,
        public string $origin,
        public bool $crossOrigin,
    ) {
    }

    /**
     * @throws MalformedInput when the bytes are not the JSON object of client data
     */
    public static function parse(string $json): self
    {
        if (\strlen($json) > self::MAX_LENGTH) {
            throw MalformedInput::because('The client data is too long.');
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MalformedInput::because('The client data is not JSON.');
        }

        if (!\is_array($data) || !\is_string($data['type'] ?? null) || !\is_string($data['challenge'] ?? null) || !\is_string($data['origin'] ?? null)) {
            throw MalformedInput::because('The client data has a type, a challenge and an origin.');
        }

        return new self($data['type'], $data['challenge'], $data['origin'], false !== ($data['crossOrigin'] ?? false) || \array_key_exists('topOrigin', $data));
    }

    /**
     * @param string       $challenge the challenge issued, in base64url as the browser copies it
     * @param list<string> $origins
     *
     * @throws VerificationFailed when the client data is of another ceremony, signs another challenge, or comes from
     *                            a cross-origin frame or an origin that is not allowed
     */
    public function assert(string $type, string $challenge, array $origins): void
    {
        if ($this->type !== $type) {
            throw VerificationFailed::because('The client data is of another ceremony.');
        }

        if (!hash_equals($challenge, $this->challenge)) {
            throw VerificationFailed::because('The client data signs another challenge.');
        }

        if ($this->crossOrigin || !\in_array($this->origin, $origins, true)) {
            throw VerificationFailed::because('The client data comes from an origin that is not allowed.');
        }
    }
}
