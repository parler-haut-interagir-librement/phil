<?php

declare(strict_types=1);

namespace Phil\PageProtection\Tests\Unit;

use Phil\PageProtection\Exception\InvalidProtection;
use Phil\PageProtection\Subject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Subject::class)]
#[CoversClass(InvalidProtection::class)]
final class SubjectTest extends TestCase
{
    public function testAnIdentifierIsKeptUnchanged(): void
    {
        self::assertSame('page:42', Subject::check('page:42'));
        self::assertSame(str_repeat('a', 255), Subject::check(str_repeat('a', 255)));
        self::assertSame('x', Subject::check('x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'nul' => ["page\x00"];
        yield 'new line at the end' => ["page\n"];
        yield 'unit separator' => ["a\x1Fb"];
        yield 'delete' => ["a\x7Fb"];
    }

    #[DataProvider('refused')]
    public function testARefusedIdentifierThrows(string $subject): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The subject is empty, longer than 255 bytes or holds a control character.');

        Subject::check($subject);
    }

    public function testATitleIsPrefixed(): void
    {
        self::assertSame('title:main-page', Subject::title('main-page'));
        self::assertSame('title:'.str_repeat('a', 249), Subject::title(str_repeat('a', 249)));
    }

    public function testAnEmptyTitleThrows(): void
    {
        $this->expectException(InvalidProtection::class);
        $this->expectExceptionMessageIsOrContains('The title is empty.');

        Subject::title('');
    }

    public function testATooLongTitleThrows(): void
    {
        $this->expectException(InvalidProtection::class);

        Subject::title(str_repeat('a', 250));
    }
}
