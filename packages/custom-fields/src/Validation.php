<?php

declare(strict_types=1);

namespace Phil\CustomFields;

use Phil\CustomFields\Exception\InvalidInput;

/**
 * What the validator made of an input: the violations, and the record when there are none.
 */
final readonly class Validation
{
    /**
     * @param list<Violation> $violations
     * @param list<string>    $hidden     the keys of the fields the entered values hide, whose own values were not read
     */
    public function __construct(
        public array $violations,
        private ?Record $record,
        public array $hidden = [],
    ) {
    }

    public function isValid(): bool
    {
        return [] === $this->violations;
    }

    /**
     * @throws InvalidInput when the input was refused
     */
    public function record(): Record
    {
        return $this->record ?? throw InvalidInput::because(\sprintf('The input was refused: %s.', implode(', ', array_map(static fn (Violation $violation): string => $violation->field.' '.$violation->code->value, $this->violations))));
    }

    /**
     * The violations of one field, for the message beside it.
     *
     * @return list<Violation>
     */
    public function violationsOf(string $key): array
    {
        return array_values(array_filter($this->violations, static fn (Violation $violation): bool => $key === $violation->field));
    }
}
