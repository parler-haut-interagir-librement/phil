<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Phil\SecretSanta\Exception\InvalidInput;
use Random\Engine\Xoshiro256StarStar;
use SensitiveParameter;

/**
 * The secret behind a draw that anyone can check afterwards: the organizer publishes the commitment — a SHA-256 of the
 * seed — with the list of participants and the rules before drawing, keeps the seed, and reveals it once the gifts
 * are given. The same seed, participants and rules give the same draw on every server, so nobody can have drawn again
 * until the result suited them.
 *
 * The seed is 32 bytes from the system's secure source; whoever holds it can compute every pair, so it stays as secret
 * as the draw itself until the reveal.
 */
final readonly class DrawSeed
{
    public const int BYTES = 32;

    private function __construct(
        #[SensitiveParameter]
        private string $bytes,
    ) {
    }

    public static function generate(): self
    {
        return new self(random_bytes(self::BYTES));
    }

    /**
     * A revealed seed, as 64 hexadecimal digits.
     */
    public static function fromHex(#[SensitiveParameter] string $hex): self
    {
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $hex)) {
            throw InvalidInput::because('A draw seed is 64 lowercase hexadecimal digits.');
        }

        return new self(sodium_hex2bin($hex));
    }

    public function hex(): string
    {
        return sodium_bin2hex($this->bytes);
    }

    /**
     * The 64 hexadecimal digits to publish before the draw.
     */
    public function commitment(): string
    {
        return hash('sha256', 'phil/secret-santa:seed:v1:'.$this->bytes);
    }

    /**
     * Whether this seed is the one behind a published commitment, compared in constant time.
     */
    public function matches(string $commitment): bool
    {
        return hash_equals($this->commitment(), strtolower($commitment));
    }

    /**
     * A fresh engine at the start of the seed's sequence.
     */
    public function engine(): Xoshiro256StarStar
    {
        return new Xoshiro256StarStar($this->bytes);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['commitment' => $this->commitment()];
    }
}
