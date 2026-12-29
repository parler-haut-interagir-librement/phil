<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Closure;
use Phil\TranslationBundle\Domain\Model\TermRecord;
use Phil\TranslationMemory\Glossary\Term;
use Phil\TranslationMemory\Glossary\TermHit;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\MemoryMatch;
use Phil\TranslationMemory\Memory\MemoryUnit;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Application\PublicationPage;
use Phil\TranslationUi\Application\QueuePage;
use Phil\TranslationUi\Domain\Enum\QueueFilter;
use Phil\TranslationUi\Domain\Enum\SegmentAction;
use Phil\TranslationUi\Domain\Exception\SegmentRefused;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Domain\ValueObject\PluralRow;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;
use Phil\TranslationUi\Infrastructure\Http\DocumentPreview;
use Phil\TranslationUi\Infrastructure\Http\LanguageNames;
use Phil\TranslationUi\Infrastructure\Http\OverviewController;
use Phil\TranslationUi\Infrastructure\Http\Pages;
use Phil\TranslationUi\Infrastructure\Http\QueueController;
use Phil\TranslationUi\Infrastructure\Http\SegmentController;
use Phil\TranslationUi\Infrastructure\Http\SessionPageMode;
use Phil\TranslationUi\Tests\Unit\Fixture\Documents;
use Phil\TranslationUi\Tests\Unit\Fixture\Screens;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Html\HtmlFilter;
use Phil\Ujo\Html\HtmlRenderer;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;

/**
 * What each page is drawn with, and where each form leads. The pages themselves are drawn in the functional suite.
 */
#[CoversClass(DocumentPreview::class)]
#[CoversClass(LanguageNames::class)]
#[CoversClass(OverviewController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(QueueController::class)]
#[CoversClass(SegmentController::class)]
final class ScreensTest extends TestCase
{
    private Screens $screens;

    protected function setUp(): void
    {
        $this->screens = new Screens();
    }

    public function testTheContentsWithHowFarEachLanguageStands(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello', 'World'), languages: ['fr', 'de']);
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $this->screens->world->policy->languages = ['fr', 'fr-CA'];

        $response = $this->screens->overview()->overview($this->screens->get(locale: 'fr'));

        self::assertSame(['drawn', 200, 'no-store, private', 'same-origin'], [$response->getContent(), $response->getStatusCode(), $response->headers->get('Cache-Control'), $response->headers->get('Referrer-Policy')]);
        self::assertSame('@PhilTranslationUi/overview.html.twig', $this->screens->drawn->template);
        $rows = $this->context('rows');
        self::assertIsArray($rows);
        self::assertCount(2, $rows, 'the messages are the second');
        $first = $rows[0];
        self::assertIsArray($first);
        self::assertSame($page, $first['document']);
        $readings = $first['readings'];
        self::assertIsArray($readings);
        self::assertSame(['fr'], array_keys($readings), 'neither the language the content is not meant for, nor the one of others');
        self::assertInstanceOf(DocumentReading::class, $readings['fr']);
        self::assertSame(50, $readings['fr']->percent());
        self::assertSame([null, null, true, false, 'layout.html.twig'], array_map($this->context(...), ['previous', 'next', 'has_page_mode', 'is_page_mode_on', 'layout']));
        self::assertSame(['fr', 'fr-CA', 'de'], self::tags($this->context('languages')));
        self::assertIsString($this->context('token'));
        self::assertNotSame('', $this->context('token'));
        $names = $this->context('names');
        self::assertInstanceOf(LanguageNames::class, $names);
        self::assertSame(['français', 'français (Canada)'], [$names->of(LanguageTag::of('fr')), $names->of(LanguageTag::of('fr-CA'))]);

        $this->screens->overview(false)->overview($this->screens->get());
        self::assertSame([false, false], [$this->context('has_page_mode'), $this->context('is_page_mode_on')]);
    }

