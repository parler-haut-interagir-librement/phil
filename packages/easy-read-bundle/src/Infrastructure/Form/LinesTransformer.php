<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * A list of lines to and from the text of a textarea, one item per line; blank lines are dropped.
 *
 * @implements DataTransformerInterface<list<string>, string>
 */
final class LinesTransformer implements DataTransformerInterface
{
    #[Override]
    public function transform(mixed $value): string
    {
        return \is_array($value) ? implode("\n", $value) : '';
    }

    #[Override]
    public function reverseTransform(mixed $value): array
    {
        $lines = \is_string($value) ? preg_split('/\R/u', $value) : false;

        if (false === $lines) {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), $lines), static fn (string $line): bool => '' !== $line));
    }
}
