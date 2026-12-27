<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure\Check;

use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\PreviewMode;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Phil\LivePreviewBundle\Infrastructure\Check\TitlePreviewCheck;
use Phil\LivePreviewBundle\Tests\Unit\Fixture\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TitlePreviewCheck::class)]
final class TitlePreviewCheckTest extends TestCase
{
    /**
     * @param list<array{string, string}> $expected
     */
    #[DataProvider('pages')]
    public function testTheTitle(string $html, array $expected, string $locale = 'en'): void
    {
        $results = new TitlePreviewCheck(Words::translator())->check(new PreviewPage($html), new PreviewRequest(new PreviewMode('page', 'Page'), null, [], $locale));

        self::assertSame($expected, array_map(static fn (CheckResult $result): array => [$result->level->value, $result->message], [...$results]));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<array{string, string}>, 2?: string}>
     */
    public static function pages(): iterable
    {
        $missing = [['error', 'The page has no title.']];
        yield 'an empty page' => ['', $missing];
        yield 'no title' => ['<!doctype html><p>Text', $missing];
        yield 'an empty title' => ['<!doctype html><title></title>', $missing];
        yield 'a blank title' => ["<!doctype html><title> \n </title>", $missing];
        yield 'the title of a drawing' => ['<!doctype html><svg><title>A drawing of dice</title></svg>', $missing];
        yield 'nine characters' => [self::page(9), [['warning', 'The title of the page has 9 characters; 10 or more tell it better from the others.']]];
        yield 'ten characters' => [self::page(10), []];
        yield 'sixty characters' => [self::page(60), []];
        yield 'sixty-one characters' => [self::page(61), [['warning', 'The title of the page has 61 characters; search results may cut it after 60.']]];
        yield 'in French' => [self::page(3), [['warning', 'Le titre de la page a 3 caractères ; avec 10 ou plus, on la distingue mieux des autres.']], 'fr'];
    }

    private static function page(int $length): string
    {
        // Another encoding is declared: the page is read in UTF-8 all the same, one `é` being one character.
        return '<!doctype html><meta charset="iso-8859-1"><title>'.str_repeat('é', $length).'</title>';
    }
}
