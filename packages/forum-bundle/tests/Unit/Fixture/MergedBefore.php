<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Fixture;

use Phil\ForumBundle\Domain\Model\Thread;
use ReflectionProperty;

/**
 * A thread as a merge left it before 0.4, with its title, its link and its text.
 */
final readonly class MergedBefore
{
    public static function of(Thread $thread, string $into, string $title = '', ?string $link = null, ?string $body = null): Thread
    {
        $thread->mergeInto($into);

        foreach (['title' => $title, 'link' => $link, 'body' => $body] as $property => $value) {
            new ReflectionProperty(Thread::class, $property)->setValue($thread, $value);
        }

        return $thread;
    }
}
