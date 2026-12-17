<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\Protection;
use Phil\PageProtection\ProtectionDecision;
use Phil\WikiBundle\Application\PageView;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The templates the application renders from its own controllers, with strict variables so that a variable left out
 * that the template needs fails here rather than on a page.
 */
#[CoversNothing]
final class TemplatesTest extends TestCase
{
    private const string WIKI = 'course-1';

    private const string PAGE = '01JKP00000000000000000000A';

    private const string PARENT = '01JKP00000000000000000000B';

    private const string CHILD = '01JKP00000000000000000000C';

    private const string LINKING = '01JKP00000000000000000000D';

    public function testThePageShowsItsTreeItsLatestRevisionItsCategoriesAndItsBacklinks(): void
    {
        $page = $this->page(self::PAGE, 'Groups & "rings"');
        $html = $this->render('page', [
            'view' => new PageView($page, $this->revision(3, 'bob', 'Fixed a typo'), 'chapter', 'groups'),
            'body_html' => '<p>See <a href="/w/x">X</a>.</p>',
            'ancestors' => [$this->page(self::PARENT, 'Algebra')],
            'children' => [$this->page(self::CHILD, 'Subgroups')],
            'categories' => [new Category(self::PAGE, self::WIKI, 'Proofs & lemmas')],
            'backlinks' => [$this->page(self::LINKING, 'Fields')],
            'history_url' => '/w/groups/history',
            'names' => ['bob' => 'Bob'],
        ]);

        self::assertStringContainsString('<title>Groups &amp; &quot;rings&quot;</title>', $html);
        self::assertStringContainsString('<li><a href="/phil_wiki_page?wiki=course-1&amp;slug=algebra">Algebra</a></li>', $html);
        self::assertStringContainsString('<li aria-current="page">Groups &amp; &quot;rings&quot;</li>', $html);
        self::assertStringContainsString('<p>chapter</p>', $html);
        self::assertStringContainsString('<p>Redirected from “groups”</p>', $html);
        self::assertStringContainsString('<div><p>See <a href="/w/x">X</a>.</p></div>', $html);
        self::assertMatchesRegularExpression('/Revision 3\s+· Bob,\s+<time datetime="2026-12-02T10:00:00\+00:00">2026-12-02 10:00<\/time>\s+· <a href="\/w\/groups\/history">History<\/a>/', $html);
        self::assertStringContainsString('<li><a href="/phil_wiki_category?wiki=course-1&amp;category=Proofs%20%26%20lemmas">Proofs &amp; lemmas</a></li>', $html);
        self::assertStringContainsString('<h2 id="children">Pages under this one</h2>', $html);
        self::assertStringContainsString('<a href="/phil_wiki_page?wiki=course-1&amp;slug=subgroups">Subgroups</a>', $html);
        self::assertStringContainsString('<h2 id="backlinks">Pages that link here</h2>', $html);
        self::assertStringContainsString('<a href="/phil_wiki_page?wiki=course-1&amp;slug=fields">Fields</a>', $html);
        self::assertStringNotContainsString('class="notice"', $html);
    }

    public function testABarePageShowsItsContentAlone(): void
    {
        $html = $this->render('page', ['view' => new PageView($this->page(self::PAGE, 'Algebra'), $this->revision(1, 'bob')), 'body_html' => '<p>x</p>', 'page_route' => 'p'], 'fr');

        self::assertStringContainsString('<h1>Algebra</h1>', $html);
        self::assertMatchesRegularExpression('/Révision 1\s+· bob,\s+<time[^>]+>2026-12-02 10:00<\/time>\s+<\/p>/', $html);
        self::assertStringNotContainsString('<nav', $html);
        self::assertStringNotContainsString('<h2', $html);
        self::assertStringNotContainsString('Redirigé', $html);
        self::assertStringContainsString('/p?wiki=course-1&amp;slug=algebra', $this->render('page', ['view' => new PageView($this->page(self::CHILD, 'Child'), $this->revision(1, 'bob')), 'body_html' => '', 'ancestors' => [$this->page(self::PAGE, 'Algebra')], 'page_route' => 'p', 'category_route' => 'c', 'categories' => [new Category(self::CHILD, self::WIKI, 'Proofs')]]));
        self::assertStringContainsString('/c?wiki=course-1&amp;category=Proofs', $this->render('page', ['view' => new PageView($this->page(self::CHILD, 'Child'), $this->revision(1, 'bob')), 'body_html' => '', 'category_route' => 'c', 'categories' => [new Category(self::CHILD, self::WIKI, 'Proofs')]]));
    }

