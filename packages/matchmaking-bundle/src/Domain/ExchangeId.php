<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;

/**
 * The identifier of one exchange of contacts, chosen by the application: a UUID, a ULID, a database key written as
 * text, with the same characters as the identifiers of phil/listings.
 */
final readonly class ExchangeId
{
    public const int MAX_LENGTH = 64;

    private const string PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]*$/D';

    private function __construct(
        public string $value,
    ) {
    }

    /**
     * @throws InvalidQuery
     */
    public static function of(string $value): self
    {
        if (\strlen($value) > self::MAX_LENGTH || 1 !== preg_match(self::PATTERN, $value)) {
            throw InvalidQuery::because(\sprintf('An identifier is 1 to %d ASCII letters, digits, ".", "_", ":" or "-".', self::MAX_LENGTH));
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
