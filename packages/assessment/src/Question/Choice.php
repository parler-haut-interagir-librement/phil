<?php

declare(strict_types=1);

namespace Phil\Assessment\Question;

use Phil\Assessment\Exception\InvalidQuestion;

/**
 * An option a question shows — a choice, a premise, a target, an item to order —, by identifier, with its text.
 */
final readonly class Choice
{
    public const int MAX_TEXT = 1000;

    public function __construct(
        public string $id,
        public string $text,
    ) {
        Identifier::assert($id, 'choice');
        Identifier::text($text, 'text of a choice', self::MAX_TEXT);
    }

    /**
     * @param list<self> $choices
     *
     * @return list<string>
     *
     * @throws InvalidQuestion when there are too few or too many choices, or two share an identifier
     */
    public static function ids(array $choices, string $what, int $min = 2, int $max = 50): array
    {
        $ids = array_map(static fn (self $choice): string => $choice->id, $choices);

        if (\count($ids) < $min || \count($ids) > $max) {
            throw InvalidQuestion::because(\sprintf('A question has %d to %d %s.', $min, $max, $what));
        }

        if (\count(array_unique($ids)) !== \count($ids)) {
            throw InvalidQuestion::because(\sprintf('Two %s share an identifier.', $what));
        }

        return $ids;
    }
}