    /**
     * @param int|null $previous
     * @param int|null $next
     */
    #[DataProvider('places')]
    public function testTheListIsReadTwentyFiveContentsAtATime(int $from, string $first, int $count, mixed $previous, mixed $next): void
    {
        for ($place = 0; $place < 59; ++$place) {
            $this->screens->world->documents->add('c'.$place, Documents::page('x'));
        }

        $this->screens->overview()->overview($this->screens->get(['from' => (string) $from]));
        $rows = $this->context('rows');
        self::assertIsArray($rows);
        self::assertIsArray($rows[0]);
        self::assertInstanceOf(SiteDocument::class, $rows[0]['document']);

        self::assertSame([$first, $count, $previous, $next], [$rows[0]['document']->reference, \count($rows), $this->context('previous'), $this->context('next')]);
    }

    /**
     * Sixty contents, the messages included.
     *
     * @return iterable<string, array{int, string, int, int|null, int|null}>
     */
    public static function places(): iterable
    {
        yield 'the first page' => [0, 'c0', 25, null, 25];
        yield 'the second' => [25, 'c25', 25, 0, 50];
        yield 'the last' => [50, 'c50', 10, 25, null];
        yield 'a page of seven digits' => [1_000_000, 'c50', 10, 25, null];
        yield 'the greatest number' => [\PHP_INT_MAX, 'c50', 10, 25, null];
        yield 'before the start' => [-4, 'c0', 25, null, 25];
        yield 'between two pages' => [10, 'c10', 25, 0, 35];
        yield 'the last full page' => [35, 'c35', 25, 10, null];
    }

    public function testAContentGoneSinceTheListWasReadIsLeftOut(): void
    {
        $this->screens->world->documents->all = ['a' => $this->screens->world->documents->add('a', Documents::page('A'))];
        $this->screens->overview()->overview($this->screens->get());
        self::assertIsArray($this->context('rows'));
        self::assertCount(2, $this->context('rows'));
    }

    public function testAContentSideBySide(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello', 'World'));
        $this->screens->overview()->document($this->screens->get(), 'a');

        self::assertSame('@PhilTranslationUi/document.html.twig', $this->screens->drawn->template);
        self::assertSame([$page, [0, 1], 2, null, null, ['fr', 'fr-CA', 'de'], 3, '/documents/a?from=0'], array_map($this->context(...), ['document', 'positions', 'total', 'previous', 'next', 'chosen', 'max_columns', 'return']));
        self::assertSame(['fr', 'fr-CA', 'de'], self::tags($this->context('possible')));
        self::assertSame(['fr', 'fr-CA', 'de'], self::columns($this->context('columns')));

        $this->screens->overview()->document($this->screens->get(['languages' => ['de', 'it', ['x'], 'fr']]), 'a');
        self::assertSame(['fr', 'de'], $this->context('chosen'));
        self::assertSame(['fr', 'de'], self::columns($this->context('columns')));

        $this->screens->overview()->document($this->screens->get(['languages' => ['it']]), 'a');
        self::assertSame(['fr', 'fr-CA', 'de'], $this->context('chosen'));

        $this->screens->world->policy->languages = ['de', 'fr'];
        $this->screens->overview()->document($this->screens->get(['languages' => ['fr-CA', 'de']]), 'a');
        self::assertSame(['de'], $this->context('chosen'));
        self::assertSame(['fr', 'de'], self::tags($this->context('possible')));
    }

    /**
     * @param list<int> $positions
     */
    #[DataProvider('texts')]
    public function testALongContentIsReadAHundredTextsAtATime(int $from, array $positions, ?int $previous, ?int $next, int $texts = 250): void
    {
        $this->screens->world->documents->add('a', Documents::page(...array_map(static fn (int $text): string => 'Text '.$text, 0 === $texts ? [] : range(1, $texts))));
        $this->screens->overview()->document($this->screens->get(['from' => (string) $from]), 'a');

        self::assertSame([$positions, $previous, $next], [$this->context('positions'), $this->context('previous'), $this->context('next')]);
    }

