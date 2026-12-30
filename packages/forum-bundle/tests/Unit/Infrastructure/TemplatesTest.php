<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ForumBundle\Application\ThreadPage;
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Forum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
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
    private const string THREAD = '01JKT00000000000000000000A';

    private const string OTHER = '01JKT00000000000000000000B';

    private const string FIRST = '01JKP00000000000000000000A';

    private const string SECOND = '01JKP00000000000000000000B';

    private const string ELSEWHERE = '01JKP00000000000000000000C';

    public function testTheListingShowsEachThreadWithItsCountsAndOffersTheOtherOrders(): void
    {
        $forum = new Forum('algebra', 'Algebra <I>', 'math');
        $forum->rename('Algebra <I>', 'Groups & rings');
        $forum->slowDown(30);

        $pinned = $this->thread(self::THREAD, 'Read <this> first', 'https://example.org/rules?a=1&b=2', ['rules']);
        $pinned->pin(true);
        $pinned->countReplies(2, new DateTimeImmutable('2026-12-03 09:00 UTC'));
        $pinned->countVotes(1);

        $closed = $this->thread(self::OTHER, 'Old question', null, []);
        $closed->close(new DateTimeImmutable('2026-12-02 UTC'));
        $closed->archive(new DateTimeImmutable('2026-12-02 UTC'));
        $closed->show(Visibility::Hidden);

        $html = $this->render('threads', [
            'forum' => $forum,
            'threads' => [$pinned, $closed],
            'sort' => ThreadSort::Hot,
            'sort_urls' => ['hot' => '/f?sort=hot', 'top' => '/f?sort=top'],
            'names' => ['bob' => 'Bob'],
            'breadcrumbs' => [['title' => 'Math', 'url' => '/f/math']],
            'subforums' => [['title' => 'Exercises', 'url' => '/f/exercises']],
            'next_url' => '/f?page=2',
        ]);

        self::assertStringContainsString('<title>Algebra &lt;I&gt;</title>', $html);
        self::assertStringContainsString('<li><a href="/f/math">Math</a></li>', $html);
        self::assertStringContainsString('<li aria-current="page">Algebra &lt;I&gt;</li>', $html);
        self::assertStringContainsString('<p>Groups &amp; rings</p>', $html);
        self::assertStringContainsString('Slow mode: one reply per member every 30 seconds.', $html);
        self::assertStringContainsString('<li><a href="/f/exercises">Exercises</a></li>', $html);
        self::assertStringContainsString('<strong aria-current="page">Hot</strong>', $html);
        self::assertStringContainsString('<a href="/f?sort=top">Top</a>', $html);
        self::assertMatchesRegularExpression('/<li class="pinned">\s+<strong>Pinned<\/strong> ·\s+<a href="\/phil_forum_thread\?id='.self::THREAD.'">Read &lt;this&gt; first<\/a>\s+· <a href="https:\/\/example.org\/rules\?a=1&amp;b=2" rel="ugc nofollow noopener noreferrer">link<\/a>\s+· <span>#rules<\/span>\s+· 2 replies\s+· 1 vote\s+· Bob,\s+<time datetime="2026-12-03T09:00:00\+00:00">2026-12-03<\/time>/', $html);
        self::assertMatchesRegularExpression('/<li class="hidden">\s+<a href="[^"]+'.self::OTHER.'">Old question<\/a>\s+· no reply\s+· no vote\s+· closed\s+· archived\s+· hidden\s+· Bob,/', $html);
        self::assertStringContainsString('<a href="/f?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('rel="prev"', $html);
    }

    public function testAnEmptyForumSaysSoWithoutOrdersNorPages(): void
    {
        $html = $this->render('threads', ['forum' => new Forum('algebra', 'Algèbre'), 'threads' => [], 'sort' => ThreadSort::Latest, 'previous_url' => '/p'], 'fr');

        self::assertStringContainsString('<h1>Algèbre</h1>', $html);
        self::assertStringContainsString('Aucun fil pour l’instant.', $html);
        self::assertStringNotContainsString('Mode lent', $html);
        self::assertStringNotContainsString('aria-current', $html);
        self::assertStringContainsString('<a href="/p" rel="prev">Précédente</a>', $html);
        self::assertStringContainsString('/t?id='.self::THREAD, $this->render('threads', ['forum' => new Forum('algebra', 'Algebra'), 'threads' => [$this->thread(self::THREAD, 'Title', null, [])], 'sort' => ThreadSort::Latest, 'thread_route' => 't']));
    }

    public function testTheFormerTextsAreLinkedForThoseWhoMayReadThem(): void
    {
        $thread = $this->thread(self::THREAD, 'Title', null, []);
        $thread->revise('Title', null, 'Other.', [], 'bob', new DateTimeImmutable('2026-12-01 11:00 UTC'));

        $post = new Post(self::FIRST, self::THREAD, 'cy', 'Text.', null, new DateTimeImmutable('2026-12-01 12:00 UTC'));
        $post->revise('Other.', 'cy', new DateTimeImmutable('2026-12-01 13:00 UTC'));

        $page = new ThreadPage($thread, [$post], PostSort::Oldest, false);

        self::assertStringNotContainsString('>edited</a>', $this->render('thread', ['page' => $page]));
        $html = $this->render('thread', ['page' => $page, 'history_urls' => [self::THREAD => '/h?a=1&b=2', self::FIRST => '/h/first']]);
        self::assertStringContainsString('· <a href="/h?a=1&amp;b=2">edited</a>', $html);
        self::assertStringContainsString('· <a href="/h/first">edited</a>', $html);
    }

    public function testTheFormerTextsOfAPost(): void
    {
        $at = new DateTimeImmutable('2026-12-01 12:00 UTC');
        $post = new Post(self::FIRST, self::THREAD, 'cy', 'Text.', null, $at);
        $html = $this->render('history', [
            'post' => $post,
            'thread_url' => '/t#post',
            'names' => ['mod' => 'Mo'],
            'former_texts' => [
                new FormerText(2, 'mod', 'A <title>', 'https://example.org/?a=1&b=2', "A <break>\nhere", $at->modify('+1 hour'), $at->modify('+2 hours')),
                new FormerText(1, null, null, null, 'First.', null, $at->modify('+1 hour')),
            ],
        ]);

        self::assertStringContainsString('<title>Former texts</title>', $html);
        self::assertStringContainsString('<a href="/t#post">Back to the post</a>', $html);
        self::assertStringContainsString('<h2 id="version-2">Version 2</h2>', $html);
        self::assertStringContainsString('<strong>A &lt;title&gt;</strong>', $html);
        self::assertStringContainsString('<a href="https://example.org/?a=1&amp;b=2" rel="ugc nofollow noopener noreferrer">', $html);
        self::assertStringContainsString("A &lt;break&gt;<br />\nhere", $html);
        self::assertMatchesRegularExpression('/Mo,\s+<time datetime="2026-12-01T13:00:00\+00:00">2026-12-01 13:00<\/time> ·\s+replaced on <time datetime="2026-12-01T14:00:00\+00:00">/', $html);
        self::assertMatchesRegularExpression('/First\.<\/div>\s+<p>\s+<time datetime="2026-12-01T12:00:00\+00:00">/', $html);
        self::assertMatchesRegularExpression('/<p>\s+replaced on <time datetime="2026-12-01T13:00:00\+00:00">/', $this->render('history', ['former_texts' => [new FormerText(1, null, null, null, 'First.', null, $at->modify('+1 hour'))]]));
        self::assertStringContainsString('Ce message n’a pas d’ancien texte.', $this->render('history', ['post' => $post, 'former_texts' => []], 'fr'));
    }

    public function testTheApplicationPutsItsLinkToStartAThread(): void
    {
        $override = '{% extends "@PhilForum/threads.html.twig" %}{% block start_thread %}<a>start</a>{% endblock %}';

        self::assertStringContainsString('<a>start</a>', $this->render('override', ['forum' => new Forum('algebra', 'Algebra'), 'threads' => [], 'sort' => ThreadSort::Latest], 'en', $override));
    }

    public function testAThreadShowsItsRepliesWithTheirParentsAndWhatTheReaderVotedFor(): void
    {
        $thread = $this->thread(self::THREAD, 'How do <loops> end?', 'https://example.org/loops', ['help']);
        $thread->countReplies(3, new DateTimeImmutable('2026-12-02 12:00 UTC'));
        $thread->countVotes(4);
        $thread->schedule(TimerAction::Close, new DateTimeImmutable('2026-12-10 18:00 UTC'));
        $thread->slowDown(60);
        $thread->revise('How do <loops> end?', 'https://example.org/loops', "With a <break>\nor a condition?", ['help'], 'ana', new DateTimeImmutable('2026-12-01 11:00 UTC'));

        $first = new Post(self::FIRST, self::THREAD, 'bob', "A <break>.\nOr a return.", null, new DateTimeImmutable('2026-12-01 12:00 UTC'));
        $first->countVotes(2);

        $second = new Post(self::SECOND, self::THREAD, 'cy', 'Agreed.', self::FIRST, new DateTimeImmutable('2026-12-01 13:00 UTC'));
        $second->revise('Agreed!', 'ana', new DateTimeImmutable('2026-12-01 14:00 UTC'));
        $second->show(Visibility::Hidden);

        $third = new Post(self::ELSEWHERE, self::THREAD, 'cy', 'Late.', self::OTHER, new DateTimeImmutable('2026-12-01 15:00 UTC'));

        $html = $this->render('thread', [
            'page' => new ThreadPage($thread, [$first, $second, $third], PostSort::Oldest, false),
            'voted' => [self::THREAD, self::FIRST],
            'sort_urls' => ['oldest' => '/t?sort=oldest', 'votes' => '/t?sort=votes'],
            'forum_url' => '/f/algebra',
            'names' => ['bob' => 'Bob'],
            'next_url' => '/t?page=2',
        ]);

        self::assertStringContainsString('<title>How do &lt;loops&gt; end?</title>', $html);
        self::assertStringContainsString('<p><a href="/f/algebra">Back to the forum</a></p>', $html);
        self::assertStringContainsString('<p>This thread closes on <time datetime="2026-12-10T18:00:00+00:00">2026-12-10 18:00</time></p>', $html);
        self::assertStringContainsString('Slow mode: one reply per member every 60 seconds.', $html);
        self::assertStringContainsString('<p><a href="https://example.org/loops" rel="ugc nofollow noopener noreferrer">https://example.org/loops</a></p>', $html);
        self::assertStringContainsString('<p><span>#help</span> </p>', $html);
        self::assertStringContainsString("<div>With a &lt;break&gt;<br />\nor a condition?</div>", $html);
        self::assertMatchesRegularExpression('/4 votes · you voted for it\s+· Bob,\s+<time datetime="2026-12-01T10:00:00\+00:00">2026-12-01<\/time>\s+· edited/', $html);
        self::assertStringContainsString('<h2 id="replies">3 replies</h2>', $html);
        self::assertStringContainsString('<strong aria-current="page">Oldest</strong>', $html);
        self::assertStringContainsString('<a href="/t?sort=votes">Best</a>', $html);
        self::assertMatchesRegularExpression('/<article id="post-'.self::FIRST.'">\s+<div>A &lt;break&gt;.<br \/>\nOr a return.<\/div>\s+<p>\s+2 votes · you voted for it\s+· Bob,/', $html);
        self::assertMatchesRegularExpression('/<article id="post-'.self::SECOND.'" class="hidden">\s+<p>\s+<a href="#post-'.self::FIRST.'">In reply to this post<\/a>\s+<\/p>\s+<p class="notice">A moderator hid this reply: only the moderators see it.<\/p>\s+<div>Agreed!<\/div>\s+<p>\s+no vote\s+· cy,.*?<\/time>\s+· edited/s', $html);
        self::assertMatchesRegularExpression('/<article id="post-'.self::ELSEWHERE.'">\s+<p>\s+In reply to a post on another page\s+<\/p>/', $html);
        self::assertStringContainsString('<a href="/t?page=2" rel="next">Next</a>', $html);
        self::assertStringNotContainsString('class="notice">This thread', $html);
    }

    public function testAThreadAnsweringItsOwnTitleLinksTheRepliesToItAndAClosedOneTakesNoReplyForm(): void
    {
        $thread = $this->thread(self::THREAD, 'Link only', 'https://example.org/', []);
        $reply = new Post(self::FIRST, self::THREAD, 'bob', 'Nice.', self::THREAD, new DateTimeImmutable('2026-12-01 12:00 UTC'));
        $page = new ThreadPage($thread, [$reply], PostSort::Votes, false);
        $override = '{% extends "@PhilForum/thread.html.twig" %}{% block reply_form %}<form>reply</form>{% endblock %}';

        $html = $this->render('override', ['page' => $page], 'en', $override);
        self::assertStringContainsString('<a href="#post-'.self::THREAD.'">In reply to this post</a>', $html);
        self::assertStringContainsString('<form>reply</form>', $html);
        self::assertStringNotContainsString('<div></div>', $html);
        self::assertStringNotContainsString('Back to the forum', $html);

        $thread->close(new DateTimeImmutable('2026-12-02 UTC'));
        $html = $this->render('override', ['page' => $page], 'fr', $override);
        self::assertStringContainsString('<p class="notice">Ce fil est fermé : il ne prend plus de réponses.</p>', $html);
        self::assertStringNotContainsString('<form>reply</form>', $html);

        $thread->archive(new DateTimeImmutable('2026-12-03 UTC'));
        $thread->open();

        $html = $this->render('override', ['page' => $page], 'fr', $override);
        self::assertStringContainsString('<p class="notice">Ce fil est archivé : il ne prend ni réponses ni votes.</p>', $html);
        self::assertStringNotContainsString('<form>reply</form>', $html);
    }

    public function testAHiddenThreadWithoutRepliesSaysSo(): void
    {
        $thread = $this->thread(self::THREAD, 'Hidden', null, []);
        $thread->show(Visibility::Hidden);
        $thread->pin(true);

        $html = $this->render('thread', ['page' => new ThreadPage($thread, [], PostSort::Oldest, false)], 'fr');

        self::assertStringContainsString('<article id="post-'.self::THREAD.'" class="hidden">', $html);
        self::assertStringContainsString('<p><strong>Épinglé</strong></p>', $html);
        self::assertStringContainsString('seule la modération le voit.', $html);
        self::assertStringContainsString('Aucune réponse pour l’instant.', $html);
        self::assertStringNotContainsString('<nav', $html);
    }

    public function testTheApplicationRendersTheBodiesAndPutsItsFormsInTheBlocks(): void
    {
        $thread = $this->thread(self::THREAD, 'How do loops end?', null, []);
        $reply = new Post(self::FIRST, self::THREAD, 'bob', 'Never.', null, new DateTimeImmutable('2026-12-01 12:00 UTC'));
        $override = '{% extends "@PhilForum/thread.html.twig" %}'
            .'{% block post_body %}<em>{{ post.id }}</em>{% endblock %}'
            .'{% block thread_actions %}<form>thread {{ post.id }}</form>{% endblock %}'
            .'{% block post_actions %}<form>vote {{ post.id }}</form>{% endblock %}';

        $html = $this->render('override', ['page' => new ThreadPage($thread, [$reply], PostSort::Oldest, false)], 'en', $override);

        self::assertStringContainsString('<div><em>'.self::THREAD.'</em></div>', $html);
        self::assertStringContainsString('<div><em>'.self::FIRST.'</em></div>', $html);
        self::assertStringContainsString('<form>thread '.self::THREAD.'</form>', $html);
        self::assertStringContainsString('<form>vote '.self::FIRST.'</form>', $html);
        self::assertStringNotContainsString('Never.', $html);
    }

    public function testBothLanguagesNameEveryCaseTheTemplatesTranslate(): void
    {
        $catalogues = [];

        foreach (['en', 'fr'] as $locale) {
            $catalogue = require \dirname(__DIR__, 3).'/translations/phil_forum+intl-icu.'.$locale.'.php';
            self::assertIsArray($catalogue);
            $catalogues[$locale] = $catalogue;
        }

        self::assertSame(array_keys($catalogues['en']), array_keys($catalogues['fr']));

        foreach ([
            ...array_map(static fn (ThreadSort $case): string => 'thread_sort.'.$case->value, ThreadSort::cases()),
            ...array_map(static fn (PostSort $case): string => 'post_sort.'.$case->value, PostSort::cases()),
            ...array_map(static fn (TimerAction $case): string => 'timer.'.$case->value, TimerAction::cases()),
        ] as $key) {
            self::assertArrayHasKey($key, $catalogues['en']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $locale = 'en', string $override = ''): string
    {
        $root = \dirname(__DIR__, 3);
        $files = new FilesystemLoader();
        $files->addPath($root.'/templates', 'PhilForum');

        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', $root.'/translations/phil_forum+intl-icu.'.$language.'.php', $language, 'phil_forum+intl-icu');
        }

        $twig = new Environment(new ChainLoader([new ArrayLoader(['override' => $override]), $files]), ['strict_variables' => true]);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addFunction(new TwigFunction('path', static fn (string $route, array $parameters = []): string => '/'.$route.'?'.http_build_query($parameters)));

        return $twig->render('override' === $template ? 'override' : '@PhilForum/'.$template.'.html.twig', $context);
    }

    /**
     * @param list<string> $tags
     */
    private function thread(string $id, string $title, ?string $link, array $tags): Thread
    {
        return new Thread($id, 'algebra', 'bob', $title, $link, null === $link ? 'The body.' : null, $tags, new DateTimeImmutable('2026-12-01 10:00 UTC'));
    }
}
