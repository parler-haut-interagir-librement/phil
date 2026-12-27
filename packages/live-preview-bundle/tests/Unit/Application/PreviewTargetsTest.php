<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Application;

use LogicException;
use Phil\LivePreviewBundle\Application\Exception\InvalidPreview;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewTargets;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\NoteTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidPreview::class)]
#[CoversClass(PreviewMode::class)]
#[CoversClass(PreviewTargets::class)]
final class PreviewTargetsTest extends TestCase
{
    public function testATargetIsFoundByItsName(): void
    {
        $longest = new NoteTarget(str_repeat('a', 64));
        $number = new NoteTarget('2026');
        // Read once: a generator would not be read a second time.
        $targets = new PreviewTargets((static function () use ($longest, $number): iterable {
            yield $longest;
            yield $number;
        })());

        self::assertSame($longest, $targets->get(str_repeat('a', 64)));
        self::assertSame($number, $targets->get('2026'));
        self::assertCount(2, $targets->all());

        $this->expectExceptionObject(PreviewNotFound::create());
        $targets->get('note');
    }

    public function testTwoTargetsOfOneNameAreRefused(): void
    {
        $this->expectExceptionObject(new LogicException('Two preview targets are named "note".'));
        new PreviewTargets([new NoteTarget(), new NoteTarget('event'), new NoteTarget()])->all();
    }

    #[DataProvider('refused')]
    public function testATargetWithSuchANameIsRefused(string $name): void
    {
        $this->expectExceptionObject(new LogicException('The name of a target is made of 1 to 64 letters, digits, "_" and "-".'));
        new PreviewTargets([new NoteTarget($name)])->all();
    }

    #[DataProvider('refused')]
    public function testAModeWithSuchANameIsRefused(string $name): void
    {
        $this->expectExceptionObject(InvalidPreview::because('The name of a mode is made of 1 to 64 letters, digits, "_" and "-".'));
        new PreviewMode($name, 'Page');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a line feed at the end' => ["page\n"];
        yield 'a NUL byte' => ["page\0"];
        yield 'a slash' => ['page/card'];
        yield 'an accent' => ['aperçu'];
    }

    public function testAModeIsCheckedByDefault(): void
    {
        self::assertTrue(new PreviewMode(str_repeat('Az0_-', 12).'abcd', 'Page')->checked);
    }
}
