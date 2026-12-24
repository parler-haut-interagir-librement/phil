<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\WordForm;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WordForm::class)]
final class WordFormTest extends TestCase
{
    public function testWordsAreComparedComposedTrimmedAndCaseFolded(): void
    {
        self::assertSame('élodie', WordForm::key(" \tE\u{0301}LODIE\n"));
        self::assertSame(WordForm::key('Élodie'), WordForm::key("E\u{0301}lodie"));
        self::assertSame('strasse', WordForm::key('STRAßE'));
    }

    public function testABlankWordOrInvalidUtf8HasNoKey(): void
    {
        self::assertNull(WordForm::key(" \t"));
        self::assertNull(WordForm::key("\xC3("));
    }
}
