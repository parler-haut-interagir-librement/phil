<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Tests\Unit\Application;

use Phil\FieldLayout\ArrayLayoutReader;
use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayoutBundle\Application\Exception\ConflictingLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnknownLayout;
use Phil\FieldLayoutBundle\Application\Exception\UnreadableLayout;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FieldLayoutBundle\Tests\Fixtures\CountingSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Layouts::class)]
#[CoversClass(ConflictingLayout::class)]
#[CoversClass(UnknownLayout::class)]
#[CoversClass(UnreadableLayout::class)]
final class LayoutsTest extends TestCase
{
    public function testALayoutIsAskedOfEverySourceAndKeptUntilReset(): void
    {
        $course = $this->layout();
        $first = new CountingSource(['course' => $course]);
        $second = new CountingSource([]);
        $layouts = new Layouts([$first, $second]);

        self::assertSame($course, $layouts->get('course'));
        self::assertSame($course, $layouts->get('course'));
        self::assertSame(['course' => 1], $first->asked);
        self::assertSame(['course' => 1], $second->asked);

        $layouts->reset();
        $layouts->get('course');
        self::assertSame(['course' => 2], $first->asked);
    }

    public function testASourceThatDoesNotGiveTheLayoutLeavesTheNextOnesAsked(): void
    {
        $course = $this->layout();
        $empty = new CountingSource([]);
        $given = new CountingSource(['course' => $course]);

        self::assertSame($course, new Layouts([$empty, $given])->get('course'));
        self::assertSame(['course' => 1], $given->asked);
    }

    public function testAnUnknownLayout(): void
    {
        $this->expectExceptionObject(UnknownLayout::named('course'));
        new Layouts([new CountingSource([])])->get('course');
    }

    public function testALayoutGivenTwice(): void
    {
        $this->expectExceptionObject(ConflictingLayout::givenTwice('course'));
        new Layouts([new CountingSource(['course' => $this->layout()]), new CountingSource(['course' => $this->layout()])])->get('course');
    }

    public function testALayoutTheLibraryRefuses(): void
    {
        try {
            new Layouts([new CountingSource(['course' => 'A tab places at least one field.'])])->get('course');
            self::fail('The layout was read.');
        } catch (UnreadableLayout $unreadableLayout) {
            self::assertSame('The layout "course" cannot be read: A tab places at least one field.', $unreadableLayout->getMessage());
            self::assertInstanceOf(InvalidLayout::class, $unreadableLayout->getPrevious());
        }
    }

    public function testTheNamesOfEverySourceSorted(): void
    {
        self::assertSame(['course', 'learner', 'session'], new Layouts([new CountingSource([], ['session', 'course']), new CountingSource([], ['learner'])])->names());
    }

    public function testANameListedTwice(): void
    {
        $this->expectExceptionObject(ConflictingLayout::givenTwice('course'));
        new Layouts([new CountingSource([], ['course']), new CountingSource([], ['course'])])->names();
    }

    public function testTheMessages(): void
    {
        self::assertSame('No source gives the layout "course".', UnknownLayout::named('course')->getMessage());
        self::assertSame('Two sources give the layout "course": a name belongs to one source only.', ConflictingLayout::givenTwice('course')->getMessage());
    }

    private function layout(): FieldLayout
    {
        return new ArrayLayoutReader()->read(['tabs' => [['name' => 'one', 'label' => 'One', 'fields' => [['field' => 'title']]]]]);
    }
}
