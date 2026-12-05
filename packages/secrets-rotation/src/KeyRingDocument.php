<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateTimeImmutable;
use JsonException;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use SodiumException;

/**
 * A key ring as a JSON document, for a store: its materials in base64, its moments to the microsecond. A document
 * holds 256 KiB at most and is read strictly: an unknown field, a wrong type or a broken rule refuses it.
 */
final class KeyRingDocument
{
    public const int FORMAT = 1;

    public const int MAX_BYTES = 262_144;

    private const string MOMENT = 'Y-m-d\TH:i:s.uP';

    private const array RING_FIELDS = ['format', 'secret', 'revision', 'nextVersion', 'keys'];

    private const array KEY_FIELDS = ['version', 'state', 'material', 'createdAt', 'stagedAt', 'promotedAt', 'demotedAt', 'compromisedAt'];

    public static function encode(KeyRing $ring): string
    {
        $keys = [];

        foreach ($ring->keys() as $key) {
            $keys[] = [
                'version' => $key->version,
                'state' => $key->state->value,
                'material' => sodium_bin2base64($key->material(), \SODIUM_BASE64_VARIANT_ORIGINAL),
                'createdAt' => $key->createdAt->format(self::MOMENT),
                'stagedAt' => $key->stagedAt?->format(self::MOMENT),
                'promotedAt' => $key->promotedAt?->format(self::MOMENT),
                'demotedAt' => $key->demotedAt?->format(self::MOMENT),
                'compromisedAt' => $key->compromisedAt?->format(self::MOMENT),
            ];
        }

        return json_encode(
            ['format' => self::FORMAT, 'secret' => $ring->secret, 'revision' => $ring->revision, 'nextVersion' => $ring->nextVersion, 'keys' => $keys],
            \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES,
        )."\n";
    }

    /**
     * @throws InvalidKeyRing
     */
    public static function decode(string $document): KeyRing
    {
        if (\strlen($document) > self::MAX_BYTES) {
            throw InvalidKeyRing::because(\sprintf('a key ring document holds %d bytes at most', self::MAX_BYTES));
        }

        try {
            $data = json_decode($document, true, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidKeyRing::because('the key ring document is not JSON: '.$jsonException->getMessage());
        }

        $data = self::fields($data, self::RING_FIELDS, 'the key ring document');

        if (self::FORMAT !== $data['format']) {
            throw InvalidKeyRing::because(\sprintf('the key ring document is in format %d', self::FORMAT));
        }

        if (!\is_string($data['secret']) || !\is_int($data['revision']) || !\is_int($data['nextVersion']) || !\is_array($data['keys']) || !array_is_list($data['keys'])) {
            throw InvalidKeyRing::because('the key ring document holds a secret name, a revision, a next version and a list of keys');
        }

        $keys = [];

        foreach ($data['keys'] as $index => $entry) {
            $keys[] = self::key($entry, $index);
        }

        return new KeyRing($data['secret'], $data['revision'], $keys, $data['nextVersion']);
    }

    private static function key(mixed $entry, int $index): Key
    {
        $entry = self::fields($entry, self::KEY_FIELDS, \sprintf('key %d of the document', $index));
        $state = \is_string($entry['state']) ? KeyState::tryFrom($entry['state']) : null;
        $material = \is_string($entry['material']) ? self::material($entry['material']) : false;

        if (!\is_int($entry['version']) || null === $state || false === $material) {
            throw InvalidKeyRing::because(\sprintf('key %d of the document holds a version, a state and a base64 material', $index));
        }

        $createdAt = self::moment($entry['createdAt'], $index) ?? throw InvalidKeyRing::because(\sprintf('key %d of the document holds its creation moment', $index));

        return new Key(
            $entry['version'],
            $state,
            $material,
            $createdAt,
            self::moment($entry['stagedAt'], $index),
            self::moment($entry['promotedAt'], $index),
            self::moment($entry['demotedAt'], $index),
            self::moment($entry['compromisedAt'], $index),
        );
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, mixed>
     */
    private static function fields(mixed $data, array $names, string $what): array
    {
        if (!\is_array($data)) {
            throw InvalidKeyRing::because($what.' is an object');
        }

        $keys = array_keys($data);
        sort($keys);
        $expected = $names;
        sort($expected);

        if ($expected !== $keys) {
            throw InvalidKeyRing::because(\sprintf('%s holds exactly the fields %s', $what, implode(', ', $names)));
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private static function material(string $base64): string|false
    {
        try {
            return sodium_base642bin($base64, \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (SodiumException) {
            return false;
        }
    }

    private static function moment(mixed $value, int $index): ?DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $moment = \is_string($value) ? DateTimeImmutable::createFromFormat(self::MOMENT, $value) : false;

        if (false === $moment || $moment->format(self::MOMENT) !== $value) {
            throw InvalidKeyRing::because(\sprintf('key %d of the document holds a moment that is not of the form %s', $index, self::MOMENT));
        }

        return $moment;
    }
}