    /**
     * @return iterable<string, array{0: int, 1: list<int>, 2: int|null, 3: int|null, 4?: int}>
     */
    public static function texts(): iterable
    {
        yield 'the first page' => [0, range(0, 99), null, 100];
        yield 'the second' => [100, range(100, 199), 0, 200];
        yield 'the last' => [200, range(200, 249), 100, null];
        yield 'a page of seven digits' => [9_999_999, range(200, 249), 100, null];
        yield 'just enough' => [0, range(0, 99), null, null, 100];
        yield 'between two pages' => [30, range(30, 129), 0, 130];
        yield 'no text' => [50, [], null, null, 0];
    }

    /**
     * A content in its own language is found with the first language it is translated into.
     */
    public function testAContentWrittenInALanguageOfTheSite(): void
    {
        $this->screens->world->documents->add('a', Documents::page('Bonjour'), 'fr');
        $this->screens->overview()->document($this->screens->get(), 'a');

        self::assertSame(['fr-CA', 'de'], $this->context('chosen'));
    }

    public function testBeforePublishing(): void
    {
        for ($place = 0; $place < 60; ++$place) {
            $this->screens->world->documents->add('c'.$place, Documents::page('x'), isPublished: 0 === $place);
        }

        $this->screens->overview()->publication($this->screens->get(), 'fr_ca');
        self::assertSame('@PhilTranslationUi/publication.html.twig', $this->screens->drawn->template);
        self::assertSame(['fr-CA'], self::tags([$this->context('language')]));
        self::assertSame([false, null], [$this->context('only_waiting'), $this->context('previous')]);
        self::assertInstanceOf(PublicationPage::class, $this->context('page'));
        self::assertCount(50, $this->context('page')->lines);

        $this->screens->overview()->publication($this->screens->get(['waiting' => '1']), 'fr');
        self::assertTrue($this->context('only_waiting'));
        self::assertInstanceOf(PublicationPage::class, $this->context('page'));
        self::assertCount(49, $this->context('page')->lines);

        foreach ([[50, 0], [1_000_000, 0], [10, 0]] as [$from, $previous]) {
            $this->screens->overview()->publication($this->screens->get(['from' => (string) $from]), 'fr');
            self::assertSame($previous, $this->context('previous'));
        }
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('switches')]
    public function testTheLinksOnTheSiteAreTurnedOnAndOff(array $fields, bool $isOn, string $location): void
    {
        $request = $this->screens->post($fields);
        $request->getSession()->set(SessionPageMode::SESSION_KEY, true);
        $response = $this->screens->overview()->pageMode($request);

        self::assertSame([$location, 303, $isOn], [$response->getTargetUrl(), $response->getStatusCode(), $request->getSession()->has(SessionPageMode::SESSION_KEY)]);
    }

    /**
     * @return iterable<string, array{array<string, string>, bool, string}>
     */
    public static function switches(): iterable
    {
        yield 'on, then to the site' => [['on' => '1', 'return' => '/app/'], true, '/app/'];
        yield 'on, to another site' => [['on' => '1', 'return' => '//evil.example/'], true, '/'];
        yield 'on, to nowhere' => [['on' => '1'], true, '/'];
        yield 'off' => [['on' => '0', 'return' => '/app/'], false, '/'];
        yield 'a form cut short' => [[], false, '/'];
    }

