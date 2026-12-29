<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Infrastructure;

use Closure;
use Dom\HTMLDocument;
use LogicException;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\MessageDocuments;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Application\SiteLanguages;
use Phil\TranslationUi\Application\TextMarks;
use Phil\TranslationUi\Infrastructure\Http\MarkedPageListener;
use Phil\TranslationUi\Infrastructure\Http\SessionPageMode;
use Phil\TranslationUi\Infrastructure\Http\StreamedMarks;
use Phil\TranslationUi\Infrastructure\Translation\MarkingTranslator;
use Phil\TranslationUi\Tests\Unit\Fixture\Mode;
use Phil\TranslationUi\Tests\Unit\Fixture\OtherTranslator;
use Phil\TranslationUi\Tests\Unit\Fixture\Policy;
use Phil\TranslationUi\Tests\Unit\Fixture\Router;
use Phil\TranslationUi\Tests\Unit\Fixture\Translator;
use Phil\TranslationUi\Tests\Unit\Fixture\World;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\Translation\Translator as SymfonyTranslator;

#[CoversClass(MarkedPageListener::class)]
#[CoversClass(MarkingTranslator::class)]
#[CoversClass(SessionPageMode::class)]
#[CoversClass(StreamedMarks::class)]
final class PageModeTest extends TestCase
{
    private Mode $mode;

    private PageMarks $marks;

    protected function setUp(): void
    {
        $this->mode = new Mode();
        $this->marks = new PageMarks();
    }

    public function testAMessageIsMarkedForATranslator(): void
    {
        $translator = $this->translator();

        self::assertSame(TextMarks::wrap(1, 'Bonjour'), $translator->trans('hello'));
        self::assertSame(TextMarks::wrap(2, 'Bonjour Ada'), $translator->trans('name', ['%name%' => 'Ada'], 'messages', 'fr'));
        self::assertSame(['messages:messages', 'fr', 'm'.hash('xxh128', 'hello').'/text'], [$this->marks->all()[1]->document, $this->marks->all()[1]->language->value, $this->marks->all()[1]->key]);
        self::assertSame('Bonjour Ada', $this->marks->all()[2]->excerpt);
        // Read in English for want of French: it is the one to translate.
        self::assertSame(TextMarks::wrap(3, 'Only here'), $translator->trans('only'));
        self::assertSame(TextMarks::wrap(4, 'Only here'), $translator->trans('only', locale: 'fr_CA'));
    }

    /**
     * @param array{0: string|null, 1?: array<string, string>, 2?: string|null, 3?: string|null} $arguments
     * @param Closure(Mode, Policy): void|null                                                   $change
     */
    #[DataProvider('unmarked')]
    public function testTheOtherTextsAreLeftAlone(string $expected, array $arguments, int $asked = 0, ?Closure $change = null): void
    {
        $policy = new Policy();
        $change?->__invoke($this->mode, $policy);

        self::assertSame($expected, $this->translator(policy: $policy)->trans(...$arguments));
        self::assertSame([], $this->marks->all());
        self::assertSame($asked, $this->mode->asked, 'the session is opened only when a text may be marked');
    }

    /**
     * @return iterable<string, array{0: string, 1: array{0: string|null, 1?: array<string, string>, 2?: string|null, 3?: string|null}, 2?: int, 3?: Closure(Mode, Policy): void}>
     */
    public static function unmarked(): iterable
    {
        yield 'nothing' => ['', [null]];
        yield 'an empty text' => [' ', ['blank']];
        yield 'another domain' => ['Mauvais', ['bad', [], 'validators']];
        yield 'the source language' => ['Hello', ['hello', [], null, 'en']];
        yield 'a language the site does not have' => ['Hello', ['hello', [], null, 'de']];
        yield 'a message without source' => ['Orphelin', ['french'], 1];
        yield 'an unknown message' => ['unknown', ['unknown'], 1];
        yield 'a visitor' => ['Bonjour', ['hello'], 1, static function (Mode $mode): void { $mode->isOn = false; }];
        yield 'a translator of another language' => ['Bonjour', ['hello'], 1, static function (Mode $mode, Policy $policy): void { $policy->languages = ['de']; }];
    }

