<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Random\Randomizer;

/**
 * How generated codes look: an optional prefix, then random characters drawn from an alphabet.
 *
 * The default alphabet leaves out the characters a person confuses when reading a code aloud or copying it from
 * paper — 0 and O, 1, I and L, 2 and Z, 5 and S, 8 and B — so that 20 letters and 5 digits remain. `capacity()` says how
 * many distinct codes the format allows, before a batch is printed: a batch never fills more than a hundredth of it, so
 * that a code cannot be guessed from the others.
 */
final readonly class CodeFormat
{
    public const string DICTATION_ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';

    /** @var positive-int how many random characters follow the prefix */
    public int $length;

    /** @var non-empty-string the characters drawn */
    public string $alphabet;

    /**
     * @param string $prefix   letters and digits put before every code, in uppercase; empty for none
     * @param int    $length   how many random characters follow the prefix, 4 or more
     * @param string $alphabet the characters drawn, each once, among uppercase letters and digits
     */
    public function __construct(
        public string $prefix = '',
        int $length = 8,
        string $alphabet = self::DICTATION_ALPHABET,
    ) {
        if (1 !== preg_match('/^[A-Z0-9]{0,16}$/D', $prefix)) {
            throw InvalidCoupon::because(\sprintf('The prefix "%s" holds up to 16 uppercase letters and digits.', mb_scrub(mb_substr($prefix, 0, 32))));
        }

        if ($length < 4 || \strlen($prefix) + $length > 32) {
            throw InvalidCoupon::because(\sprintf('A code holds 4 random characters or more, and 32 characters in all; %d after "%s" does not fit.', $length, $prefix));
        }

        if (1 !== preg_match('/^[A-Z0-9]{2,36}$/D', $alphabet) || \count(array_unique(str_split($alphabet))) !== \strlen($alphabet)) {
            throw InvalidCoupon::because('The alphabet holds 2 distinct uppercase letters or digits or more, each once.');
        }

        $this->length = $length;
        $this->alphabet = $alphabet;
    }

    /**
     * How many distinct codes the format allows; `PHP_INT_MAX` when they are more.
     */
    public function capacity(): int
    {
        $capacity = 1;

        for ($position = 0; $position < $this->length; ++$position) {
            if ($capacity > intdiv(\PHP_INT_MAX, \strlen($this->alphabet))) {
                return \PHP_INT_MAX;
            }

            $capacity *= \strlen($this->alphabet);
        }

        return $capacity;
    }

    /**
     * How many codes one batch may hold: a hundredth of the capacity.
     */
    public function batchLimit(): int
    {
        return intdiv($this->capacity(), 100);
    }

    /**
     * A new code, its characters drawn by the randomizer, which is cryptographically secure unless a test gives another.
     */
    public function generate(Randomizer $randomizer): Code
    {
        return Code::of($this->prefix.$randomizer->getBytesFromString($this->alphabet, $this->length));
    }
}
