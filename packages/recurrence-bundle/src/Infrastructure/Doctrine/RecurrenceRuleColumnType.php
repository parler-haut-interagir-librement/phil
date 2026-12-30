<?php

declare(strict_types=1);

namespace Phil\RecurrenceBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\Type;
use Override;
use Phil\Recurrence\Exception\InvalidRule;
use Phil\Recurrence\Exception\RecurrenceException;
use Phil\Recurrence\RecurrenceRule;

/**
 * The column type `phil_rrule`: a `RecurrenceRule` in a `VARCHAR(1024)`, as RFC 5545 writes it — its end in UTC or
 * as a day, so that it reads back the same. A longer rule, whose lists of days or positions an imported calendar may
 * hold, is refused before the query.
 */
final class RecurrenceRuleColumnType extends Type
{
    public const string NAME = 'phil_rrule';

    public const int MAX_LENGTH = 1024;

    #[Override]
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getStringTypeDeclarationSQL(['length' => self::MAX_LENGTH] + $column);
    }

    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return match (true) {
            null === $value => null,
            $value instanceof RecurrenceRule => $this->written($value),
            default => throw InvalidType::new($value, self::NAME, ['null', RecurrenceRule::class]),
        };
    }

    /**
     * @throws InvalidRule when the rule is longer than its column
     */
    private function written(RecurrenceRule $rule): string
    {
        $text = (string) $rule;

        return \strlen($text) <= self::MAX_LENGTH ? $text : throw InvalidRule::because(\sprintf('A recurrence rule is stored in %d characters or fewer; this one has %d.', self::MAX_LENGTH, \strlen($text)));
    }

    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?RecurrenceRule
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw ValueNotConvertible::new($value, self::NAME);
        }

        try {
            return RecurrenceRule::parse($value);
        } catch (RecurrenceException $recurrenceException) {
            throw ValueNotConvertible::new($value, self::NAME, $recurrenceException->getMessage(), $recurrenceException);
        }
    }
}