    public function testTheReviewOfALanguage(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello', 'World'));
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $this->screens->queue()($this->screens->get(), 'fr');

        self::assertSame('@PhilTranslationUi/queue.html.twig', $this->screens->drawn->template);
        self::assertSame([QueueFilter::ToReview, QueueFilter::cases(), ['a' => true], true, ['filter' => 'to-review', 'from' => 0, 'skip' => 0], false, '/review/fr?filter=to-review&from=0&skip=0'], array_map($this->context(...), ['filter', 'filters', 'can_review', 'is_first', 'place', 'done', 'return']));
        self::assertSame(['fr'], self::tags([$this->context('language')]));
        self::assertInstanceOf(QueuePage::class, $this->context('page'));
        self::assertCount(1, $this->context('page')->views);

        $this->screens->world->policy->canReview = false;
        $this->screens->queue()($this->screens->get(['filter' => 'missing', 'skip' => '1', 'done' => '1']), 'fr');
        self::assertSame([['a' => false], false, true, ['filter' => 'missing', 'from' => 0, 'skip' => 1]], array_map($this->context(...), ['can_review', 'is_first', 'done', 'place']));

        $this->screens->queue()($this->screens->get(['from' => '1000000', 'skip' => '-1']), 'fr');
        self::assertSame([false, ['filter' => 'to-review', 'from' => 1_000_000, 'skip' => 0]], [$this->context('is_first'), $this->context('place')]);
        $this->screens->queue()($this->screens->get(['from' => '-1']), 'fr');
        self::assertTrue($this->context('is_first'));
    }

    public function testATextAndAllThatHelpsToTranslateIt(): void
    {
        $world = $this->screens->world;
        $page = $world->documents->add('a', Documents::page('Before', 'Hello world', 'After'));
        $world->store->add(new MemoryUnit(LanguageTag::of('en'), LanguageTag::of('fr'), 'Hello worlds', 'Bonjour les mondes'));
        $world->translate($page, 'fr', 'Hello world', 'p2/text');
        $world->translate($page, 'de', 'Hallo Welt', 'p2/text');
        $world->terms->save(TermRecord::of(LanguageTag::of('en'), LanguageTag::of('fr'), new Term('world', ['monde'])));

        $response = $this->screens->segment()->edit($this->screens->get(['key' => 'p2/text', 'done' => 'save', 'return' => '/fr/a']), 'a', 'fr');

        self::assertSame(['@PhilTranslationUi/segment.html.twig', 200], [$this->screens->drawn->template, $response->getStatusCode()]);
        self::assertSame([SegmentAction::Save, null, null, $page, 3, null, null, [], [], true, 100_000, '/fr/a'], array_map($this->context(...), ['done', 'error', 'written', 'document', 'total', 'change', 'message', 'source_plurals', 'target_plurals', 'can_review', 'max_target', 'return']));
        self::assertSame(['p1/text', 'p2/text', 'p3/text'], array_map(self::key(...), [$this->context('before'), $this->context('view'), $this->context('after')]));
        self::assertSame(['de'], array_map(static fn (mixed $view): string => $view instanceof SegmentView ? $view->language->value : '', (array) $this->context('others')));
        self::assertContains('Bonjour les mondes', array_map(static fn (mixed $match): string => $match instanceof MemoryMatch ? $match->unit->target : '', (array) $this->context('suggestions')));
        self::assertSame(['world'], array_map(static fn (mixed $hit): string => $hit instanceof TermHit ? $hit->text : '', (array) $this->context('terms')));
        self::assertNotSame([], $this->context('checks'));

        $this->screens->segment()->edit($this->screens->get(['key' => 'p1/text', 'done' => 'x', 'return' => 'https://evil.example/']), 'a', 'fr');
        self::assertSame([null, null, ''], array_map($this->context(...), ['done', 'before', 'return']));
        $this->screens->segment()->edit($this->screens->get(['key' => 'p3/text']), 'a', 'fr');
        self::assertNull($this->context('after'));

        $world->policy->languages = ['fr'];
        $this->screens->segment()->edit($this->screens->get(['key' => 'p2/text']), 'a', 'fr');
        self::assertSame([], $this->context('others'), 'the languages of others are not shown');
    }