    /**
     * The security of an application may need the translator: the policy is only built when a text is marked.
     */
    public function testThePolicyIsAskedLate(): void
    {
        $this->mode->isOn = false;
        $translator = $this->translator(late: static fn (): TranslationPolicy => throw new LogicException('Too early.'));

        self::assertSame('Bonjour', $translator->trans('hello'));
    }

    public function testItIsTheTranslatorOfTheApplicationOtherwise(): void
    {
        $inner = Translator::of();
        $translator = $this->translator($inner);

        self::assertSame('fr', $translator->getLocale());
        $translator->setLocale('en');
        self::assertSame('en', $inner->getLocale());
        self::assertSame($inner->getCatalogue('fr'), $translator->getCatalogue('fr'));
        self::assertSame($inner->getCatalogue(), $translator->getCatalogue());
        self::assertSame($inner->getCatalogues(), $translator->getCatalogues());
        self::assertSame([], $translator->warmUp('/tmp'));

        $inner->addGlobalParameter('%name%', 'Ada');
        self::assertSame(['%name%' => 'Ada'], $translator->getGlobalParameters());
        self::assertSame(['%name%' => 'Ada'], $this->translator(new DataCollectorTranslator($inner))->getGlobalParameters());
    }

    public function testAPersonTurnsTheModeOnForTheirSession(): void
    {
        $request = $this->request();
        $session = $request->getSession();
        $requests = new RequestStack([$request]);
        $mode = new SessionPageMode($requests);

        self::assertFalse($mode->isTurnedOn($request));
        $mode->turn($request, true);
        self::assertTrue($mode->isTurnedOn($request));
        self::assertTrue($mode->isOn());
        $mode->turn($request, false);
        self::assertFalse($session->has(SessionPageMode::SESSION_KEY));
        self::assertFalse($mode->isTurnedOn($request));
        self::assertTrue($mode->isOn(), 'the page being drawn keeps its mode: its session may be closed');
    }

    /**
     * @param Closure(Request): void $change
     */
    #[DataProvider('requests')]
    public function testTheModeHoldsForPagesReadInABrowser(bool $expected, Closure $change, bool $isOpened = false): void
    {
        $request = $this->request();
        $request->getSession()->set(SessionPageMode::SESSION_KEY, true);
        $change($request);
        $requests = new RequestStack([$request]);

        self::assertSame($expected, new SessionPageMode($requests)->isOn());
        self::assertSame($isOpened, $request->attributes->has(SessionPageMode::SESSION_KEY));
    }

    /**
     * @return iterable<string, array{0: bool, 1: Closure(Request): void, 2?: bool}>
     */
    public static function requests(): iterable
    {
        yield 'a page' => [true, static function (): void {}, true];
        yield 'a form being sent' => [false, static function (Request $request): void { $request->setMethod('POST'); }];
        yield 'a head' => [false, static function (Request $request): void { $request->setMethod('HEAD'); }];
        yield 'a script' => [false, static function (Request $request): void { $request->headers->set('X-Requested-With', 'XMLHttpRequest'); }];
        yield 'an answer in JSON' => [false, static function (Request $request): void { $request->headers->set('Accept', 'application/json, */*'); }];
        yield 'a stateless route' => [false, static function (Request $request): void { $request->attributes->set('_stateless', true); }];
        yield 'a route that says it is not stateless' => [true, static function (Request $request): void { $request->attributes->set('_stateless', false); }, true];
        yield 'a page of the package' => [false, static function (Request $request): void { $request->attributes->set('_route', 'phil_translation_ui_overview'); }];
        yield 'the screen of the bundle' => [false, static function (Request $request): void { $request->attributes->set('_route', 'phil_translation_page'); }];
        yield 'a visitor without a session' => [false, static function (Request $request): void { $request->cookies->remove($request->getSession()->getName()); }, true];
        yield 'turned off' => [false, static function (Request $request): void { $request->getSession()->set(SessionPageMode::SESSION_KEY, 1); }, true];
    }

