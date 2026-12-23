<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\PressKitBundle\Application\NewsArticles;
use Phil\PressKitBundle\Application\ShownPressKit;
use Phil\PressKitBundle\Domain\PressKit;
use Phil\PressKitBundle\Domain\PressRelease;
use Phil\PressKitBundle\Tests\Unit\Fixture\Kits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NewsArticles::class)]
#[CoversClass(ShownPressKit::class)]
final class NewsArticlesTest extends TestCase
{
    private const string PAGE = 'https://example.com/press/lantern';

    public function testEachReleaseShownIsANewsArticleOfTheKit(): void
    {
        $kit = Kits::full();
        $shown = new ShownPressKit($kit, $kit->releases);

        self::assertSame(
            '{"@context":"https://schema.org","@graph":['
            .'{"@type":"NewsArticle","@id":"https://example.com/press/lantern#release-announce","url":"https://example.com/press/lantern#release-announce","mainEntityOfPage":"https://example.com/press/lantern","headline":"Lantern announced","datePublished":"2026-10-01T14:00:00+00:00","dateline":"Montréal","description":"A new game.","articleBody":"Lantern is coming.","inLanguage":"fr-CA","author":{"@type":"Organization","name":"Lantern"},"publisher":{"@type":"Organization","name":"Lantern"}},'
            .'{"@type":"NewsArticle","@id":"https://example.com/press/lantern#release-launch","url":"https://example.com/press/lantern#release-launch","mainEntityOfPage":"https://example.com/press/lantern","headline":"Lantern is out","datePublished":"2026-12-08T14:00:00+00:00","articleBody":"Lantern is out today.","inLanguage":"fr-CA","author":{"@type":"Organization","name":"Lantern"},"publisher":{"@type":"Organization","name":"Lantern"}}'
            .']}',
            $shown->newsArticles(self::PAGE, 'fr-CA'),
        );
    }

    public function testAKitWithoutReleaseShownHasNoNewsArticle(): void
    {
        self::assertNull(NewsArticles::json(new ShownPressKit(Kits::full(), []), self::PAGE, 'en'));
    }

    public function testTheJsonCannotCloseTheScriptElementItIsWrittenIn(): void
    {
        $release = new PressRelease('quote', "Ends </script><script>alert('x') & \"more\"", new DateTimeImmutable('2026-10-01 14:00 UTC'), 'Body.');
        $json = NewsArticles::json(new ShownPressKit(new PressKit('bare', 'Bare', true), [$release]), self::PAGE, 'en');

        self::assertIsString($json);
        self::assertStringNotContainsString('<', $json);
        self::assertStringNotContainsString('>', $json);
        self::assertStringNotContainsString('&', $json);
        self::assertStringNotContainsString("'", $json);
        self::assertStringContainsString('Ends \u003C/script\u003E\u003Cscript\u003Ealert(\u0027x\u0027) \u0026 \u0022more\u0022', $json);
        $graph = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($graph);
        self::assertIsArray($graph['@graph']);
        self::assertIsArray($graph['@graph'][0]);
        self::assertSame($release->title, $graph['@graph'][0]['headline']);
    }

    public function testTheLanguageOfTheKitGoesBeforeThatOfThePage(): void
    {
        $release = new PressRelease('k', 't', new DateTimeImmutable('2026-12-26 UTC'), 'b');

        self::assertStringContainsString('"inLanguage":"fr-CA"', (string) NewsArticles::json(new ShownPressKit(new PressKit('k', 'n', true, language: 'fr-CA'), [$release]), self::PAGE, 'en'));
        self::assertStringContainsString('"inLanguage":"en"', (string) NewsArticles::json(new ShownPressKit(new PressKit('k', 'n', true), [$release]), self::PAGE, 'en'));
    }
}
