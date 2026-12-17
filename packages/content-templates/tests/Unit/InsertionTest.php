<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Insertion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Insertion::class)]
final class InsertionTest extends TestCase
{
    public function testBeforeAfterAndInPlace(): void
    {
        self::assertSame("new\n\nold\n", Insertion::Before->apply("\r\nold\n", "new\r\n\n"));
        self::assertSame("old\n\nnew\n", Insertion::After->apply("old\r\n\n", "\nnew\n"));
        self::assertSame('new', Insertion::Replace->apply('old', 'new'));
        self::assertSame('', Insertion::Replace->apply('old', ''));
    }

    public function testEmptyContentTakesTheTemplateAlone(): void
    {
        self::assertSame("\nnew\n", Insertion::Before->apply(" \n ", "\nnew\n"));
        self::assertSame('new', Insertion::After->apply('', 'new'));
    }

    public function testAnEmptyTemplateLeavesTheContent(): void
    {
        self::assertSame("old\n", Insertion::Before->apply("old\n", " \n"));
        self::assertSame("old\n", Insertion::After->apply("old\n", ''));
    }

    public function testTheValues(): void
    {
        self::assertSame(Insertion::Before, Insertion::from('before'));
        self::assertSame(Insertion::After, Insertion::from('after'));
        self::assertSame(Insertion::Replace, Insertion::from('replace'));
    }
}