    public function testTheProtectionSaysWhetherTheReaderMayEditAndWhy(): void
    {
        $page = $this->page(self::PAGE, 'Algebra');
        $view = new PageView($page, $this->revision(1, 'bob'));
        $protection = new Protection(self::PAGE, Gesture::Edit, 'sysop', 'Edit war', 'admin', new DateTimeImmutable('2026-12-01 UTC'), new DateTimeImmutable('2026-12-31 12:00 UTC'));

        $html = $this->render('page', ['view' => $view, 'body_html' => '', 'protection' => new ProtectionDecision(false, $protection)]);
        self::assertMatchesRegularExpression('/<p class="notice">\s+This page is protected: you may not edit it.\s+Reason: Edit war.\s+Until <time datetime="2026-12-31T12:00:00\+00:00">2026-12-31 12:00<\/time>\s+<\/p>/', $html);

        $cascaded = new Protection(self::PARENT, Gesture::Edit, 'sysop', 'Template', 'admin', new DateTimeImmutable('2026-12-01 UTC'), cascade: true);
        $html = $this->render('page', ['view' => $view, 'body_html' => '', 'protection' => new ProtectionDecision(true, $cascaded)], 'fr');
        self::assertMatchesRegularExpression('/Cette page est protégée, mais vous pouvez la modifier.\s+Motif : Template.\s+La protection vient d’une page qui inclut celle-ci./', $html);
        self::assertStringNotContainsString('Jusqu’au', $html);

        self::assertStringNotContainsString('class="notice"', $this->render('page', ['view' => $view, 'body_html' => '', 'protection' => new ProtectionDecision(true)]));

        $page->protect(true);
        self::assertStringContainsString('<p class="notice">This page is protected: only some members edit it.</p>', $this->render('page', ['view' => $view, 'body_html' => '']));
        self::assertStringContainsString('<p class="notice">This page is protected: only some members edit it.</p>', $this->render('page', ['view' => $view, 'body_html' => '', 'protection' => new ProtectionDecision(true)]));
    }

    public function testTheApplicationPutsItsActionsInTheirBlock(): void
    {
        $override = '{% extends "@PhilWiki/page.html.twig" %}{% block page_actions %}<a>edit {{ page.id }}</a>{% endblock %}';

        self::assertStringContainsString('<a>edit '.self::PAGE.'</a>', $this->render('override', ['view' => new PageView($this->page(self::PAGE, 'Algebra'), $this->revision(1, 'bob')), 'body_html' => ''], 'en', $override));
    }

