<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Infrastructure;

use Phil\RoadmapBundle\Domain\Enum\Horizon;
use Phil\RoadmapBundle\Tests\Unit\Fixture\World;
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
    public function testTheRoadmapShowsItsThreeColumnsEachWithItsSupports(): void
    {
        $world = new World();
        $now = $world->item('Dark <mode>', Horizon::Now);
        $world->item('Plugins', Horizon::Now);
        $idea = $world->idea();
        $world->support($idea, 'bob', 'cy');
        $world->links->link('ed', $now->id(), $idea->id());

        $html = $this->render('roadmap', [
            'board' => 'Product <roadmap>',
            'columns' => $world->pages->columns('product'),
            'item_urls' => [$now->id() => '/r/'.$now->id().'?a&b'],
            'changelog_url' => '/r/shipped',
        ]);

        self::assertStringContainsString('<title>Product &lt;roadmap&gt;</title>', $html);
        self::assertStringContainsString('<p><a href="/r/shipped">What shipped</a></p>', $html);
        self::assertStringContainsString('<h2 id="horizon-now">Now</h2>', $html);
        self::assertMatchesRegularExpression('/<a href="\/r\/'.$now->id().'\?a&amp;b">Dark &lt;mode&gt;<\/a>\s+· 2 supports\s+<\/li>\s+<li>\s+Plugins\s+· no support/', $html);
        self::assertMatchesRegularExpression('/<h2 id="horizon-next">Next<\/h2>\s+<p>Nothing here yet.<\/p>/', $html);
        self::assertMatchesRegularExpression('/<h2 id="horizon-later">Later<\/h2>\s+<p>Nothing here yet.<\/p>/', $html);
    }

    public function testAnEmptyRoadmapInFrenchHasNoChangelogLinkAndTakesTheFormsOfTheApplication(): void
    {
        $world = new World();
        $override = '{% extends "@PhilRoadmap/roadmap.html.twig" %}{% block roadmap_actions %}<a>plan</a>{% endblock %}';

        $html = $this->render('override', ['board' => 'Produit', 'columns' => $world->pages->columns('product')], 'fr', $override);

        self::assertStringContainsString('<a>plan</a>', $html);
        self::assertStringContainsString('<h2 id="horizon-later">Plus tard</h2>', $html);
        self::assertSame(3, substr_count($html, 'Rien ici pour l’instant.'));
        self::assertStringNotContainsString('Ce qui est sorti', $html);
    }

    public function testAShippedItemShowsItsReleaseAndTheIdeasBehindIt(): void
    {
        $world = new World();
        $item = $world->roadmap->plan('ed', 'product', 'Dark mode', "Dark.\nEverywhere <soon>.", Horizon::Now);
        $idea = $world->idea(title: 'A <dark> theme for all');
        $world->support($idea, 'bob');
        $world->links->link('ed', $item->id(), $idea->id());
        $world->idea(title: 'Another idea, not linked');
        $world->clock->modify('+1 day');
        $world->roadmap->ship('ed', $item->id(), '2.4 <beta>', 'https://example.org/notes?a=1&b=2');

        $item = $world->freshItem($item);

        $html = $this->render('item', [
            'item' => $item,
            'ideas' => $world->links->ideasOf($item->id()),
            'idea_urls' => [$idea->id() => '/i/'.$idea->id()],
            'board_url' => '/roadmap',
        ]);

        self::assertStringContainsString('<title>Dark mode</title>', $html);
        self::assertStringContainsString('<p><a href="/roadmap">The roadmap</a></p>', $html);
        self::assertMatchesRegularExpression('/<p>\s+Shipped\s+· 1 support\s+· <time datetime="2026-12-05T10:02:00\+00:00">2026-12-05<\/time>\s+<\/p>/', $html);
        self::assertMatchesRegularExpression('/Shipped in 2.4 &lt;beta&gt;\s+· <a href="https:\/\/example.org\/notes\?a=1&amp;b=2">Release notes<\/a>/', $html);
        self::assertStringContainsString('<p style="white-space: pre-line">Dark.'."\n".'Everywhere &lt;soon&gt;.</p>', $html);
        self::assertMatchesRegularExpression('/<a href="\/i\/'.$idea->id().'">A &lt;dark&gt; theme for all<\/a>\s+· 1 support/', $html);
        self::assertStringNotContainsString('not linked', $html);
        self::assertStringNotContainsString('Why it was dropped', $html);
    }

    public function testAnOpenItemShowsItsColumnAndADroppedOneItsReason(): void
    {
        $world = new World();
        $item = $world->item();
        $idea = $world->idea();
        $world->links->link('ed', $item->id(), $idea->id());

        $open = $this->render('item', ['item' => $item, 'ideas' => $world->links->ideasOf($item->id())], 'fr');

        self::assertMatchesRegularExpression('/<p>\s+Plus tard\s+· aucun appui/', $open);
        self::assertMatchesRegularExpression('/<li>\s+A dark theme for the editor\s+· aucun appui/', $open);
        self::assertStringNotContainsString('white-space', $open, 'no summary');
        self::assertStringNotContainsString('class="notice"', $open);

        $world->roadmap->drop('ed', $item->id(), "Out of <scope>.\nSorry.");
        $dropped = $this->render('item', ['item' => $world->freshItem($item)]);

        self::assertMatchesRegularExpression('/<p>\s+Dropped\s+·/', $dropped);
        self::assertStringContainsString('<h2 id="reason">Why it was dropped</h2>', $dropped);
        self::assertStringContainsString('<p style="white-space: pre-line">Out of &lt;scope&gt;.'."\n".'Sorry.</p>', $dropped);
        self::assertStringContainsString('<p>No idea is linked to it.</p>', $dropped);
        self::assertStringNotContainsString('Release notes', $dropped);
    }

    public function testTheApplicationRendersTheSummaryAndPutsItsForms(): void
    {
        $world = new World();
        $item = $world->roadmap->plan('ed', 'product', 'Dark mode', '**Dark**');
        $override = '{% extends "@PhilRoadmap/item.html.twig" %}{% block item_summary %}<div>md</div>{% endblock %}{% block item_actions %}<a>move</a>{% endblock %}';

        $html = $this->render('override', ['item' => $item], 'en', $override);

        self::assertStringContainsString('<div>md</div>', $html);
        self::assertStringNotContainsString('**Dark**', $html);
        self::assertStringContainsString('<a>move</a>', $html);
    }

    public function testTheChangelogListsTheShippedItemsWithTheirReleases(): void
    {
        $world = new World();
        $first = $world->item('Dark mode');
        $second = $world->item('Plugins');
        $world->roadmap->ship('ed', $first->id(), '2.4', 'https://example.org/2.4');
        $world->clock->modify('+1 day');
        $world->roadmap->ship('ed', $second->id(), '2.5');

        $html = $this->render('changelog', [
            'board' => 'Product',
            'items' => $world->pages->shipped('product'),
            'item_urls' => [$first->id() => '/r/1'],
            'board_url' => '/roadmap',
            'next_url' => '/shipped?page=2',
        ]);

        self::assertStringContainsString('<title>Product: shipped</title>', $html);
        self::assertStringContainsString('<p><a href="/roadmap">The roadmap</a></p>', $html);
        self::assertMatchesRegularExpression('/<li>\s+Plugins\s+· Shipped\s+· 2.5\s+· <time datetime="2026-12-05T10:02:00\+00:00">2026-12-05<\/time>\s+<\/li>\s+<li>\s+<a href="\/r\/1">Dark mode<\/a>\s+· Shipped\s+· <a href="https:\/\/example.org\/2.4">2.4<\/a>\s+· <time datetime="2026-12-04T10:02:00\+00:00">2026-12-04<\/time>/', $html);
        self::assertStringContainsString('<a href="/shipped?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testTheDroppedItemsShowTheirReasonAndAnEmptyListSaysSo(): void
    {
        $world = new World();
        $item = $world->item();
        $world->roadmap->drop('ed', $item->id(), 'Out of <scope>.');

        $html = $this->render('changelog', ['board' => 'Produit', 'items' => $world->pages->dropped('product'), 'dropped' => true, 'previous_url' => '/p'], 'fr');

        self::assertStringContainsString('<h1>Produit : abandonné</h1>', $html);
        self::assertMatchesRegularExpression('/<li>\s+Dark mode\s+· Abandonné\s+· <time datetime="[^"]+">2026-12-04<\/time>\s+<p style="white-space: pre-line">Out of &lt;scope&gt;.<\/p>/', $html);
        self::assertStringContainsString('<a href="/p" rel="prev">Précédente</a>', $html);
        self::assertStringNotContainsString('The roadmap', $html);

        $empty = $this->render('changelog', ['board' => 'B', 'items' => []]);
        self::assertStringContainsString('<p>Nothing yet.</p>', $empty);
        self::assertStringNotContainsString('<nav', $empty);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilRoadmap');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_roadmap+intl-icu.'.$language.'.php', $language, 'phil_roadmap+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));

        return $twig->render('override' === $template ? 'override' : '@PhilRoadmap/'.$template.'.html.twig', $context);
    }
}
