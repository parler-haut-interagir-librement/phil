<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use LogicException;
use Phil\SecretsRotation\Exception\InvalidKeyRing;

/**
 * The ordered keys of one secret: the current key, the staged one, the previous ones from the newest to the oldest,
 * and the pending one.
 *
 * The first key signs; every key but the pending one and the compromised ones verifies. One current key, one rotation
 * in flight at most — staged or pending —, 32 keys at most. A ring is immutable: each step gives a new ring, one
 * revision further, which a store saves only over the revision it was read at.
 */
final readonly class KeyRing
{
    public const int MAX_KEYS = 32;

    /** A rotation starts below this many keys: the places above are kept for compromises, which no rotation may use up. */
    public const int MAX_KEYS_BEFORE_ROTATION = 24;

    /** @var list<Key> */
    private array $keys;

    public int $nextVersion;

    /**
     * @param array<Key> $keys        in any order
     * @param ?int       $nextVersion the version the next key takes; past the highest version held at least
     */
    public function __construct(
        public string $secret,
        public int $revision,
        array $keys,
        ?int $nextVersion = null,
    ) {
        if (1 !== preg_match(SecretDefinition::NAME_PATTERN, $secret)) {
            throw InvalidKeyRing::because(\sprintf('a key ring belongs to a secret name; got "%s"', $secret));
        }

        if ($revision < 1) {
            throw InvalidKeyRing::because(\sprintf('the revision of a key ring is at least 1; got %d', $revision));
        }

        $count = \count($keys);

        if ($count < 1 || $count > self::MAX_KEYS) {
            throw InvalidKeyRing::because(\sprintf('the key ring of secret "%s" holds %d keys; a ring holds 1 to %d', $secret, $count, self::MAX_KEYS));
        }

        $byState = ['current' => [], 'staged' => [], 'previous' => [], 'pending' => []];
        $versions = [];

        foreach ($keys as $key) {
            if (\array_key_exists($key->version, $versions)) {
                throw InvalidKeyRing::because(\sprintf('the key ring of secret "%s" holds version %d twice', $secret, $key->version));
            }

            $versions[$key->version] = $key->version;
            $byState[$key->state->value][] = $key;
        }

        if (1 !== \count($byState['current'])) {
            throw InvalidKeyRing::because(\sprintf('the key ring of secret "%s" holds %d current keys; it holds exactly one', $secret, \count($byState['current'])));
        }

        if (\count($byState['staged']) + \count($byState['pending']) > 1) {
            throw InvalidKeyRing::because(\sprintf('the key ring of secret "%s" holds more than one rotation in flight', $secret));
        }

        usort($byState['previous'], static fn (Key $left, Key $right): int => $right->version <=> $left->version);
        $this->keys = [$byState['current'][0], ...$byState['staged'], ...$byState['previous'], ...$byState['pending']];
        $highest = max($versions);
        $this->nextVersion = null === $nextVersion ? $highest + 1 : max($nextVersion, $highest + 1);
    }

    /**
     * The ring of a secret's first key, current at once.
     */
    public static function initial(string $secret, Key $current): self
    {
        return new self($secret, 1, [$current]);
    }

    /**
     * The ring one revision further, with these keys; versions are never given twice.
     *
     * @param array<Key> $keys
     */
    public function with(array $keys): self
    {
        return new self($this->secret, $this->revision + 1, $keys, $this->nextVersion);
    }

    /**
     * Every key, the current first, then the staged one, the previous ones from the newest, and the pending one.
     *
     * @return list<Key>
     */
    public function keys(): array
    {
        return $this->keys;
    }

    public function current(): Key
    {
        return $this->keys[0];
    }

    public function staged(): ?Key
    {
        return $this->inState(KeyState::Staged)[0] ?? null;
    }

    public function pending(): ?Key
    {
        return $this->inState(KeyState::Pending)[0] ?? null;
    }

    /**
     * The staged or the pending key: the rotation in flight.
     */
    public function inFlight(): ?Key
    {
        foreach ($this->keys as $key) {
            if (KeyState::Staged === $key->state || KeyState::Pending === $key->state) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The previous keys, from the newest to the oldest, compromised ones included.
     *
     * @return list<Key>
     */
    public function previous(): array
    {
        return $this->inState(KeyState::Previous);
    }

    /**
     * @return list<Key>
     */
    public function compromised(): array
    {
        return array_values(array_filter($this->keys, static fn (Key $key): bool => $key->isCompromised()));
    }

    public function get(int $version): ?Key
    {
        foreach ($this->keys as $key) {
            if ($version === $key->version) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The keys a signature is checked against: the current one first, the staged one, the previous ones that were not
     * compromised.
     *
     * @return list<Key>
     */
    public function verifying(): array
    {
        return array_values(array_filter($this->keys, static fn (Key $key): bool => $key->verifies()));
    }

    /**
     * The materials of the verifying keys, in their order: the list that a framework's secret and its fallbacks read,
     * the first signing.
     *
     * @return list<string>
     */
    public function materials(): array
    {
        return array_map(static fn (Key $key): string => $key->material(), $this->verifying());
    }

    /**
     * The keys a keyed lookup list is searched under: every key but the pending one, compromised ones included, since
     * a value hashed under a compromised key — a burned pseudonym, a deleted address — must still be found.
     *
     * @return list<Key>
     */
    public function lookupKeys(): array
    {
        $keys = [];

        foreach ($this->keys as $key) {
            if (KeyState::Pending !== $key->state) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return list<Key>
     */
    private function inState(KeyState $state): array
    {
        return array_values(array_filter($this->keys, static fn (Key $key): bool => $state === $key->state));
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('A key ring is not serialized by PHP: a store writes it through KeyRingDocument.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): never
    {
        throw new LogicException('A key ring is not unserialized by PHP: a store reads it through KeyRingDocument.');
    }
}
