<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Infrastructure\Memory\InMemorySeriesRepository;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * The templates the application renders from its own controllers, with strict variables so that a variable left out
 * that the template needs fails here rather than on a page.
 */
#[CoversNothing]
final class TemplatesTest extends TestCase
{
    public function testTheTableOfContentsShowsTheReadersProgressAndLocksWhatIsNotOpenYet(): void
    {
        $world = new World(new InMemorySeriesRepository());
        $series = $world->catalog->create('Algebra <I>', 'P1W', Unlock::Sequential);
        $first = $world->entries->add($series->id(), World::lesson('l1'), 'Groups & rings');
        $second = $world->entries->add($series->id(), World::lesson('l2'), 'Fields');
        $third = $world->entries->add($series->id(), World::lesson('l3'), 'Galois');
        $world->reading->start('bob', $series->id());
        $world->reading->markRead('bob', World::lesson('l1'));

        $html = $this->render('series', [
            'toc' => $world->navigation->tableOfContents($series->id()),
            'progress' => $world->reading->progress('bob', $series->id()),
            'next_expected' => $world->navigation->nextExpected($series->id()),
            'entry_urls' => [$first->id() => '/l1?a=1&b=2', $second->id() => '/l2', $third->id() => '/l3'],
        ]);

        self::assertStringContainsString('<title>Algebra &lt;I&gt;</title>', $html);
        self::assertMatchesRegularExpression('/Ongoing\s+· 3 entries\s+· next entry expected on <time datetime="2026-12-10T10:00:00\+00:00">2026-12-10<\/time>/', $html);
        self::assertStringContainsString('<label for="phil-series-progress">1 read out of 3</label>', $html);
        self::assertStringContainsString('<progress id="phil-series-progress" max="3" value="1">33 %</progress>', $html);
        self::assertStringContainsString('<p>Up next: <a href="/l2">Fields</a></p>', $html);
        self::assertMatchesRegularExpression('/<li class="read" value="1">\s+<a href="\/l1\?a=1&amp;b=2">Groups &amp; rings<\/a>\s+· read/', $html);
        self::assertMatchesRegularExpression('/<li class="open" value="2">\s+<a href="\/l2">Fields<\/a>\s+· to read/', $html);
        self::assertMatchesRegularExpression('/<li class="locked" value="3">\s+Galois\s+· locked\s+<\/li>/', $html);
        self::assertStringNotContainsString('href="/l3"', $html);
        self::assertStringNotContainsString('<section', $html);
    }

    public function testSeasonsGroupTheirEntriesAndAVisitorSeesNoProgress(): void
    {
        $world = new World(new InMemorySeriesRepository());
        $series = $world->catalog->create('Podcast', null, Unlock::Open);
        $one = $world->seasons->add($series->id(), 'Season <1>');
        $world->entries->add($series->id(), World::lesson('e1'), 'Pilot');
        $world->entries->add($series->id(), World::lesson('e2'), 'Second', $one->id());

        $two = $world->seasons->add($series->id(), 'Season 2');
        $world->entries->add($series->id(), World::lesson('e3'), 'Return', $two->id(), new DateTimeImmutable('2027-01-05 08:00 UTC'));
        $empty = $world->seasons->add($series->id(), 'Season 3');
        $world->catalog->changeStatus($series->id(), SeriesStatus::Paused);

        $html = $this->render('series', ['toc' => $world->navigation->tableOfContents($series->id())], 'fr');

        self::assertMatchesRegularExpression('/En pause\s+· 3 entrées\s+<\/p>/', $html);
        self::assertStringNotContainsString('<progress', $html);
        self::assertStringContainsString('<h2 id="season-'.$one->id().'">Season &lt;1&gt;</h2>', $html);
        self::assertMatchesRegularExpression('/<li value="1">\s+Pilot\s+<\/li>\s+<li value="2">\s+Second\s+<\/li>/', $html);
        self::assertMatchesRegularExpression('/<h2 id="season-'.$two->id().'">Season 2<\/h2>\s+<ol>\s+<li value="1">\s+Return\s+<\/li>\s+<\/ol>/', $html);
        self::assertMatchesRegularExpression('/<h2 id="season-'.$empty->id().'">Season 3<\/h2>\s+<p>Aucune entrée dans cette saison pour l’instant.<\/p>/', $html);
    }

