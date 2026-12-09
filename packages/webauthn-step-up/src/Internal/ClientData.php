<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

use JsonException;
use Phil\WebauthnStepUp\Exception\MalformedInput;

/**
 * The client data of an assertion, which the authenticator signs over: the ceremony, the challenge and the origin.
 *
 * @internal
 */
final readonly class ClientData
{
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

        return new self($data['type'], $data['challenge'], $data['origin'], false !== ($data['crossOrigin'] ?? false));
    }
}
