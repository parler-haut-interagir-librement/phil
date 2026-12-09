<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Internal;

use JsonException;
use Phil\Webauthn\Base64Url;
use Phil\Webauthn\Exception\MalformedInput;

/**
 * The browser's answer to `navigator.credentials.get()`, as `PublicKeyCredential.toJSON()` writes it: the credential
 * identifier and the four members of the assertion, base64url-decoded. The JSON is read with bounds before anything
 * is decoded.
 *
 * @internal
 */
final readonly class AssertionResponse
{
    public const int MAX_LENGTH = 16_384;

    public const int MAX_CREDENTIAL_ID = 1023;

    public const int MAX_SIGNATURE = 1024;

    /** The deepest nesting read, scalars counted: room for the client extension results, such as `prf`. */
    public const int MAX_DEPTH = 8;

    private function __construct(
        public string $credentialId,
        public string $clientDataJson,
        public string $authenticatorData,
        public string $signature,
        public ?string $userHandle,
    ) {
    }

    /**
     * @throws MalformedInput when the JSON is too long, not an assertion of a public key credential, or a member is
     *                        not canonical base64url or out of bounds
     */
    public static function parse(string $json): self
    {
        if (\strlen($json) > self::MAX_LENGTH) {
            throw MalformedInput::because('The answer is too long.');
        }

        try {
            $data = json_decode($json, true, self::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MalformedInput::because('The answer is not JSON.');
        }

        if (!\is_array($data) || 'public-key' !== ($data['type'] ?? null) || !\is_array($data['response'] ?? null)) {
            throw MalformedInput::because('The answer is the JSON of a public key credential.');
        }

        $id = self::bytes($data, 'rawId');
        $response = $data['response'];
        $userHandle = $response['userHandle'] ?? null;

        if ('' === $id || \strlen($id) > self::MAX_CREDENTIAL_ID || self::bytes($data, 'id') !== $id) {
            throw MalformedInput::because('The credential identifier is empty, too long, or given twice differently.');
        }

        $signature = self::bytes($response, 'signature');

        if ('' === $signature || \strlen($signature) > self::MAX_SIGNATURE) {
            throw MalformedInput::because('The signature is empty or too long.');
        }

        return new self(
            $id,
            self::bytes($response, 'clientDataJSON'),
            self::bytes($response, 'authenticatorData'),
            $signature,
            null === $userHandle ? null : self::bytes($response, 'userHandle'),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function bytes(array $data, string $member): string
    {
        $value = $data[$member] ?? null;

        if (!\is_string($value)) {
            throw MalformedInput::because(\sprintf('The answer has no member %s.', $member));
        }

        return Base64Url::decode($value);
    }
}