    public function testTheHistoryLinksEachRevisionToItsChanges(): void
    {
        $restored = $this->revision(3, 'bob', 'Back to the <first>', 1);
        $html = $this->render('history', [
            'page' => $this->page(self::PAGE, 'Algebra'),
            'revisions' => [$restored, $this->revision(2, 'cy', 'More'), $this->revision(1, 'bob')],
            'names' => ['bob' => 'Bob'],
            'next_url' => '/h?page=2',
        ]);

        self::assertStringContainsString('<title>History of Algebra</title>', $html);
        self::assertStringContainsString('<p><a href="/phil_wiki_page?wiki=course-1&amp;slug=algebra">Back to the page</a></p>', $html);
        self::assertMatchesRegularExpression('/<li id="revision-3">\s+Revision 3\s+· Bob,\s+<time datetime="2026-12-02T10:00:00\+00:00">2026-12-02 10:00<\/time>\s+· 2 bytes\s+· restores revision 1\s+· <q>Back to the &lt;first&gt;<\/q>\s+· <a href="\/phil_wiki_compare\?id='.self::PAGE.'&amp;from=2&amp;to=3">changes<\/a>/', $html);
        self::assertMatchesRegularExpression('/<li id="revision-2">\s+Revision 2\s+· cy,.*?· 2 bytes\s+· <q>More<\/q>\s+· <a href="[^"]+from=1&amp;to=2">changes<\/a>/s', $html);
        self::assertMatchesRegularExpression('/<li id="revision-1">\s+Revision 1\s+· Bob,.*?· 2 bytes\s+<\/li>/s', $html);
        self::assertStringContainsString('<a href="/h?page=2" rel="next">Older</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testAnEmptyHistorySaysSoAndTheRestoreFormGoesInItsBlock(): void
    {
        $html = $this->render('history', ['page' => $this->page(self::PAGE, 'Algèbre'), 'revisions' => [], 'previous_url' => '/h', 'page_route' => 'p'], 'fr');

        self::assertStringContainsString('<h1>Historique de Algèbre</h1>', $html);
        self::assertStringContainsString('Aucune révision sur cette page de l’historique.', $html);
        self::assertStringContainsString('<a href="/h" rel="prev">Plus récentes</a>', $html);
        self::assertStringContainsString('/p?wiki=course-1', $html);

        $override = '{% extends "@PhilWiki/history.html.twig" %}{% block revision_actions %}<form>restore {{ revision.number }}</form>{% endblock %}';
        $html = $this->render('override', ['page' => $this->page(self::PAGE, 'Algebra'), 'revisions' => [$this->revision(2, 'bob'), $this->revision(1, 'bob')], 'compare_route' => 'c'], 'en', $override);
        self::assertStringContainsString('<form>restore 2</form>', $html);
        self::assertStringContainsString('<form>restore 1</form>', $html);
        self::assertStringContainsString('/c?id='.self::PAGE.'&amp;from=1&amp;to=2', $html);
    }

    public function testAnErasedRevisionShowsWhoAndWhenOnly(): void
    {
        $erased = $this->revision(2, 'cy', 'Phone number');
        $erased->erase(new DateTimeImmutable('2026-12-03 08:30 UTC'));

        $override = '{% extends "@PhilWiki/history.html.twig" %}{% block revision_actions %}<form>restore {{ revision.number }}</form>{% endblock %}';
        $html = $this->render('override', ['page' => $this->page(self::PAGE, 'Algèbre'), 'revisions' => [$this->revision(3, 'bob'), $erased, $this->revision(1, 'bob')], 'compare_route' => 'c'], 'fr', $override);

        self::assertMatchesRegularExpression('/<li id="revision-2">\s+Révision 2\s+· cy,\s+<time datetime="2026-12-02T10:00:00\+00:00">2026-12-02 10:00<\/time>\s+· effacée <time datetime="2026-12-03T08:30:00\+00:00">2026-12-03 08:30<\/time>\s+<\/li>/', $html);
        self::assertStringNotContainsString('Phone', $html);
        self::assertStringNotContainsString('<form>restore 2</form>', $html);
        self::assertStringContainsString('<form>restore 3</form>', $html);
        self::assertStringNotContainsString('from=2&amp;to=3', $html, 'No comparison takes the erased revision in.');
        self::assertStringNotContainsString('from=1&amp;to=2', $html);
        self::assertStringContainsString('<form>restore 1</form>', $html);
        self::assertStringContainsString('· erased <time', $this->render('history', ['page' => $this->page(self::PAGE, 'Algebra'), 'revisions' => [$erased]]));
    }

    public function testTheComparisonShowsBothRevisionsAndTheChanges(): void
    {
        $html = $this->render('compare', [
            'page' => $this->page(self::PAGE, 'Algebra'),
            'from' => $this->revision(1, 'bob'),
            'to' => $this->revision(2, 'cy', 'Clearer'),
            'diff_html' => '<p>A <del>group</del><ins>ring</ins>.</p>',
            'history_url' => '/h',
            'names' => ['bob' => 'Bob'],
        ]);

        self::assertStringContainsString('<title>Algebra: revision 1 to revision 2</title>', $html);
        self::assertMatchesRegularExpression('/<a href="\/phil_wiki_page\?wiki=course-1&amp;slug=algebra">Back to the page<\/a>\s+· <a href="\/h">History<\/a>/', $html);
        self::assertMatchesRegularExpression('/<dt>Revision 1<\/dt>\s+<dd>\s+Bob,\s+<time[^>]+>2026-12-02 10:00<\/time>\s+<\/dd>/', $html);
        self::assertMatchesRegularExpression('/<dt>Revision 2<\/dt>\s+<dd>\s+cy,\s+<time[^>]+>2026-12-02 10:00<\/time>\s+· <q>Clearer<\/q>\s+<\/dd>/', $html);
        self::assertStringContainsString('<div><p>A <del>group</del><ins>ring</ins>.</p></div>', $html);

        $html = $this->render('compare', ['page' => $this->page(self::PAGE, 'Algebra'), 'from' => $this->revision(1, 'bob'), 'to' => $this->revision(2, 'bob'), 'diff_html' => '', 'page_route' => 'p'], 'fr');
        self::assertStringContainsString('<h1>Algebra : de la révision 1 à la révision 2</h1>', $html);
        self::assertStringNotContainsString('Historique', $html);
        self::assertStringContainsString('/p?wiki=course-1', $html);
    }

    public function testBothLanguagesNameTheSameMessages(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_wiki+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilWiki');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_wiki+intl-icu.'.$language.'.php', $language, 'phil_wiki+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.'?'.http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986)));

        return $twig->render('override' === $template ? 'override' : '@PhilWiki/'.$template.'.html.twig', $context);
    }

    private function page(string $id, string $title): Page
    {
        return new Page($id, self::WIKI, $title, new DateTimeImmutable('2026-12-01 UTC'));
    }

    private function revision(int $number, string $author, string $summary = '', ?int $restoredFrom = null): Revision
    {
        return new Revision('01JKR0000000000000000000'.str_pad((string) $number, 2, '0', \STR_PAD_LEFT), self::PAGE, $number, $author, 'Algebra', '{}', $summary, new DateTimeImmutable('2026-12-02 10:00 UTC'), $restoredFrom);
    }
}