    public function testALockedEntryShowsWhenItOpensAndAFinishedSeriesSaysSo(): void
    {
        $world = new World(new InMemorySeriesRepository());
        $series = $world->catalog->create('Course');
        $world->entries->add($series->id(), World::lesson('l1'), 'Now');
        $world->entries->add($series->id(), World::lesson('l2'), 'Later', null, new DateTimeImmutable('2027-01-05 08:00 UTC'));
        $world->reading->markRead('bob', World::lesson('l1'));

        $html = $this->render('series', ['toc' => $world->navigation->tableOfContents($series->id()), 'progress' => $world->reading->progress('bob', $series->id())], 'fr');

        self::assertStringContainsString('<label for="phil-series-progress">1 lue sur 2</label>', $html);
        self::assertMatchesRegularExpression('/<li class="locked" value="2">\s+Later\s+· verrouillée\s+· ouvre le <time datetime="2027-01-05T08:00:00\+00:00">2027-01-05<\/time>/', $html);
        self::assertStringNotContainsString('À lire ensuite', $html);

        $world->clock->modify('2027-01-06');
        $world->reading->markRead('bob', World::lesson('l2'));

        $finished = $this->render('series', ['toc' => $world->navigation->tableOfContents($series->id()), 'progress' => $world->reading->progress('bob', $series->id())]);
        self::assertStringContainsString('<p class="notice" role="status">You read the whole series.</p>', $finished);
        self::assertStringNotContainsString('Up next', $finished);
    }

    public function testAnEmptySeriesSaysSoAndTheApplicationPutsItsForms(): void
    {
        $world = new World(new InMemorySeriesRepository());
        $series = $world->catalog->create('Empty');
        $world->reading->start('bob', $series->id());
        $context = ['toc' => $world->navigation->tableOfContents($series->id()), 'progress' => $world->reading->progress('bob', $series->id())];

        $html = $this->render('series', $context);
        self::assertStringContainsString('<p>No entry yet.</p>', $html);
        self::assertStringContainsString('<label for="phil-series-progress">Nothing read out of 0</label>', $html);
        self::assertStringNotContainsString('Up next', $html);

        $override = '{% extends "@PhilSeries/series.html.twig" %}{% block series_actions %}<a>follow</a>{% endblock %}';
        self::assertStringContainsString('<a>follow</a>', $this->render('override', $context, 'en', $override));
    }

    public function testTheNextEntryWithoutAddressShowsItsTitle(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$series] = $world->series('Algebra', 'l1');

        self::assertStringContainsString('<p>Up next: Lesson l1</p>', $this->render('series', ['toc' => $world->navigation->tableOfContents($series), 'progress' => $world->reading->progress('bob', $series)]));
    }

    public function testTheNavigationLinksThePreviousAndTheNextEntries(): void
    {
        $world = new World(new InMemorySeriesRepository());
        [$series, [$first, $second]] = $world->series('Algebra <I>', 'l1', 'l2', 'l3');

        $middle = $this->render('navigation', [
            'neighbours' => $world->navigation->neighbours($series, World::lesson('l2')),
            'series_title' => 'Algebra <I>',
            'series_url' => '/s?a=1&b=2',
            'entry_urls' => [$first => '/l1'],
        ]);

        self::assertStringContainsString('<nav class="phil-series-navigation" aria-label="In the series “Algebra &lt;I&gt;”">', $middle);
        self::assertStringContainsString('<span>Previous: <a href="/l1" rel="prev">Lesson l1</a></span>', $middle);
        self::assertStringContainsString('<a href="/s?a=1&amp;b=2">Algebra &lt;I&gt;, 2 of 3</a>', $middle);
        self::assertStringContainsString('<span>Next: Lesson l3</span>', $middle);

        $first = $this->render('navigation', ['neighbours' => $world->navigation->neighbours($series, World::lesson('l1')), 'series_title' => 'A', 'series_url' => '/s', 'entry_urls' => [$second => '/l2']], 'fr');
        self::assertStringNotContainsString('Précédente', $first);
        self::assertStringContainsString('<span>Suivante : <a href="/l2" rel="next">Lesson l2</a></span>', $first);
        self::assertStringContainsString('A, 1 sur 3', $first);

        $last = $this->render('navigation', ['neighbours' => $world->navigation->neighbours($series, World::lesson('l3')), 'series_title' => 'A', 'series_url' => '/s']);
        self::assertStringContainsString('<span>Previous: Lesson l2</span>', $last);
        self::assertStringNotContainsString('Next', $last);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilSeries');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_series+intl-icu.'.$language.'.php', $language, 'phil_series+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));

        return $twig->render('override' === $template ? 'override' : '@PhilSeries/'.$template.'.html.twig', $context);
    }
}
