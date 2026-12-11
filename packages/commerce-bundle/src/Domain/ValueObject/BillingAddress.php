<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Domain\ValueObject;

use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * Who the order is billed to, as the receipt prints it: a name — a person, a business — and the lines of the address,
 * in the order they are printed. Formatting an address for its country is the application's, `phil/address` for one.
 */
final readonly class BillingAddress
{
    /** The longest name or line, in characters. */
    public const int TEXT_LENGTH = 255;

    public const int MAX_LINES = 8;

    /**
     * @param list<string> $lines
     */
    private function __construct(
        public string $name,
        public array $lines,
    ) {
    }

    /**
     * @param list<string> $lines up to eight, each a line of text, never blank
     */
    public static function of(string $name, array $lines = []): self
    {
        if (\count($lines) > self::MAX_LINES) {
            throw InvalidValue::because(\sprintf('A billing address has at most %d lines.', self::MAX_LINES));
        }

        foreach ([$name, ...$lines] as $text) {
            if ('' === trim($text) || mb_strlen($text) > self::TEXT_LENGTH || 1 !== preg_match('/^\P{Cc}*$/Du', $text)) {
                throw InvalidValue::because(\sprintf('The name and each line of a billing address hold 1 to %d characters on one line.', self::TEXT_LENGTH));
            }
        }

        return new self($name, $lines);
    }

    /**
     * @param array{name: string, lines: list<string>} $stored
     */
    public static function fromArray(array $stored): self
    {
        return self::of($stored['name'], $stored['lines']);
    }

    /**
     * @return array{name: string, lines: list<string>}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'lines' => $this->lines];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }
}