    public function testWhatChangedInTheSource(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello world'));
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $this->screens->world->rewrite($page, Documents::page('Hello <b>big</b> world'));
        $this->screens->segment()->edit($this->screens->get(['key' => 'p1/text']), 'a', 'fr');

        self::assertIsString($this->context('change'));
        self::assertStringContainsString('big', $this->context('change'));
    }

    public function testAMessageShowsItsPlurals(): void
    {
        $this->screens->files->write('en', 'messages+intl-icu', ['stars' => '{n, plural, one {# star} other {# stars}}']);
        $page = $this->screens->world->site->get('messages:messages');
        self::assertInstanceOf(SiteDocument::class, $page);
        $key = 'm'.hash('xxh128', 'stars').'/text';
        $this->screens->segment()->edit($this->screens->get(['key' => $key]), 'messages:messages', 'fr');

        self::assertSame([['id' => 'stars', 'icu' => true], []], [$this->context('message'), $this->context('target_plurals')]);
        self::assertSame('1.0 stars', self::row($this->context('source_plurals'))->text);

        $this->screens->world->translate($page, 'fr', '{n, plural, one {# point} other {# points}}', $key);
        $this->screens->segment()->edit($this->screens->get(['key' => $key]), 'messages:messages', 'fr');
        self::assertSame('1,0 point', self::row($this->context('target_plurals'))->text);
    }

    public function testAFormSavesAndLeadsBackToTheText(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $shown = $this->screens->world->view($page, 'fr')->shown();
        $response = $this->screens->segment()->save($this->screens->post(['key' => 'p1/text', 'action' => 'save', 'target' => 'Bonjour', 'shown' => $shown, 'return' => '/fr/a']), 'a', 'fr');

        self::assertSame(['/documents/a/fr?key=p1/text&done=save&return=/fr/a', 303], [$response->headers->get('Location'), $response->getStatusCode()]);
        self::assertSame('Bonjour', $this->screens->world->record('a', 'fr')->segment()->target);
        self::assertCount(1, $this->screens->listener->told);

        $shown = $this->screens->world->view($page, 'fr')->shown();
        $response = $this->screens->segment()->save($this->screens->post(['key' => 'p1/text', 'action' => 'clear', 'shown' => $shown, 'return' => '//evil.example']), 'a', 'fr');
        self::assertSame('/documents/a/fr?key=p1/text&done=clear', $response->headers->get('Location'));
    }

    public function testAFormOfTheReviewLeadsBackToItsPlace(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $fields = ['key' => 'p1/text', 'action' => 'approve', 'target' => 'Bonjour', 'shown' => $this->screens->world->view($page, 'fr')->shown(), 'queue_filter' => 'to-review'];
        $response = $this->screens->segment()->save($this->screens->post([...$fields, 'queue_from' => '3', 'queue_skip' => '7']), 'a', 'fr');

        self::assertSame('/review/fr?filter=to-review&from=3&skip=7&done=1', $response->headers->get('Location'));
        self::assertSame(SegmentState::Reviewed, $this->screens->world->record('a', 'fr')->segment()->state);

        $response = $this->screens->segment()->save($this->screens->post([...$fields, 'shown' => $this->screens->world->view($page, 'fr')->shown(), 'queue_from' => '-3', 'queue_skip' => '-7']), 'a', 'fr');
        self::assertSame('/review/fr?filter=to-review&from=0&skip=0&done=1', $response->headers->get('Location'));
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusals')]
    public function testARefusalKeepsWhatThePersonWrote(array $fields, int $status, string $refusal, ?string $written): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $response = $this->screens->segment()->save($this->screens->post(['key' => 'p1/text', 'shown' => $this->screens->world->view($page, 'fr')->shown(), 'return' => '/fr/a', ...$fields]), 'a', 'fr');

        self::assertSame([$status, $written, '/fr/a', null], [$response->getStatusCode(), $this->context('written'), $this->context('return'), $this->context('done')]);
        self::assertInstanceOf(SegmentRefused::class, $this->context('error'));
        self::assertSame($refusal, $this->context('error')->translationKey);
        self::assertSame([], $this->screens->listener->told);
    }

