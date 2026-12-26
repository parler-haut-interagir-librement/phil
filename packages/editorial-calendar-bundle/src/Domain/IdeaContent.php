<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Domain;

use Phil\Resource\ResourceReference;

/**
 * What stands for the content of an item nobody has started writing: a reference of its own, replaced once the content
 * exists. An item that still has it cannot become ready.
 */
final class IdeaContent
{
    public const string KIND = 'editorial_idea';

    public static function of(string $item): ResourceReference
    {
        return ResourceReference::of(self::KIND, $item);
    }

    public static function is(ResourceReference $content): bool
    {
        return self::KIND === $content->key;
    }
}
