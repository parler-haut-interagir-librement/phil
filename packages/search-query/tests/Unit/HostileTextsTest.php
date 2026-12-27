<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Exception\PatternGaveUp;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Reading\Pattern;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class HostileTextsTest extends TestCase
{
    #[DataProvider('brokenTexts')]
    public function testATextThatIsNotUtf8IsNotRead(string $typed): void
    {
        $query = new SearchBox()->read($typed);

        self::assertTrue($query->isEmpty());
        self::assertFalse($query->isComplete());
        self::assertSame([ProblemKind::Unreadable], array_column($query->problems, 'kind'));
        self::assertSame('', $query->problems[0]->text);
        self::assertSame([0, 0, 0, 0], array_values((array) $query->problems[0]->span));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function brokenTexts(): iterable
    {
        yield ["dés \xFF"];
        yield ["\xC3"];
        yield ["\x80\x80"];
        yield ["\xED\xA0\x80"];
        yield [str_repeat('a ', 300)."\xFF"];
    }

    /** `pcre.backtrack_limit` set this low once left the parser on the same character forever. */
    #[DataProvider('texts')]
    public function testAParserPcreGivesUpOnStops(string $typed): void
    {
        $jit = (string) \ini_get('pcre.jit');
        $limit = (string) \ini_get('pcre.backtrack_limit');

        try {
            ini_set('pcre.jit', '0');
            ini_set('pcre.backtrack_limit', '1');

            self::assertSame(['unreadable()'], new SearchBox(labels: true)->problems($typed));
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }
    }

    /**
     * @return iterable<array{string}>
     */
    public static function texts(): iterable
    {
        yield ['dés "jeu solo" -enfants type:page,news date:>=2026'];
        yield ['-tag:"a b",c [a>5] « x'];
    }

    public function testAReplacementPcreGivesUpOnIsNoEmptyText(): void
    {
        $this->expectException(PatternGaveUp::class);
        $this->expectExceptionMessageIsOrContains('Malformed UTF-8');

        Pattern::replace('/a/u', '', "\xFF");
    }
}