    /**
     * @return iterable<string, array{array<string, string>, int, string, string|null}>
     */
    public static function refusals(): iterable
    {
        yield 'it changed' => [['action' => 'save', 'target' => 'Bonjour', 'shown' => 'x'], Response::HTTP_CONFLICT, 'error.changed', 'Bonjour'];
        yield 'nothing written' => [['action' => 'save', 'target' => ' '], Response::HTTP_UNPROCESSABLE_ENTITY, 'error.empty', ' '];
        yield 'a form cut short' => [['action' => 'approve'], Response::HTTP_UNPROCESSABLE_ENTITY, 'error.empty', ''];
        yield 'an action without text' => [['action' => 'clear', 'target' => 'Bonjour', 'shown' => ''], Response::HTTP_CONFLICT, 'error.changed', null];
    }

    public function testThePreviewShowsEveryTranslationAndWhereTheTextIs(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello', 'World', 'Bye'));
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $this->screens->world->suggest($page, 'fr-CA', '<b>Monde</b><script>alert(1)</script>', 'p2/text');
        $this->screens->segment()->preview($this->screens->get(['key' => 'p2/text']), 'a', 'fr-CA');

        self::assertSame('@PhilTranslationUi/preview.html.twig', $this->screens->drawn->template);
        self::assertSame([$page, 'p2/text', true], [$this->context('document'), $this->context('key'), $this->context('is_highlighted')]);
        self::assertSame(['fr-CA'], self::tags([$this->context('language')]));
        $html = $this->context('preview');
        self::assertIsString($html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('<mark id="phil-translated"><b>Monde</b>', $html);
        self::assertStringContainsString('<a class="phil-translation-mark" href="/documents/a/fr-CA?key=p1/text" aria-label="Translate “Bonjour”">✎</a>Bonjour', $html);
        self::assertStringContainsString('</a>Bye', $html);

        $this->screens->segment()->preview($this->screens->get(), 'a', 'fr');
        self::assertSame(['', false], [$this->context('key'), $this->context('is_highlighted')]);
    }

    public function testAMarkWrittenInALinkMakesNoScriptInThePreview(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $this->screens->world->translate($page, 'fr', '<a href="java%F4%8F%BF%B0script:alert(1)">Bonjour</a>');
        $this->screens->segment()->preview($this->screens->get(), 'a', 'fr');

        self::assertIsString($this->context('preview'));
        self::assertStringContainsString('<a href="java%EF%BF%BDscript:alert(1)">Bonjour</a>', $this->context('preview'));
    }

    public function testATextOfThePreviewThatHoldsNoLinkIsListed(): void
    {
        $this->screens->world->documents->add('a', new Document([new Block('i1', 'image', ['file' => ['url' => 'https://example.org/a.png'], 'caption' => 'A cat', 'alt' => 'A black cat'])]));
        $this->screens->segment()->preview($this->screens->get(), 'a', 'fr');

        self::assertIsString($this->context('preview'));
        self::assertStringContainsString('Texts of this page that are not visible, or cannot hold a link</h2>', $this->context('preview'));
    }

    /**
     * @param class-string<Throwable> $expected
     * @param Closure(Screens): mixed $asked
     */
    #[DataProvider('closed')]
    public function testWhatIsClosed(string $expected, Closure $asked): void
    {
        $this->screens->world->documents->add('a', Documents::page('Hello'), languages: ['fr', 'de']);

        $this->expectException($expected);
        $asked($this->screens);
    }

    /**
     * @return iterable<string, array{class-string<Throwable>, Closure(Screens): mixed}>
     */
    public static function closed(): iterable
    {
        $pages = [
            'the text' => static fn (Screens $screens, string $document, string $language): Response => $screens->segment()->edit($screens->get(['key' => 'p1/text']), $document, $language),
            'the preview' => static fn (Screens $screens, string $document, string $language): Response => $screens->segment()->preview($screens->get(), $document, $language),
            'the form' => static fn (Screens $screens, string $document, string $language): Response => $screens->segment()->save($screens->post(['key' => 'p1/text', 'action' => 'save']), $document, $language),
        ];

        foreach ($pages as $page => $open) {
            yield $page.' of a language the site does not have' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $open($screens, 'a', 'it')];
            yield $page.' of a language the content is not meant for' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $open($screens, 'a', 'fr-CA')];
            yield $page.' of a content that does not exist' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $open($screens, 'b', 'fr')];

