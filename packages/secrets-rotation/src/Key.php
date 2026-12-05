<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateTimeImmutable;
use LogicException;
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use SensitiveParameter;

/**
 * One version of a secret: its material, its state and the moments it went through.
 *
 * The material is kept out of var_dump() and print_r(), and a key refuses PHP serialization: it is written only by a
 * store, through KeyRingDocument.
 */
final readonly class Key
{
    public const int MIN_LENGTH = 16;

    public const int MAX_LENGTH = 1024;

    public function __construct(
        public int $version,
        public KeyState $state,
        #[SensitiveParameter]
        private string $material,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $stagedAt = null,
        public ?DateTimeImmutable $promotedAt = null,
        public ?DateTimeImmutable $demotedAt = null,
        public ?DateTimeImmutable $compromisedAt = null,
    ) {
        if ($version < 1) {
            throw InvalidKeyRing::because(\sprintf('a key version is at least 1; got %d', $version));
        }

        $length = \strlen($material);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw InvalidKeyRing::because(\sprintf('the material of key %d holds %d bytes; a key holds %d to %d', $version, $length, self::MIN_LENGTH, self::MAX_LENGTH));
        }

        $expected = match ($state) {
            KeyState::Pending => [false, false, false],
            KeyState::Staged => [true, false, false],
            KeyState::Current => [true, true, false],
            KeyState::Previous => [true, true, true],
        };

        if ($expected !== [$stagedAt instanceof DateTimeImmutable, $promotedAt instanceof DateTimeImmutable, $demotedAt instanceof DateTimeImmutable]) {
            throw InvalidKeyRing::because(\sprintf('key %d is %s but its stage, promotion and demotion moments do not match that state', $version, $state->value));
        }

        if ($compromisedAt instanceof DateTimeImmutable && KeyState::Previous !== $state) {
            throw InvalidKeyRing::because(\sprintf('key %d is compromised but %s; a compromised key is only ever a previous one', $version, $state->value));
        }

        $previous = $createdAt;

        foreach (array_filter([$stagedAt, $promotedAt, $demotedAt]) as $moment) {
            if ($moment < $previous) {
                throw InvalidKeyRing::because(\sprintf('the moments of key %d go back in time', $version));
            }

            $previous = $moment;
        }

        if ($compromisedAt instanceof DateTimeImmutable && $compromisedAt < $createdAt) {
            throw InvalidKeyRing::because(\sprintf('key %d is compromised before it was created', $version));
        }
    }

    /**
     * A new key, waiting to be placed.
     */
    public static function pending(int $version, #[SensitiveParameter] string $material, DateTimeImmutable $at): self
    {
        return new self($version, KeyState::Pending, $material, $at);
    }

    /**
     * The first key of a ring, or the key that replaces a compromised one: current at once.
     */
    public static function current(int $version, #[SensitiveParameter] string $material, DateTimeImmutable $at): self
    {
        return new self($version, KeyState::Current, $material, $at, $at, $at);
    }

    /**
     * When the key entered its state: created, staged, promoted or demoted.
     */
    public function since(): DateTimeImmutable
    {
        return match ($this->state) {
            KeyState::Pending => $this->createdAt,
            KeyState::Staged => $this->stagedAt,
            KeyState::Current => $this->promotedAt,
            KeyState::Previous => $this->demotedAt,
        } ?? $this->createdAt;
    }

    public function material(): string
    {
        return $this->material;
    }

    public function isCompromised(): bool
    {
        return $this->compromisedAt instanceof DateTimeImmutable;
    }

    /**
     * Whether a signature under this key is accepted: staged, current or previous, and never compromised.
     */
    public function verifies(): bool
    {
        return KeyState::Pending !== $this->state && !$this->compromisedAt instanceof DateTimeImmutable;
    }

    public function staged(DateTimeImmutable $at): self
    {
        return new self($this->version, KeyState::Staged, $this->material, $this->createdAt, $at);
    }

    public function promoted(DateTimeImmutable $at): self
    {
        return new self($this->version, KeyState::Current, $this->material, $this->createdAt, $this->stagedAt, $at);
    }

    public function demoted(DateTimeImmutable $at): self
    {
        return new self($this->version, KeyState::Previous, $this->material, $this->createdAt, $this->stagedAt, $this->promotedAt, $at, $this->compromisedAt);
    }

    public function compromised(DateTimeImmutable $at): self
    {
        $key = KeyState::Previous === $this->state ? $this : $this->demoted($at);

        return new self($key->version, KeyState::Previous, $key->material, $key->createdAt, $key->stagedAt, $key->promotedAt, $key->demotedAt, $key->compromisedAt ?? $at);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'version' => $this->version,
            'state' => $this->state,
            'material' => '*** hidden ***',
            'createdAt' => $this->createdAt,
            'stagedAt' => $this->stagedAt,
            'promotedAt' => $this->promotedAt,
            'demotedAt' => $this->demotedAt,
            'compromisedAt' => $this->compromisedAt,
        ];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('A key is not serialized by PHP: a store writes it through KeyRingDocument.');
    }

    /**
     * @param array<mixed> $data
     */
    public function __unserialize(array $data): never
    {
        throw new LogicException('A key is not unserialized by PHP: a store reads it through KeyRingDocument.');
    }
}
