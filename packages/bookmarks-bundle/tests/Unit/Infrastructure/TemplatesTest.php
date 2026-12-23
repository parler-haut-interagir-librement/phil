<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\BookmarkFiles;
use Phil\BookmarksBundle\Application\Netscape\ExportOmissions;
use Phil\BookmarksBundle\Application\Netscape\ImportStatus;
use Phil\BookmarksBundle\Application\SharedBookmark;
use Phil\BookmarksBundle\Application\SharedList;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Links\LinkTargets;
use Phil\BookmarksBundle\Tests\Unit\Fixture\World;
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
    private const string LIST = '01JKM00000000000000000000A';

    private const string OTHER_LIST = '01JKM00000000000000000000B';

    private const string BOOKMARK = '01JKB00000000000000000000A';

    private const string REMOVED = '01JKB00000000000000000000B';

    public function testTheBookmarksShowTheirNoteOnItsLinesTheirListAndTheirReminder(): void
    {
        $kept = $this->bookmark(self::BOOKMARK, new Target('lesson', '1'), 'Vectors <1>');
        $kept->annotate("Read twice.\n\nThen the <exercises>.");
        $kept->file(self::LIST);
        $kept->remind(new DateTimeImmutable('2026-12-09 08:00 UTC'), new DateTimeImmutable('2026-12-02 UTC'));

        $removed = $this->bookmark(self::REMOVED, new Target('lesson', '2'), 'Gone');
        $removed->targetRemoved(new DateTimeImmutable('2026-12-03 UTC'));

        $shared = new BookmarkList(self::OTHER_LIST, 'ana', 'Shared one', new DateTimeImmutable('2026-12-01 UTC'));
        $shared->share(str_repeat('a', 64), new DateTimeImmutable('2026-12-01 UTC'));

        $html = $this->render('bookmarks', [
            'bookmarks' => [$kept, $removed],
            'lists' => [new BookmarkList(self::LIST, 'ana', 'Exam', new DateTimeImmutable('2026-12-01 UTC')), $shared],
            'list_urls' => [self::LIST => '/lists/exam'],
            'target_urls' => ['lesson:1' => '/lessons/1', 'lesson:2' => '/lessons/2'],
            'next_url' => '/bookmarks?page=2',
        ]);

        self::assertStringContainsString('<title>Bookmarks</title>', $html);
        self::assertStringContainsString('<strong aria-current="page">All bookmarks</strong>', $html);
        self::assertStringContainsString('<a href="/lists/exam">Exam</a>', $html);
        self::assertMatchesRegularExpression('/Shared one\s+· shared/', $html);
        self::assertMatchesRegularExpression('/<a href="\/lessons\/1">Vectors &lt;1&gt;<\/a>\s+· <time datetime="2026-12-02T10:00:00\+00:00">2026-12-02<\/time>\s+· Exam\s+· reminder on <time datetime="2026-12-09T08:00:00\+00:00">2026-12-09 08:00<\/time>/', $html);
        self::assertStringContainsString("<p class=\"note\">Read twice.<br />\n<br />\nThen the &lt;exercises&gt;.</p>", $html);
        self::assertStringContainsString('<span class="removed">Gone · this content was removed</span>', $html);
        self::assertStringNotContainsString('/lessons/2', $html);
        self::assertStringContainsString('<a href="/bookmarks?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testAListShowsItsNameAndWhetherItIsShared(): void
    {
        $list = new BookmarkList(self::LIST, 'ana', 'Exam', new DateTimeImmutable('2026-12-01 UTC'));
        $other = new BookmarkList(self::OTHER_LIST, 'ana', 'Other', new DateTimeImmutable('2026-12-01 UTC'));
        $bookmark = $this->bookmark(self::BOOKMARK, new Target('lesson', '1'), 'Vectors');
        $bookmark->file(self::LIST);

        $html = $this->render('bookmarks', ['bookmarks' => [$bookmark], 'list' => $list, 'lists' => [$list, $other], 'all_url' => '/bookmarks'], 'fr');

        self::assertStringContainsString('<h1>Exam</h1>', $html);
        self::assertStringContainsString('<a href="/bookmarks">Tous les signets</a>', $html);
        self::assertStringContainsString('<strong aria-current="page">Exam</strong>', $html);
        self::assertMatchesRegularExpression('/<li>\s+Other\s+<\/li>/', $html);
        self::assertMatchesRegularExpression('/Vectors\s+· <time[^>]+>2026-12-02<\/time>\s+<\/li>/', $html);
        self::assertStringNotContainsString('lien secret', $html);

        $list->share(str_repeat('b', 64), new DateTimeImmutable('2026-12-02 UTC'));
        self::assertStringContainsString('Quiconque a son lien secret voit cette liste, sans vos notes.', $this->render('bookmarks', ['bookmarks' => [], 'list' => $list, 'lists' => [$list]], 'fr'));
        self::assertMatchesRegularExpression('/<li>\s+Tous les signets\s+<\/li>/', $this->render('bookmarks', ['bookmarks' => [], 'list' => $list, 'lists' => [$list]], 'fr'));
    }

    public function testAnEmptyPageSaysSoWithoutListsNorPages(): void
    {
        $html = $this->render('bookmarks', ['bookmarks' => []], 'fr');

        self::assertStringContainsString('Aucun signet pour l’instant.', $html);
        self::assertStringNotContainsString('<nav', $html);

        $list = new BookmarkList(self::LIST, 'ana', 'Exam', new DateTimeImmutable('2026-12-01 UTC'));
        self::assertStringContainsString('Cette liste ne contient aucun signet.', $this->render('bookmarks', ['bookmarks' => [], 'list' => $list], 'fr'));
    }

    public function testTheApplicationPutsItsFormsInTheBlocks(): void
    {
        $bookmark = $this->bookmark(self::BOOKMARK, new Target('lesson', '1'), 'Vectors');
        $override = '{% extends "@PhilBookmarks/bookmarks.html.twig" %}'
            .'{% block tools %}<a>import</a>{% endblock %}'
            .'{% block list_actions %}<form>new list</form>{% endblock %}'
            .'{% block bookmark_actions %}<form>remove {{ bookmark.id }}</form>{% endblock %}';

        $html = $this->render('override', ['bookmarks' => [$bookmark], 'lists' => [new BookmarkList(self::LIST, 'ana', 'Exam', new DateTimeImmutable('2026-12-01 UTC'))]], 'en', $override);

        self::assertStringContainsString('<a>import</a>', $html);
        self::assertStringContainsString('<form>new list</form>', $html);
        self::assertStringContainsString('<form>remove '.self::BOOKMARK.'</form>', $html);
    }

    public function testASharedListShowsNeitherTheMemberNorTheNotesAndKeepsItsSecret(): void
    {
        $html = $this->render('shared_list', [
            'shared' => new SharedList('Exam <prep>', [
                new SharedBookmark(new Target('lesson', '1'), 'Vectors', new DateTimeImmutable('2026-12-02 10:00 UTC')),
                new SharedBookmark(new Target('lesson', '2'), 'Matrices', new DateTimeImmutable('2026-12-02 11:00 UTC')),
            ]),
            'target_urls' => ['lesson:1' => '/lessons/1'],
            'previous_url' => '/s/x?page=1',
        ]);

        self::assertStringContainsString('<title>Exam &lt;prep&gt;</title>', $html);
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        self::assertStringContainsString('<meta name="referrer" content="no-referrer">', $html);
        self::assertStringContainsString('<a href="/lessons/1" rel="noreferrer">Vectors</a>', $html);
        self::assertMatchesRegularExpression('/<li>\s+Matrices\s+· <time datetime="2026-12-02T11:00:00\+00:00">/', $html);
        self::assertStringContainsString('<a href="/s/x?page=1" rel="prev noreferrer">Previous</a>', $html);
        self::assertStringNotContainsString('rel="next', $html);
        self::assertStringContainsString('Cette liste ne contient aucun signet.', $this->render('shared_list', ['shared' => new SharedList('Exam', []), 'next_url' => '/n'], 'fr'));
        self::assertStringContainsString('rel="next noreferrer"', $this->render('shared_list', ['shared' => new SharedList('Exam', []), 'next_url' => '/n'], 'fr'));
    }

    public function testThePreviewShowsTheNotesTheListsAndThatEveryBookmarkIsPrivate(): void
    {
        $world = new World();
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());
        $world->bookmarks->add('ana', new Target('link', 'https://example.org/kept'), 'Kept');
        $file = '<DL><DT><H3>Courses</H3><DL>'
            .'<DT><A HREF="https://example.org/2025" ADD_DATE="1700000000" PRIVATE="0" TAGS="school,2025">Programme</A><DD>First paragraph.'."\n\n".'Second &lt;one&gt;.'
            .'<DT><A HREF="https://example.org/2026">Programme</A>'
            .'</DL><DT><A HREF="https://example.org/kept">Kept</A><DD>'.str_repeat('a', 1_001)
            .'</DL>';

        $html = $this->render('import', ['preview' => $files->preview('ana', $file)]);

        self::assertStringContainsString('<title>Before the import</title>', $html);
        self::assertMatchesRegularExpression('/2 bookmarks to import.\s+New list: Courses./', $html);
        self::assertStringContainsString('Every bookmark imported is private', $html);
        self::assertMatchesRegularExpression('/<strong>Programme<\/strong><br>\s+<code>https:\/\/example.org\/2025<\/code>\s+<br><time datetime="2023-11-14T22:13:20\+00:00">2023-11-14<\/time>\s+<p class="note">First paragraph.<br \/>\n<br \/>\nSecond &lt;one&gt;.<\/p>\s+<p>Tags, not kept: school, 2025<\/p>\s+<\/td>\s+<td>Courses<\/td>\s+<td>\s+Private\s+<br>The file marked it public.\s+<\/td>\s+<td>Imported<\/td>/', $html);
        self::assertMatchesRegularExpression('/<code>https:\/\/example.org\/2026<\/code>\s+<\/td>\s+<td>Courses<\/td>\s+<td>\s+Private\s+<\/td>/', $html);
        self::assertMatchesRegularExpression('/The note is cut to its first 1,000 characters.<\/p>\s+<\/td>\s+<td>No list<\/td>\s+<td>\s+Private\s+<\/td>\s+<td>Already in your bookmarks<\/td>/', $html);

        $override = '{% extends "@PhilBookmarks/import.html.twig" %}{% block confirm %}<form>confirm</form>{% endblock %}';
        self::assertStringContainsString('<form>confirm</form>', $this->render('override', ['preview' => $files->preview('ana', $file)], 'en', $override));
        self::assertStringNotContainsString('<form>confirm</form>', $this->render('override', ['preview' => $files->preview('ana', $file), 'done' => true], 'en', $override));
        self::assertStringNotContainsString('<form>confirm</form>', $this->render('override', ['preview' => $files->preview('ana', '')], 'en', $override));
    }

    public function testTheImportDoneSaysWhatItDidInFrench(): void
    {
        $world = new World();
        $files = new BookmarkFiles($world->bookmarks, $world->lists, $world->repository, new LinkTargets());

        $html = $this->render('import', ['preview' => $files->import('ana', '<A HREF="https://example.org/">A</A><A HREF="mailto:x">B</A>'), 'done' => true], 'fr');

        self::assertStringContainsString('<h1>Import terminé</h1>', $html);
        self::assertStringContainsString('1 signet importé.', $html);
        self::assertStringNotContainsString('Nouvelle', $html);
        self::assertStringContainsString('Laissé de côté : aucun contenu ici à cette adresse', $html);
        self::assertStringContainsString('Le fichier ne contient aucun lien.', $this->render('import', ['preview' => $files->preview('ana', '')], 'fr'));
    }

    public function testTheExportSaysWhatItsFileLeavesOut(): void
    {
        $lesson = $this->bookmark(self::BOOKMARK, new Target('lesson', '1'), 'Vectors <1>');
        $dated = $this->bookmark(self::REMOVED, new Target('link', 'https://example.org/'), 'Example');
        $dated->remind(new DateTimeImmutable('2026-12-09 08:00 UTC'), new DateTimeImmutable('2026-12-02 UTC'));

        $override = '{% extends "@PhilBookmarks/export.html.twig" %}{% block download %}<a>download</a>{% endblock %}';

        $html = $this->render('override', ['omissions' => new ExportOmissions([$lesson], [$dated])], 'en', $override);

        self::assertStringContainsString('<title>Before the export</title>', $html);
        self::assertMatchesRegularExpression('/<h2>1 bookmark is not in the file: it has no web address.<\/h2>\s+<ul>\s+<li>Vectors &lt;1&gt;<\/li>/', $html);
        self::assertMatchesRegularExpression('/<h2>1 bookmark is in the file without its reminder.<\/h2>\s+<ul>\s+<li>\s+Example\s+· reminder on <time datetime="2026-12-09T08:00:00\+00:00">2026-12-09 08:00<\/time>/', $html);
        self::assertStringContainsString('<a>download</a>', $html);
        self::assertStringNotContainsString('all your bookmarks', $html);

        $html = $this->render('override', ['omissions' => new ExportOmissions([], [])], 'fr', $override);

        self::assertStringContainsString('Le fichier contient tous vos signets.', $html);
        self::assertStringContainsString('<a>download</a>', $html);
        self::assertStringNotContainsString('<h2>', $html);
    }

    public function testTheButtonSaysWhetherTheTargetIsKept(): void
    {
        $html = $this->render('toggle', ['bookmarked' => true, 'action' => '/b/toggle?x=1&y=2', 'token' => 'tok"en', 'label' => 'Vectors']);

        self::assertStringContainsString('<form method="post" action="/b/toggle?x=1&amp;y=2" class="phil-bookmark-toggle">', $html);
        self::assertStringContainsString('<input type="hidden" name="_token" value="tok&quot;en">', $html);
        self::assertMatchesRegularExpression('/<button type="submit" aria-pressed="true" aria-label="Take Vectors out of your bookmarks">\s+Kept\s+<\/button>/', $html);
        self::assertMatchesRegularExpression('/aria-pressed="false" aria-label="Garder Vectors dans vos signets">\s+Garder\s+</', $this->render('toggle', ['bookmarked' => false, 'action' => '/t', 'token' => 't', 'label' => 'Vectors'], 'fr'));
    }

    public function testBothLanguagesNameEveryCaseTheTemplatesTranslate(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_bookmarks+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));

        foreach (ImportStatus::cases() as $status) {
            self::assertArrayHasKey('status.'.$status->value, $catalogues['en']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilBookmarks');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_bookmarks+intl-icu.'.$language.'.php', $language, 'phil_bookmarks+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));

        return $twig->render('override' === $template ? 'override' : '@PhilBookmarks/'.$template.'.html.twig', $context);
    }

    private function bookmark(string $id, Target $target, string $label): Bookmark
    {
        return new Bookmark($id, 'ana', $target, $label, new DateTimeImmutable('2026-12-02 10:00 UTC'));
    }
}
