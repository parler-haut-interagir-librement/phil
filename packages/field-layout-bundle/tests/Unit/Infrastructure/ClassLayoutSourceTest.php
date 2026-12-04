<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Infrastructure;

use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Phil\FieldLayoutBundle\Infrastructure\Layout\ClassLayoutSource;
use Phil\FieldLayoutBundle\Tests\Fixtures\LearnerLayout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ClassLayoutSource::class)]
#[CoversClass(UnreadableLayout::class)]
final class ClassLayoutSourceTest extends TestCase
{
    public function testTheLayoutAClassDeclares(): void
    {
        $source = new ClassLayoutSource(['learner' => ['class' => LearnerLayout::class, 'context' => ['is_staff']]]);
        $layout = $source->layout('learner');

        self::assertSame(['learner'], $source->names());
        self::assertSame(['name', 'employer'], array_keys($layout?->placements() ?? []));
        self::assertSame(['is_staff'], $layout?->context);
        self::assertNull($source->layout('course'));
    }

    public function testAMissingClass(): void
    {
        $this->expectExceptionObject(UnreadableLayout::because('learner', 'the class "App\Missing" does not exist.'));
        new ClassLayoutSource(['learner' => ['class' => 'App\Missing', 'context' => []]])->layout('learner');
    }

    public function testTheMessage(): void
    {
        $previous = new RuntimeException();
        $exception = UnreadableLayout::because('learner', 'reason.', $previous);

        self::assertSame('The layout "learner" cannot be read: reason.', $exception->getMessage());
        self::assertSame($previous, $exception->getPrevious());
    }
}