    public function testNoRequestAndNoSession(): void
    {
        self::assertFalse(new SessionPageMode(new RequestStack())->isOn());

        $request = Request::create('/', server: ['HTTP_ACCEPT' => 'text/html']);
        $requests = new RequestStack([$request]);
        self::assertFalse(new SessionPageMode($requests)->isOn());
        self::assertFalse(new SessionPageMode($requests)->isTurnedOn($request));
        self::assertFalse($request->attributes->has(SessionPageMode::SESSION_KEY));
    }

    public function testATranslatorGetsTheLinksAndNoCacheKeepsThePage(): void
    {
        $marked = $this->marks->mark('page:1', LanguageTag::of('fr'), 'p1/text', 'Été');
        $response = new Response('<p>'.$marked.'</p>', headers: ['Content-Length' => '10', 'ETag' => '"a"', 'Last-Modified' => 'Mon, 01 Mar 2027 12:00:00 GMT', 'Cache-Control' => 'public, max-age=60']);
        $this->respond($response, Request::create('/app.php/fr/a?secret=1', server: ['SCRIPT_NAME' => '/app.php', 'SCRIPT_FILENAME' => '/app.php']));

        self::assertSame('<p><a class="phil-translation-mark" href="/documents/page:1/fr?key=p1/text&amp;return=/app.php/fr/a" aria-label="Traduire « Été »">✎</a>Été</p>', $this->plainSpaces((string) $response->getContent()));
        self::assertSame((string) \strlen((string) $response->getContent()), $response->headers->get('Content-Length'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertFalse($response->headers->has('ETag'));
        self::assertFalse($response->headers->has('Last-Modified'));
    }

    public function testTheTextsWithoutALinkAreListedInTheLanguageOfThePage(): void
    {
        $response = new Response('<img alt="'.$this->marks->mark('page:1', LanguageTag::of('fr'), 'p1/text', 'Été').'">');
        $this->respond($response);

        self::assertStringContainsString('>'.Translator::of()->trans('mark.hidden', [], 'phil_translation_ui').'</h2>', (string) $response->getContent());
    }

    /**
     * Drawn for a translator, a page is not for a cache even when none of its marks is left.
     */
    public function testAPageWhoseMarksAreLostIsNotCachedEither(): void
    {
        $this->marks->mark('page:1', LanguageTag::of('fr'), 'p1/text', 'Été');
        $response = new Response('<p>Été</p>', headers: ['Cache-Control' => 'public, max-age=60']);
        $this->respond($response);

        self::assertSame(['<p>Été</p>', 'no-store, private'], [$response->getContent(), $response->headers->get('Cache-Control')]);
        self::assertFalse($response->headers->has('Content-Length'));
    }

    public function testAVisitorNeverGetsAMark(): void
    {
        $this->mode->isOn = false;
        $response = new Response('<p>'.TextMarks::wrap(7, 'Été').'</p>', headers: ['Cache-Control' => 'public, max-age=60', 'Content-Length' => '99']);
        $this->respond($response);

        self::assertSame(['<p>Été</p>', '12', 'max-age=60, public'], [$response->getContent(), $response->headers->get('Content-Length'), $response->headers->get('Cache-Control')]);
    }

    /**
     * Written by an author, the address passes for a relative one while the mark is in it.
     */
    #[DataProvider('readers')]
    public function testAMarkWrittenInALinkNeverMakesAScript(bool $isOn, string $mark): void
    {
        $this->mode->isOn = $isOn;
        $article = new Ujo()->toHtml(new Document([new Block('p1', 'paragraph', ['text' => 'Voir <a href="java'.$mark.'script:alert(1)">le plan</a>.'])]));
        self::assertStringContainsString('<a href=', $article, 'the link is kept');
        $response = new Response('<h1>'.$this->marks->mark('page:1', LanguageTag::of('fr'), 'p1/text', 'Été').'</h1>'.$article);
        $this->respond($response);

        $link = HTMLDocument::createFromString((string) $response->getContent(), \LIBXML_NOERROR)->querySelector('p a');
        self::assertStringStartsNotWith('javascript', strtolower((string) $link?->getAttribute('href')));
        self::assertFalse(TextMarks::isIn((string) $response->getContent()));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function readers(): iterable
    {
        foreach (['a visitor' => false, 'a translator' => true] as $reader => $isOn) {
            yield $reader.', in an address' => [$isOn, '%F4%8F%BF%B0'];
            yield $reader.', as it is' => [$isOn, TextMarks::OPEN];
            yield $reader.', as a reference' => [$isOn, '&#x10FFF0;'];
            yield $reader.', cut in two' => [$isOn, '%F4%8F%BF%F4%8F%BF%B0%B0'];
        }
    }

    public function testAPageWithoutMarkIsLeftAlone(): void
    {
        $response = new Response('<p>Été', headers: ['Cache-Control' => 'public, max-age=60', 'ETag' => '"a"']);
        $this->respond($response);

        self::assertSame(['<p>Été', '"a"', 'max-age=60, public', 0], [$response->getContent(), $response->headers->get('ETag'), $response->headers->get('Cache-Control'), $this->mode->asked]);
    }

    #[DataProvider('types')]
    public function testOnlyTextsAreCleaned(?string $type, bool $isCleaned): void
    {
        $this->marks->mark('page:1', LanguageTag::of('fr'), 'p1/text', 'x');
        $content = "\x89PNG".TextMarks::wrap(1, 'x');
        $response = new Response($content);
        $response->headers->set('Content-Type', $type);
        $this->respond($response);

        self::assertSame($isCleaned ? "\x89PNGx" : $content, $response->getContent());
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function types(): iterable
    {
        yield 'JSON' => ['application/json', true];
        yield 'JSON-LD' => ['application/ld+json; charset=UTF-8', true];
        yield 'XML' => ['Application/XML', true];
        yield 'a feed' => ['application/atom+xml', true];
        yield 'a script' => ['application/javascript', true];
        yield 'CSV' => ['text/csv', true];
        yield 'an image' => ['image/png', false];
        yield 'events' => ['text/event-stream; charset=UTF-8', false];
        yield 'a PDF' => ['application/pdf', false];
        yield 'an archive' => ['application/octet-stream', false];
        yield 'a type that looks like one' => ['application/jsonish', false];
        yield 'another that looks like one' => ['video/text/x', false];
    }

    public function testAPartOfAPageIsLeftToThePage(): void
    {
        $response = new Response(TextMarks::wrap(1, 'x'));
        $this->respond($response, type: HttpKernelInterface::SUB_REQUEST);

        self::assertSame(TextMarks::wrap(1, 'x'), $response->getContent());
    }

    public function testAFileIsSentAsItIs(): void
    {
        $response = new BinaryFileResponse(__FILE__, headers: ['Content-Type' => 'text/plain']);
        $this->respond($response);

        self::assertFalse($response->getContent());
    }

    /**
     * Written by small pieces, one of them cut in the middle of a mark, as an export written with `fwrite()` may be.
     *
     * @param Closure(string): string $written
     */
    #[DataProvider('encodings')]
    public function testAnAnswerWrittenPieceByPieceHasNoMark(Closure $written): void
    {
        $line = static fn (string $text): string => $written('Été ; '.$text.' ; 100 % & \\ fin').";\n";
        $marked = str_repeat($line(TextMarks::wrap(300, 'œuvre')), 400);
        $response = new StreamedResponse(static function () use ($marked): void {
            foreach (str_split($marked, 8191) as $piece) {
                echo $piece;
            }
        }, headers: ['Content-Type' => 'text/csv']);
        $this->respond($response);

        self::assertSame(str_repeat($line('œuvre'), 400), $this->sent($response));
    }

    /**
     * @return iterable<string, array{Closure(string): string}>
     */
    public static function encodings(): iterable
    {
        yield 'as it is' => [static fn (string $text): string => $text];
        yield 'JSON' => [static fn (string $text): string => json_encode($text, \JSON_THROW_ON_ERROR)];
        yield 'an address' => [rawurlencode(...)];
    }

    /**
     * Cut at every place, whatever its form.
     */
    public function testAMarkIsFoundAcrossTwoPieces(): void
    {
        foreach ([TextMarks::OPEN, '\\udbff\\udff0', '&#x10FFF0;', '%F4%8F%BF%B0'] as $mark) {
            for ($cut = 0; $cut <= \strlen($mark); ++$cut) {
                $marks = new StreamedMarks();

                self::assertSame('Un et deux %', $marks('Un'.substr($mark, 0, $cut), \PHP_OUTPUT_HANDLER_START).$marks(substr($mark, $cut).' et ', \PHP_OUTPUT_HANDLER_WRITE).$marks('deux %', \PHP_OUTPUT_HANDLER_FINAL), $mark.' cut at '.$cut);
            }
        }
    }

    /**
     * Cut at every place, an address in which a mark was written is not made whole.
     */
    public function testAnAddressIsNotMadeAcrossTwoPieces(): void
    {
        foreach (['<a href="java%F4%8F%BF%B0script:alert(1)">' => '<a href="java%EF%BF%BDscript:alert(1)">', '</scr'.TextMarks::OPEN.'ipt>' => "</scr\u{FFFD}ipt>", '<a href="'.TextMarks::OPEN.' javascript:alert(1)">' => "<a href=\"\u{FFFD} javascript:alert(1)\">", '<a href="%F4%8F%BF%B0  //evil.example">' => '<a href="%EF%BF%BD  //evil.example">', '<a href="&#x10FFF0;&#32; https://evil.example">' => '<a href="&#xFFFD;&#32; https://evil.example">'] as $html => $expected) {
            for ($cut = 0; $cut <= \strlen($html); ++$cut) {
                $marks = new StreamedMarks();

                self::assertSame($expected, $marks(substr($html, 0, $cut), \PHP_OUTPUT_HANDLER_START).$marks(substr($html, $cut), \PHP_OUTPUT_HANDLER_FINAL), 'cut at '.$cut);
            }
        }
    }

    public function testOnlyTheLastWordWaits(): void
    {
        $marks = new StreamedMarks();

        self::assertSame('Un', $marks('Un texte', \PHP_OUTPUT_HANDLER_WRITE));
        self::assertSame(' texte <b>gras', $marks(' <b>gras</b', \PHP_OUTPUT_HANDLER_WRITE));
        self::assertSame('', $marks('', \PHP_OUTPUT_HANDLER_WRITE));
        self::assertSame('</b>', $marks('>', \PHP_OUTPUT_HANDLER_FLUSH | \PHP_OUTPUT_HANDLER_FINAL));
    }

    /**
     * A file without a space is not held whole.
     */
    public function testALineOfALongFileIsAWord(): void
    {
        $marks = new StreamedMarks();
        $lines = str_repeat("a;b\n", 16_383);
        $sent = [$marks($lines, \PHP_OUTPUT_HANDLER_WRITE), $marks("a;b\n", \PHP_OUTPUT_HANDLER_WRITE), $marks("a;b\nc", \PHP_OUTPUT_HANDLER_WRITE), $marks('', \PHP_OUTPUT_HANDLER_FINAL)];

        // Hashes: two long texts that differ take seconds to be shown.
        $hash = static fn (string $text): string => hash('sha256', $text);
        self::assertSame(array_map($hash, ['', '', $lines."a;b\na;b", "\nc"]), array_map($hash, $sent));
    }

    public function testAnAnswerOfBytesOrForAVisitorIsNotHeld(): void
    {
        $write = static function (): void {
            echo TextMarks::wrap(1, 'x');
        };
        $image = new StreamedResponse($write, headers: ['Content-Type' => 'image/png']);
        $this->respond($image);
        self::assertSame(TextMarks::wrap(1, 'x'), $this->sent($image));

        $this->mode->isOn = false;
        $visitor = new StreamedResponse($write, headers: ['Content-Type' => 'text/csv']);
        $callback = $visitor->getCallback();
        $this->respond($visitor);
        self::assertSame(TextMarks::wrap(1, 'x'), $this->sent($visitor));
        self::assertEquals($callback, $visitor->getCallback());
        self::assertSame(2, $this->mode->asked, 'the mode is asked before the session closes');
    }

    /**
     * Held up to its last word, an event would reach the page with the next one only.
     */
    public function testAnEventIsSentAtOnce(): void
    {
        $response = new StreamedResponse(static function (): void {
            foreach (['un', 'deux'] as $event) {
                echo 'data: ', $event, "\n\n";
                ob_flush();
            }
        }, headers: ['Content-Type' => 'text/event-stream']);
        $this->respond($response);

        $pieces = [];
        ob_start(static function (string $piece) use (&$pieces): string {
            $pieces[] = $piece;

            return '';
        });
        ($response->getCallback() ?? self::fail('No writer.'))();
        ob_end_clean();

        self::assertSame(["data: un\n\n", "data: deux\n\n"], \array_slice($pieces, 0, 2));
    }

    public function testAnAnswerWithoutWriterIsLeftAlone(): void
    {
        $response = new StreamedResponse(headers: ['Content-Type' => 'text/csv']);
        $this->respond($response);

        self::assertNull($response->getCallback());
    }

    public function testAnAnswerThatFailsGivesTheBufferBack(): void
    {
        $level = ob_get_level();
        $response = new StreamedResponse(static function (): never {
            throw new RuntimeException('The database is gone.');
        }, headers: ['Content-Type' => 'text/csv']);
        $this->respond($response);

        try {
            ($response->getCallback() ?? self::fail('No writer.'))();
        } catch (RuntimeException) {
        }

        self::assertSame($level, ob_get_level());
    }

    private function translator(SymfonyTranslator|DataCollectorTranslator|null $inner = null, ?Policy $policy = null, ?Closure $late = null): MarkingTranslator
    {
        $inner ??= Translator::of();
        $policy ??= new Policy();

        return new MarkingTranslator($inner, $this->mode, $this->marks, new MessageDocuments($inner, new World()->segmenter, 'en', ['messages']), new SiteLanguages(['fr', 'fr-CA', 'en']), $late ?? static fn (): TranslationPolicy => $policy);
    }

    private function respond(Response $response, ?Request $request = null, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $listener = new MarkedPageListener($this->mode, $this->marks, Router::urls(), Translator::of());
        $listener->onResponse(new ResponseEvent(self::createStub(HttpKernelInterface::class), $request ?? Request::create('/'), $type, $response));
    }

    private function sent(StreamedResponse $response): string
    {
        ob_start();
        ($response->getCallback() ?? self::fail('No writer.'))();

        return (string) ob_get_clean();
    }

    private function request(): Request
    {
        $request = Request::create('/', server: ['HTTP_ACCEPT' => 'text/html,*/*;q=0.8']);
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $request->cookies->set($session->getName(), 'a');

        return $request;
    }

    private function plainSpaces(string $text): string
    {
        return strtr($text, ["\u{A0}" => ' ', "\u{202F}" => ' ']);
    }

    /**
     * Another translator of the application may have none of what those of Symfony have.
     */
    public function testAnotherTranslatorIsDecoratedToo(): void
    {
        $inner = new OtherTranslator();
        $translator = new MarkingTranslator($inner, $this->mode, $this->marks, new MessageDocuments($inner, new World()->segmenter, 'en', []), new SiteLanguages(['fr']), static fn (): TranslationPolicy => new Policy());

        self::assertSame([], $translator->getGlobalParameters());
        self::assertSame([], $translator->warmUp('/tmp'));
    }
}
