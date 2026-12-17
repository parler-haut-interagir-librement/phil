<?php

declare(strict_types=1);

namespace Phil\DataTableBundle\Application\Definition;

use BackedEnum;
use Closure;

/**
 * The choices of an enum column or filter, value to label, from a list or from a backed enum.
 */
final readonly class Choices
{
    /**
     * @param array<int|string, string>|class-string<BackedEnum> $choices
     * @param (Closure(BackedEnum): string)|null                 $choiceLabel the label of a case, its name when null;
     *                                                                        a list keeps its own labels
     *
     * @return array<int|string, string>
     */
    public static function of(array|string $choices, ?Closure $choiceLabel = null): array
    {
        if (\is_array($choices)) {
            return $choices;
        }

        $labels = [];

        foreach ($choices::cases() as $case) {
            $labels[$case->value] = $choiceLabel instanceof Closure ? $choiceLabel($case) : $case->name;
        }

        return $labels;
    }
}