            // The same answer whether the content exists or not.
            foreach (['a', 'b'] as $document) {
                yield $page.' of the content '.$document.', for someone else' => [AccessDeniedException::class, static function (Screens $screens) use ($open, $document): Response {
                    $screens->world->policy->languages = ['de'];

                    return $open($screens, $document, 'fr');
                }];
            }
        }

        foreach (['a', 'b'] as $document) {
            yield 'the content '.$document.' for nobody' => [AccessDeniedException::class, static function (Screens $screens) use ($document): Response {
                $screens->world->policy->languages = [];

                return $screens->overview()->document($screens->get(), $document);
            }];
        }

        yield 'a content that does not exist' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->overview()->document($screens->get(), 'b')];
        yield 'a text that does not exist' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->segment()->edit($screens->get(['key' => "p1/text\0"]), 'a', 'fr')];
        yield 'an action that does not exist' => [BadRequestHttpException::class, static fn (Screens $screens): Response => $screens->segment()->save($screens->post(['key' => 'p1/text', 'action' => 'delete']), 'a', 'fr')];
        yield 'a form of another site' => [AccessDeniedHttpException::class, static fn (Screens $screens): Response => $screens->segment()->save($screens->post(['key' => 'p1/text', 'action' => 'save', 'target' => 'x'], 'cross-site'), 'a', 'fr')];
        yield 'a switch of another site' => [AccessDeniedHttpException::class, static fn (Screens $screens): Response => $screens->overview()->pageMode($screens->post(['on' => '1'], 'cross-site'))];
        yield 'a switch for someone who translates nothing' => [AccessDeniedException::class, static function (Screens $screens): Response {
            $screens->world->policy->languages = [];

            return $screens->overview()->pageMode($screens->post(['on' => '1']));
        }];
        yield 'a switch of a site without the mode' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->overview(false)->pageMode($screens->post(['on' => '1']))];
        yield 'a list that does not exist' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->queue()($screens->get(['filter' => 'all']), 'fr')];
        yield 'the review of a language the site does not have' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->queue()($screens->get(), 'it')];
        yield 'the report of a language the site does not have' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->overview()->publication($screens->get(), 'it')];
        yield 'the preview of messages' => [NotFoundHttpException::class, static fn (Screens $screens): Response => $screens->segment()->preview($screens->get(), 'messages:messages', 'fr')];
    }

    private function context(string $name): mixed
    {
        self::assertArrayHasKey($name, $this->screens->drawn->context);

        return $this->screens->drawn->context[$name];
    }

    /**
     * @return list<string>
     */
    private static function tags(mixed $languages): array
    {
        self::assertIsArray($languages);

        return array_map(static fn (mixed $language): string => $language instanceof LanguageTag ? $language->value : '', array_values($languages));
    }

    /**
     * @return list<string>
     */
    private static function columns(mixed $readings): array
    {
        self::assertIsArray($readings);
        self::assertTrue(array_is_list($readings));

        return array_map(static fn (mixed $reading): string => $reading instanceof DocumentReading ? $reading->language->value : '', $readings);
    }

    private static function key(mixed $view): string
    {
        return $view instanceof SegmentView ? $view->segment->key : '';
    }

    /**
     * The row of 1.0.
     */
    private static function row(mixed $rows): PluralRow
    {
        self::assertIsArray($rows);
        self::assertInstanceOf(PluralRow::class, $rows[2]);

        return $rows[2];
    }

    /**
     * The only language of the person is not one of the content, or there is no such content.
     */
    public function testAPersonOfOneLanguage(): void
    {
        $this->screens->world->policy->languages = ['de'];
        $this->screens->world->documents->add('a', Documents::page('Hello'), languages: ['fr']);

        foreach (['a', 'b'] as $document) {
            try {
                $this->screens->overview()->document($this->screens->get(), $document);
                self::fail('Found.');
            } catch (NotFoundHttpException $notFound) {
                self::assertSame(404, $notFound->getStatusCode());
            }
        }
    }

    public function testNoMoreThanThreeLanguagesFitSideBySide(): void
    {
        $screens = new Screens(['fr', 'fr-CA', 'de', 'es']);
        $screens->world->documents->add('a', Documents::page('Hello'), languages: ['fr-CA', 'de', 'es', 'fr']);
        $screens->overview()->document($screens->get(), 'a');
        self::assertSame(['fr', 'fr-CA', 'de'], $screens->drawn->context['chosen'] ?? null);

        $screens->world->documents->add('a', Documents::page('Hello'), languages: ['fr-CA', 'es']);
        $screens->overview()->document($screens->get(), 'a');
        self::assertIsArray($screens->drawn->context['possible'] ?? null);
        self::assertTrue(array_is_list($screens->drawn->context['possible']));
    }

    public function testTheListSaysThatTheLinksAreShown(): void
    {
        $request = $this->screens->get();
        $request->getSession()->set(SessionPageMode::SESSION_KEY, true);
        $this->screens->overview()->overview($request);

        self::assertTrue($this->context('is_page_mode_on'));
    }

    public function testTheRightToApproveIsAskedOnceForEachContent(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello', 'World'));
        $this->screens->world->translate($page, 'fr', 'Bonjour');
        $this->screens->world->translate($page, 'fr', 'Monde', 'p2/text');
        $this->screens->queue()($this->screens->get(), 'fr');

        self::assertSame(1, $this->screens->world->policy->asked);
    }

    public function testATextIsShownInEachOtherLanguage(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $this->screens->world->translate($page, 'fr-CA', 'Allô');
        $this->screens->world->translate($page, 'de', 'Hallo');
        $this->screens->segment()->edit($this->screens->get(['key' => 'p1/text']), 'a', 'fr');

        self::assertIsArray($this->context('others'));
        self::assertCount(2, $this->context('others'));
    }

    /**
     * A text that names the mark of the highlight is not one.
     */
    public function testATextIsNotTakenForItsHighlight(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $this->screens->world->translate($page, 'fr', '&lt;mark id="phil-translated"&gt;');
        $this->screens->segment()->preview($this->screens->get(['key' => 'gone']), 'a', 'fr');

        self::assertFalse($this->context('is_highlighted'));
    }

    /**
     * The renderer of the application draws the preview, with what it adds to the blocks.
     */
    public function testThePreviewIsDrawnAsTheSiteIs(): void
    {
        $page = $this->screens->world->documents->add('a', Documents::page('Hello'));
        $filter = self::createStub(HtmlFilter::class);
        $filter->method('filter')->willReturn('<p>As the site draws it</p>');
        $preview = new DocumentPreview($this->screens->world->segmenter, new Ujo(renderer: HtmlRenderer::default()->withFilter($filter)));

        self::assertSame('<p>As the site draws it</p>', $preview->html($this->screens->world->read($page, 'fr'), static fn (): string => '/', static fn (string $excerpt): string => $excerpt, 'Hidden', ''));
    }
}
