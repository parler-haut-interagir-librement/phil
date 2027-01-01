<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Infrastructure;

use Phil\IdeasBundle\Domain\Enum\IdeaSort;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Tests\Unit\Fixture\World;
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
    public function testTheBoardShowsEachIdeaWithItsStatusAndSupportsAndOffersTheOtherOrders(): void
    {
        $world = new World();
        $dark = $world->idea('ana', title: 'A <dark> theme');
        $export = $world->idea('bob', title: 'Export & import');
        $world->supports->support('cy', $dark->id());
        $world->statuses->change('mod', $export->id(), IdeaStatus::Planned, 'Next month.');

        $html = $this->render('ideas', [
            'board' => 'Product <ideas>',
            'ideas' => $world->pages->list('product'),
            'sort' => IdeaSort::Hot,
            'sort_urls' => ['hot' => '/i?sort=hot', 'top' => '/i?sort=top'],
            'status_urls' => ['planned' => '/i?status=planned', 'done' => '/i?status=done'],
            'status' => IdeaStatus::Planned,
            'names' => ['ana' => 'Ana'],
            'supported' => [$dark->id()],
            'idea_urls' => [$dark->id() => '/i/'.$dark->id().'?a&b'],
            'support_url' => [$dark->id() => '/i/support?a=1&b=2'],
            'token' => 'tok<en>',
            'next_url' => '/i?page=2',
        ]);

        self::assertStringContainsString('<title>Product &lt;ideas&gt;</title>', $html);
        self::assertStringContainsString('<strong aria-current="page">Hot</strong>', $html);
        self::assertStringContainsString('<a href="/i?sort=top">Top</a>', $html);
        self::assertStringContainsString('<strong aria-current="page">Planned</strong>', $html);
        self::assertStringContainsString('<a href="/i?status=done">Done</a>', $html);
        self::assertStringContainsString('<form method="post" action="/i/support?a=1&amp;b=2" class="phil-ideas-support">', $html);
        self::assertStringContainsString('<input type="hidden" name="_token" value="tok&lt;en&gt;">', $html);
        self::assertMatchesRegularExpression('/<button type="submit" aria-pressed="true" aria-label="1 support. Withdraw the support of “A &lt;dark&gt; theme”">\s+1 support\s+<\/button>/', $html);
        self::assertMatchesRegularExpression('/<a href="\/i\/'.$dark->id().'\?a&amp;b">A &lt;dark&gt; theme<\/a>\s+· <span class="status">Open<\/span>\s+· Ana,\s+<time datetime="2026-12-03T10:00:00\+00:00">2026-12-03<\/time>/', $html);
        self::assertMatchesRegularExpression('/<span>no support<\/span>\s+· Export &amp; import\s+· <span class="status">Planned<\/span>\s+· answered\s+· bob,/', $html);
        self::assertStringContainsString('<a href="/i?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testAnEmptyBoardSaysSoWithoutOrdersNorPages(): void
    {
        $html = $this->render('ideas', ['board' => 'Produit', 'ideas' => [], 'sort' => IdeaSort::New, 'previous_url' => '/p', 'status_urls' => ['open' => '/o']], 'fr');

        self::assertStringContainsString('<h1>Produit</h1>', $html);
        self::assertStringContainsString('Aucune idée pour l’instant.', $html);
        self::assertStringContainsString('<a href="/o">Ouverte</a>', $html);
        self::assertStringNotContainsString('aria-current', $html);
        self::assertStringContainsString('<a href="/p" rel="prev">Précédente</a>', $html);
    }

    public function testTheApplicationPutsItsLinkToSubmitAnIdea(): void
    {
        $override = '{% extends "@PhilIdeas/ideas.html.twig" %}{% block submit_idea %}<a>submit</a>{% endblock %}';

        self::assertStringContainsString('<a>submit</a>', $this->render('override', ['board' => 'B', 'ideas' => [], 'sort' => IdeaSort::Hot], 'en', $override));
    }

    public function testAnIdeaShowsItsResponseAndHistory(): void
    {
        $world = new World();
        $idea = $world->idea('ana', title: 'A <dark> theme');
        $duplicate = $world->idea('bob', title: 'Night mode');
        $world->merges->merge('mod', $duplicate->id(), $idea->id());
        $world->statuses->change('mod', $idea->id(), IdeaStatus::UnderReview, "Looking.\nSoon.");
        $world->clock->modify('+1 day');
        $world->statuses->respond('mod', $idea->id(), 'We <will> do it.');

        $idea = $world->ideas->show($duplicate->id());

        $html = $this->render('idea', [
            'idea' => $idea,
            'updates' => $world->statuses->history($idea->id()),
            'merged_from' => 'Night <mode>',
            'supported' => true,
            'support_url' => '/support',
            'token' => 't',
            'names' => ['mod' => 'The team'],
            'board_url' => '/board',
        ]);

        self::assertStringContainsString('<title>A &lt;dark&gt; theme</title>', $html);
        self::assertStringContainsString('<p><a href="/board">All the ideas</a></p>', $html);
        self::assertStringContainsString('<p class="notice" role="status">“Night &lt;mode&gt;” was merged into this idea; its supports count here.</p>', $html);
        self::assertMatchesRegularExpression('/<span class="status">Under review<\/span>\s+· ana,\s+<time datetime="2026-12-03T10:00:00\+00:00">2026-12-03<\/time>\s+<\/p>/', $html);
        self::assertStringContainsString('aria-pressed="true"', $html);
        self::assertStringContainsString('<p>Easier on the eyes at night.</p>', $html);
        self::assertStringContainsString('<h2 id="response">Official response</h2>', $html);
        self::assertStringContainsString('<p>We &lt;will&gt; do it.</p>', $html);
        self::assertStringContainsString('<p>The team, <time datetime="2026-12-04T10:02:00+00:00">2026-12-04</time></p>', $html);
        self::assertMatchesRegularExpression('/<li>\s+From Open to Under review\s+· The team,\s+<time datetime="2026-12-03T10:02:00\+00:00">2026-12-03<\/time>\s+<p>Looking.<br \/>\nSoon.<\/p>/', $html);
        self::assertMatchesRegularExpression('/<li>\s+Response\s+· The team,/', $html);
        self::assertStringNotContainsString('edited', $html);
        self::assertStringNotContainsString('threshold', $html);
    }

    public function testAnIdeaAwaitingItsResponseSaysSoAndOneNoLongerConsideredTakesNoSupport(): void
    {
        $world = new World(threshold: 1);
        $idea = $world->idea();
        $world->supports->support('bob', $idea->id());
        $world->ideas->revise('ana', $idea->id(), 'A dark theme', 'Darker.');

        $idea = $world->fresh($idea);

        $html = $this->render('idea', ['idea' => $idea], 'fr');

        self::assertStringContainsString('· modifiée', $html);
        self::assertStringContainsString('<p>1 appui</p>', $html);
        self::assertStringContainsString('<p class="notice">Cette idée a atteint le seuil d’appuis : une réponse s’en vient.</p>', $html);
        self::assertStringNotContainsString('Historique', $html);
        self::assertStringNotContainsString('<form', $html);

        $world->statuses->change('mod', $idea->id(), IdeaStatus::Declined, 'Not for us.');
        $declined = $this->render('support', ['idea' => $world->fresh($idea), 'supported' => true, 'action' => '/s', 'token' => 't']);
        self::assertStringNotContainsString('<form', $declined);
        self::assertStringContainsString('<span>1 support</span>', $declined);
        self::assertStringContainsString('aria-pressed="false" aria-label="no support. Support “A dark theme for the editor”"', $this->render('support', ['idea' => $world->idea(), 'supported' => false, 'action' => '/s', 'token' => 't']));
    }

    /**
     * Voice control looks for the text a button shows at the start of its accessible name: WCAG 2.2, 2.5.3.
     */
    public function testTheNameOfTheSupportButtonStartsWithTheTextItShows(): void
    {
        $world = new World();
        $idea = $world->idea();

        foreach (['en' => ['no support', '1 support', '2 supports'], 'fr' => ['aucun appui', '1 appui', '2 appuis']] as $locale => $counts) {
            foreach ($counts as $count => $shown) {
                $idea->countSupports($count);

                foreach ([true, false] as $supported) {
                    $html = $this->render('support', ['idea' => $idea, 'supported' => $supported, 'action' => '/s', 'token' => 't'], $locale);

                    self::assertMatchesRegularExpression('/ aria-label="'.$shown.'\. [^"]+ [“«][^"]*A dark theme for the editor[^"]*">\s+'.$shown.'\s+<\/button>/u', $html);
                }
            }
        }
    }

    public function testTheApplicationRendersTheBodyAndPutsItsForms(): void
    {
        $world = new World();
        $override = '{% extends "@PhilIdeas/idea.html.twig" %}{% block idea_body %}<div>md</div>{% endblock %}{% block idea_actions %}<a>edit</a>{% endblock %}{% block comments %}<a>comment</a>{% endblock %}';

        $html = $this->render('override', ['idea' => $world->idea()], 'en', $override);

        self::assertStringContainsString('<div>md</div>', $html);
        self::assertStringNotContainsString('Easier on the eyes', $html);
        self::assertStringContainsString('<a>edit</a>', $html);
        self::assertStringContainsString('<a>comment</a>', $html);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilIdeas');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_ideas+intl-icu.'.$language.'.php', $language, 'phil_ideas+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));

        return $twig->render('override' === $template ? 'override' : '@PhilIdeas/'.$template.'.html.twig', $context);
    }
}
