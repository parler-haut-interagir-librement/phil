<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Tests\Unit\Infrastructure;

use Phil\TranslationBundle\Application\Exception\SegmentChanged;
use Phil\TranslationBundle\Application\ShownSegment;
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationBundle\Infrastructure\Http\Routes;
use Phil\TranslationBundle\Infrastructure\Http\SameOriginGuard;
use Phil\TranslationBundle\Infrastructure\Http\TranslationController;
use Phil\TranslationBundle\PhilTranslationBundle;
use Phil\TranslationBundle\Tests\Unit\Fixture\Policy;
use Phil\TranslationBundle\Tests\Unit\Fixture\Router;
use Phil\TranslationBundle\Tests\Unit\Fixture\Sources;
use Phil\TranslationBundle\Tests\Unit\Fixture\Stores;
use Phil\TranslationMemory\Check\Flags;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\Glossary\Term;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Memory\MemoryUnit;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Xliff\XliffFile;
use Phil\TranslationMemory\Xliff\XliffReader;
use Phil\TranslationMemory\Xliff\XliffUnit;
use Phil\TranslationMemory\Xliff\XliffWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Csrf\SameOriginCsrfTokenManager;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[CoversClass(TranslationController::class)]
#[CoversClass(ShownSegment::class)]
#[CoversClass(SegmentChanged::class)]
#[CoversClass(SameOriginGuard::class)]
#[CoversClass(Routes::class)]
final class HttpTest extends TestCase
{
    private Stores $stores;

    private Policy $policy;

    private const string TOKEN = 'a-token-of-24-characters';

    private string $upload = '';

    private RequestStack $requests;

    private SameOriginGuard $guard;

    protected function setUp(): void
    {
        $this->stores = new Stores();
        $this->policy = new Policy();
        $this->requests = new RequestStack();
        $this->guard = new SameOriginGuard(new SameOriginCsrfTokenManager($this->requests, null, null, [SameOriginGuard::TOKEN_ID]));
    }

    protected function tearDown(): void
    {
        if ('' !== $this->upload && is_file($this->upload)) {
            unlink($this->upload);
        }
    }

    public function testThePageShowsTheSegmentsOfTheDocument(): void
    {
        $this->stores->memory->add(new MemoryUnit(LanguageTag::of('en'), LanguageTag::of('fr'), 'The <b>red</b> doors.', 'Les portes <b>rouges</b>.'));
        $this->stores->glossaries->put(LanguageTag::of('en'), LanguageTag::of('fr'), new Term('door', ['porte'], ['huis'], note: 'Never “huis”.'));
        $this->stores->glossaries->put(LanguageTag::of('en'), LanguageTag::of('fr'), new Term('world'));

        $response = $this->controller()->page(new Request(), 'page:1', 'fr');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<title>Translate Welcome into fr</title>', $html);
        self::assertStringContainsString('<small>en → fr</small>', $html);
        self::assertStringContainsString('0 % usable — 0 of 2 segments:', $html);
        self::assertStringContainsString('untranslated 2, suggested 0, translated 0, reviewed 0, stale 0', $html);
        self::assertStringContainsString('<code>The &lt;b&gt;red&lt;/b&gt; door.</code>', $html);
        self::assertStringContainsString('<tr id="segment-'.hash('xxh3', 'p2/text').'">', $html);
        self::assertStringContainsString('action="/_t/phil_translation_save?document=page%3A1&amp;language=fr"', $html);
        self::assertStringContainsString('href="/_t/phil_translation_export?document=page%3A1&amp;language=fr"', $html);
        self::assertStringContainsString('action="/_t/phil_translation_import?document=page%3A1&amp;language=fr"', $html);
        self::assertStringContainsString('<input type="hidden" name="target" value="Les portes &lt;b&gt;rouges&lt;/b&gt;.">', $html);
        self::assertStringContainsString('92 % <code>Les portes &lt;b&gt;rouges&lt;/b&gt;.</code>', $html);
        self::assertStringContainsString('<li><b>door</b>: porte; not huis — Never “huis”.</li>', $html);
        self::assertStringContainsString('<li><b>world</b>: world (kept)</li>', $html);
        self::assertStringNotContainsString('value="review"', $html);
        self::assertStringNotContainsString('role="status"', $html);
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testThePageAndTheExportStoreNothing(): void
    {
        self::assertSame(200, $this->controller()->page(new Request(), 'page:1', 'fr')->getStatusCode());
        self::assertSame(200, $this->controller()->export('page:1', 'fr')->getStatusCode());
        self::assertSame([], $this->stores->translations->segments('page:1', LanguageTag::of('fr')));
    }

    public function testThePageShowsTargetsIssuesAndChanges(): void
    {
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr'));
        $this->stores->glossaries->put(LanguageTag::of('en'), LanguageTag::of('fr'), new Term('door', ['porte'], ['huis']));
        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Bonjour le monde.');
        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p2/text', 'Le huis <b>rouge</b>.');

        $sources = new Sources(['page:1' => new SourceDocument(Sources::page('Hello world.', 'The <b>blue</b> door.'), LanguageTag::of('en'))]);
        $html = (string) $this->controller($sources)->page(new Request(['done' => 'saved']), 'page:1', 'fr')->getContent();

        self::assertStringContainsString('<title>Translate page:1 into fr</title>', $html);
        self::assertStringContainsString('50 % usable — 1 of 2 segments:', $html);
        self::assertStringContainsString('<p class="done" role="status">Segment saved.</p>', $html);
        self::assertStringContainsString('Source changed: The <del>red</del><ins>blue</ins> door.', $html);
        self::assertStringContainsString('lang="fr">Le huis &lt;b&gt;rouge&lt;/b&gt;.</textarea>', $html);
        self::assertStringContainsString('“door”: porte expected 1 time, found 0', $html);
        self::assertStringContainsString('“huis” is not a translation of “door”', $html);
        self::assertStringContainsString('value="review"', $html);
        self::assertStringContainsString('value="confirm"', $html);
        self::assertSame(1, substr_count($html, 'value="review"'));
        self::assertSame(2, substr_count($html, 'value="clear"'));
        self::assertSame(1, substr_count($html, 'class="suggestions"'));
        self::assertStringContainsString('71 % <code>Le huis &lt;b&gt;rouge&lt;/b&gt;.</code>', $html);
    }

    public function testThePageIgnoresAnOutcomeItDoesNotKnow(): void
    {
        self::assertStringNotContainsString('role="status"', (string) $this->controller()->page(new Request(['done' => '<script>']), 'page:1', 'fr')->getContent());
    }

    public function testThePageOfADocumentWithoutTextSaysSo(): void
    {
        $sources = new Sources(['empty' => new SourceDocument(Sources::page(), LanguageTag::of('en'))]);

        self::assertStringContainsString('This document has nothing to translate.', (string) $this->controller($sources)->page(new Request(), 'empty', 'fr')->getContent());
    }

    public function testTheScreenNeedsItsDocumentsAndItsPolicy(): void
    {
        foreach ([[null, $this->policy, 'page:1'], [new Sources(), null, 'page:1'], [new Sources(), $this->policy, 'page:9']] as [$sources, $policy, $document]) {
            try {
                new TranslationController($this->stores->translations, $this->stores->comments, $this->twig(), new Router(), $this->guard, PhilTranslationBundle::DEFAULT_LAYOUT, $sources, $policy)->page(new Request(), $document, 'fr');
                self::fail('The page was shown.');
            } catch (NotFoundHttpException $notFoundHttpException) {
                self::assertSame(\sprintf('There is no document "%s" to translate.', $document), $notFoundHttpException->getMessage());
            }
        }
    }

    public function testRefusesALanguageThatIsNotOne(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('"f_r" is not a language tag');

        $this->controller()->page(new Request(), 'page:1', 'f_r');
    }

    public function testRefusesTheLanguageOfTheSourceAndAUserWhoMayNotTranslate(): void
    {
        try {
            $this->controller()->page(new Request(), 'page:1', 'EN');
            self::fail('The source language was accepted.');
        } catch (AccessDeniedHttpException $accessDeniedHttpException) {
            self::assertSame('Translating "page:1" into "en" is not allowed here.', $accessDeniedHttpException->getMessage());
        }

        $this->policy->translate = false;
        $this->expectException(AccessDeniedHttpException::class);

        $this->controller()->page(new Request(), 'page:1', 'fr');
    }

    public function testSavesEachActionAndGoesBackToTheSegment(): void
    {
        $this->controller()->page(new Request(), 'page:1', 'fr');
        $anchor = '#segment-'.hash('xxh3', 'p1/text');

        foreach ([['save', 'Bonjour.', 'translated', 'saved'], ['review', 'Bonjour.', 'reviewed', 'reviewed'], ['suggest', 'Salut.', 'suggested', 'suggested'], ['clear', '', 'untranslated', 'cleared']] as [$action, $target, $state, $done]) {
            $response = $this->controller()->save($this->post([...$this->shown('Hello world.', 'Bonjour.'), 'key' => 'p1/text', 'action' => $action, 'target' => $target]), 'page:1', 'fr');

            self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
            self::assertSame('/_t/phil_translation_page?document=page%3A1&language=fr&done='.$done.$anchor, $response->headers->get('Location'));
            self::assertSame($state, $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->state->value);
        }

        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Bonjour.');
        $this->controller(new Sources(['page:1' => new SourceDocument(Sources::page('Hello world!'), LanguageTag::of('en'))]))->save($this->post([...$this->shown('Hello world!', 'Bonjour.'), 'key' => 'p1/text', 'action' => 'confirm', 'target' => 'Bonjour.']), 'page:1', 'fr');
        self::assertSame(SegmentState::Translated, $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->state);
        self::assertSame('Hello world!', $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->translatedSource);
    }

    public function testRefusesAnActionItDoesNotKnow(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessageIsOrContains('"publish" is not an action of the translation screen.');

        $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'publish']), 'page:1', 'fr');
    }

    public function testRefusesAReviewToWhoMayNotReview(): void
    {
        $this->policy->review = false;
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr'));
        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p1/text', 'Bonjour.');

        try {
            $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'review']), 'page:1', 'fr');
            self::fail('The review was accepted.');
        } catch (AccessDeniedHttpException $accessDeniedHttpException) {
            self::assertSame('Reviewing is not allowed here.', $accessDeniedHttpException->getMessage());
        }

        self::assertSame(Response::HTTP_SEE_OTHER, $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'save', 'target' => 'Salut.']), 'page:1', 'fr')->getStatusCode());
    }

    public function testShowsWhyASegmentCannotTakeTheChange(): void
    {
        $response = $this->controller()->save($this->post([...$this->shown('Hello world.', ''), 'key' => 'p1/text', 'action' => 'review', 'target' => '']), 'page:1', 'fr');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('<p class="error" role="alert">Segment &quot;p1/text&quot; is untranslated: only a target written for its source can be reviewed.</p>', (string) $response->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function approvals(): iterable
    {
        yield 'Review' => ['review'];
        yield 'Still right' => ['confirm'];
    }

    #[DataProvider('approvals')]
    public function testATextTypedAndNotSavedIsNotApprovedNorLost(string $action): void
    {
        [$sources, $source] = $this->waiting($action);
        $response = $this->controller($sources)->save($this->post([...$this->shown($source, 'Bonjour.'), 'key' => 'p1/text', 'action' => $action, 'target' => 'Salut <b>toi</b></textarea>.']), 'page:1', 'fr');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('<p class="error" role="alert">The text typed for segment &quot;p1/text&quot; is not saved: nothing was approved. Save it first. <a href="#segment-'.hash('xxh3', 'p1/text').'">Go to the segment</a></p>', $html);
        self::assertStringContainsString('<textarea name="target" lang="fr">Salut &lt;b&gt;toi&lt;/b&gt;&lt;/textarea&gt;.</textarea>', $html);
        self::assertStringContainsString('<p class="kept">The field holds the text you typed. Saved: <code lang="fr">Bonjour.</code></p>', $html);
        self::assertStringContainsString('<textarea name="target" lang="fr">La porte.</textarea>', $html, 'the other rows are as they were');
        self::assertSame(1, substr_count($html, 'class="kept"'));
        $this->assertNotApproved($action, 'Bonjour.');
    }

    #[DataProvider('approvals')]
    public function testATargetSomeoneElseChangedIsNotApprovedUnread(string $action): void
    {
        [$sources, $source] = $this->waiting($action, 'Coucou.');
        $fields = [...$this->shown($source, 'Bonjour.'), 'key' => 'p1/text', 'action' => $action];
        $response = $this->controller($sources)->save($this->post([...$fields, 'target' => 'Bonjour.']), 'page:1', 'fr');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('The target of segment &quot;p1/text&quot; changed since this page was shown', $html);
        self::assertStringContainsString('<textarea name="target" lang="fr">Coucou.</textarea>', $html);
        self::assertStringContainsString('<p class="kept">The field holds the text now saved. You had read: <code lang="fr">Bonjour.</code></p>', $html);
        self::assertStringContainsString('name="shown_target" value="'.hash('sha256', 'Coucou.').'"', $html);
        $this->assertNotApproved($action, 'Coucou.');

        $html = (string) $this->controller($sources)->save($this->post([...$fields, 'target' => 'Salut.']), 'page:1', 'fr')->getContent();
        self::assertStringContainsString('The text typed for segment', $html);
        self::assertStringContainsString('Salut.</textarea>', $html);
        self::assertStringContainsString('Saved: <code lang="fr">Coucou.</code>', $html);

        self::assertSame(Response::HTTP_SEE_OTHER, $this->controller($sources)->save($this->post([...$fields, ...$this->shown($source, 'Coucou.'), 'target' => 'Coucou.']), 'page:1', 'fr')->getStatusCode(), 'read again, it is approved');
    }

    #[DataProvider('approvals')]
    public function testASourceThatChangedAgainIsNotApprovedUnread(string $action): void
    {
        [$sources] = $this->waiting($action);
        $response = $this->controller($sources)->save($this->post([...$this->shown('Hello, you.', 'Bonjour.'), 'key' => 'p1/text', 'action' => $action, 'target' => 'Bonjour.']), 'page:1', 'fr');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('The source of segment &quot;p1/text&quot; changed since this page was shown', $html);
        self::assertStringNotContainsString('class="kept"', $html, 'the target is the one read');
        $this->assertNotApproved($action, 'Bonjour.');
    }

    #[DataProvider('approvals')]
    public function testATargetClearedMeanwhileIsNotApproved(string $action): void
    {
        // Without the memory, which would propose the same target again.
        $this->stores = new Stores(prefill: false);
        [$sources, $source] = $this->waiting($action);
        $this->stores->translations->clear('page:1', LanguageTag::of('fr'), 'p1/text');
        $fields = [...$this->shown($source, 'Bonjour.'), 'key' => 'p1/text', 'action' => $action];

        self::assertSame(Response::HTTP_CONFLICT, $this->controller($sources)->save($this->post([...$fields, 'target' => 'Bonjour.']), 'page:1', 'fr')->getStatusCode());
        self::assertStringContainsString('you typed. Saved: <em>no target</em></p>', (string) $this->controller($sources)->save($this->post([...$fields, 'target' => 'Salut.']), 'page:1', 'fr')->getContent());
    }

    public function testAnApprovalSaysWhatItsFormShowed(): void
    {
        $this->waiting('review');
        $shown = $this->shown('Hello world.', 'Bonjour.');

        foreach ([[], ['shown_source' => $shown['shown_source']], ['shown_target' => $shown['shown_target']]] as $fields) {
            $response = $this->controller()->save($this->post([...$fields, 'key' => 'p1/text', 'action' => 'review', 'target' => 'Bonjour.']), 'page:1', 'fr');

            self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
            self::assertStringContainsString('The form does not say which texts of segment &quot;p1/text&quot; were shown', (string) $response->getContent());
        }

        $this->assertNotApproved('review', 'Bonjour.');

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->save($this->post(['key' => 'p9/text', 'action' => 'review']), 'page:1', 'fr');
    }

    public function testTheLineBreaksAFormChangesAreNoChange(): void
    {
        $this->waiting('review', "\n\nBonjour,\nmonde.");
        $html = (string) $this->controller()->page(new Request(), 'page:1', 'fr')->getContent();
        self::assertSame(1, preg_match('/name="shown_source" value="([0-9a-f]{64})">\s+<input type="hidden" name="shown_target" value="([0-9a-f]{64})"/', $html, $shown));

        $response = $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'review', 'shown_source' => $shown[1], 'shown_target' => $shown[2], 'target' => "\r\nBonjour,\r\nmonde."]), 'page:1', 'fr');
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
    }

    public function testShowsWhyTheFlagsOfASegmentCannotBeKept(): void
    {
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr'));
        $this->stores->translations->flag('page:1', LanguageTag::of('fr'), 'p1/text', new Flags([...array_map(static fn (int $index): string => 'f'.$index.str_repeat('x', 28).':'.str_repeat('1', 32), range(10, 24)), 'g'.str_repeat('x', 20).':'.str_repeat('1', 8)]));

        $response = $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'dismiss', 'check' => 'tags']), 'page:1', 'fr');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringContainsString('The flags of a segment are at most 1024 bytes.', (string) $response->getContent());
    }

    public function testRefusesASegmentTheDocumentDoesNotHave(): void
    {
        $this->controller()->page(new Request(), 'page:1', 'fr');

        $this->expectException(NotFoundHttpException::class);
        $this->expectExceptionMessageIsOrContains('Document "page:1" has no segment "p9/text" in "fr".');

        $this->controller()->save($this->post(['key' => 'p9/text', 'action' => 'clear']), 'page:1', 'fr');
    }

    public function testRefusesAFormFromAnotherSite(): void
    {
        foreach ([['Sec-Fetch-Site' => 'cross-site'], ['Origin' => 'https://evil.example'], []] as $headers) {
            try {
                $this->controller()->save($this->post(['key' => 'p1/text', 'action' => 'clear'], $headers), 'page:1', 'fr');
                self::fail('The form was accepted: '.json_encode($headers));
            } catch (AccessDeniedHttpException $accessDeniedHttpException) {
                self::assertSame('The form was not posted from this site.', $accessDeniedHttpException->getMessage());
            }
        }

        $this->guard->assert($this->post([], ['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'https://evil.example']));
        $this->guard->assert($this->post([], ['Origin' => 'http://localhost']));
        $this->guard->assert($this->post([SameOriginGuard::FIELD => 'csrf-token'], ['Sec-Fetch-Site' => 'same-origin'], cookies: []));
        self::assertSame(['phil_translation', '_csrf_token', 'csrf-token'], [SameOriginGuard::TOKEN_ID, SameOriginGuard::FIELD, $this->guard->cookieName()]);

        foreach ([
            'another site of the same domain' => $this->post([], ['Sec-Fetch-Site' => 'same-site', 'Origin' => 'http://localhost']),
            'no token' => $this->post([SameOriginGuard::FIELD => ''], ['Sec-Fetch-Site' => 'same-origin']),
            'a token that is none' => $this->post([SameOriginGuard::FIELD => 'forged'], ['Sec-Fetch-Site' => 'same-origin']),
            'a token without its cookie nor the origin' => $this->post([], [], cookies: []),
        ] as $case => $request) {
            $this->requests->push($request);

            try {
                $this->guard->assert($request);
                self::fail($case);
            } catch (AccessDeniedHttpException $accessDeniedHttpException) {
                self::assertSame('The form was not posted from this site.', $accessDeniedHttpException->getMessage());
            }
        }
    }

    public function testTheFormsCarryTheFieldOfTheToken(): void
    {
        $this->stores->memory->add(new MemoryUnit(LanguageTag::of('en'), LanguageTag::of('fr'), 'The <b>red</b> doors.', 'Les portes <b>rouges</b>.'));
        $html = (string) $this->controller()->page(new Request(), 'page:1', 'fr')->getContent();

        self::assertSame(6, substr_count($html, '<input type="hidden" name="_csrf_token" value="csrf-token">'), 'the import, two segments, a suggestion and two comment forms');
        self::assertStringContainsString('<main class="phil-translation" data-controller="phil--translation-bundle--csrf" data-action="submit->phil--translation-bundle--csrf#fill">', $html);
    }

    public function testRefusesAnImportFromAnotherSite(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->controller()->import($this->post([], ['Sec-Fetch-Site' => 'cross-site']), 'page:1', 'fr');
    }

    public function testExportsTheSegmentsAsAnXliffFile(): void
    {
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr-CA'));
        $this->stores->translations->translate('page:1', LanguageTag::of('fr-CA'), 'p1/text', 'Bonjour le monde.');

        $response = $this->controller()->export('page:1', 'fr-ca');

        self::assertSame('application/xliff+xml; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('attachment; filename=page-1.fr-CA.xlf', $response->headers->get('Content-Disposition'));
        $file = new XliffReader()->read((string) $response->getContent());
        self::assertSame(['p1/text', 'p2/text'], array_map(static fn (XliffUnit $unit): string => $unit->key, $file->units));
        self::assertSame(['Bonjour le monde.', null], array_map(static fn (XliffUnit $unit): ?string => $unit->target, $file->units));
        self::assertSame(['en', 'fr-CA', 'page:1'], [$file->sourceLanguage->value, $file->targetLanguage?->value, $file->original]);
    }

    public function testImportsAnXliffFileAndReportsWhatItDid(): void
    {
        $xml = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'page:1', [
            new XliffUnit('p1/text', 'Hello world.', 'Bonjour le monde.', SegmentState::Translated),
            new XliffUnit('p9/text', 'Gone.', 'Parti.', SegmentState::Translated),
            new XliffUnit('p8/text', 'Gone too.', 'Parti aussi.', SegmentState::Translated),
        ]));
        $response = $this->controller()->import($this->upload($xml), 'page:1', 'fr');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('1 segment updated, 2 units skipped.', $html);
        self::assertStringContainsString('<li><code>p9/text</code>: unknown-key</li>', $html);
        self::assertSame('Bonjour le monde.', $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->target);

        $single = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'page:1', [new XliffUnit('p2/text', 'The <b>red</b> door.', 'La porte.', SegmentState::Translated)]));
        self::assertStringContainsString('1 segment updated, 0 units skipped.', (string) $this->controller()->import($this->upload($single), 'page:1', 'fr')->getContent());

        $none = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'page:1', [new XliffUnit('p2/text', 'The <b>red</b> door.', 'La porte.', SegmentState::Translated), new XliffUnit('p1/text', 'Other.', 'Autre.', SegmentState::Translated)]));
        $html = (string) $this->controller()->import($this->upload($none), 'page:1', 'fr')->getContent();
        self::assertStringContainsString('0 segments updated, 2 units skipped.', $html);
    }

    public function testAnImportOverACorrectionShowsBothTextsAndAppliesTheChoice(): void
    {
        [$xml, $french] = [$this->corrected(), LanguageTag::of('fr')];
        $html = (string) $this->controller()->import($this->upload($xml), 'page:1', 'fr')->getContent();

        self::assertStringContainsString('0 segments updated, 0 units skipped.', $html);
        self::assertStringContainsString('2 segments changed on this site since the export: the site’s version was kept.', $html);
        self::assertStringContainsString('<form method="post" action="/_t/phil_translation_resolve?document=page%3A1&amp;language=fr" enctype="multipart/form-data">', $html);
        self::assertStringContainsString('<p>Source: <code lang="en">The &lt;b&gt;red&lt;/b&gt; door.</code></p>', $html);
        self::assertMatchesRegularExpression('~name="choice\[0\]" value="site" required> Keep the site’s version \(reviewed\)</label>\s+<code lang="fr">Bonjour le monde\.</code>~', $html);
        self::assertMatchesRegularExpression('~name="choice\[0\]" value="file" required> Take the file’s version \(translated\)</label>\s+<code lang="fr">Bonjour\.</code>~', $html);
        self::assertMatchesRegularExpression('~name="choice\[1\]" value="site" required> Keep the site’s version \(untranslated\)</label>\s+<em>no target</em>~', $html);
        self::assertStringNotContainsString(' checked', $html, 'the choice is the person’s');
        self::assertSame(['Bonjour le monde.', null], $this->targets());

        $pending = $this->pending($html);
        $html = (string) $this->controller()->resolve($this->choose($pending, ['1' => 'file', '7' => 'file', '0' => 'both']), 'page:1', 'fr')->getContent();
        self::assertStringContainsString('1 segment updated, 0 units skipped.', $html);
        self::assertStringContainsString('1 segment changed on this site since the export', $html, 'no choice is no answer');
        self::assertSame(['Bonjour le monde.', 'La <b>porte</b>.'], $this->targets());

        $html = (string) $this->controller()->resolve($this->choose($this->pending($html), ['0' => 'site']), 'page:1', 'fr')->getContent();
        self::assertStringContainsString('0 segments updated, 0 units skipped.', $html);
        self::assertStringNotContainsString('class="conflicts"', $html);
        self::assertSame(SegmentState::Reviewed, $this->stores->translations->segment('page:1', $french, 'p1/text')->state);

        $this->controller()->resolve($this->choose($pending, ['0' => 'file']), 'page:1', 'fr');
        self::assertSame(['Bonjour.', 'La <b>porte</b>.'], $this->targets());
    }

    public function testAChoiceIsMadeWithTheRightsOfWhoMakesIt(): void
    {
        $this->corrected();
        $french = LanguageTag::of('fr');
        $pending = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), $french, 'page:1', [new XliffUnit('p1/text', 'Hello world.', 'Salut.', SegmentState::Reviewed, targetFingerprint: Fingerprint::exact('Bonjour le monde.'))]));

        $this->policy->review = false;
        $this->controller()->resolve($this->choose($pending, ['0' => 'file']), 'page:1', 'fr');
        self::assertSame(SegmentState::Translated, $this->stores->translations->segment('page:1', $french, 'p1/text')->state);

        $this->stores->translations->translate('page:1', $french, 'p1/text', 'Bonjour le monde.');
        $this->policy->review = true;
        $this->controller()->resolve($this->choose($pending, ['0' => 'file']), 'page:1', 'fr');
        self::assertSame(SegmentState::Reviewed, $this->stores->translations->segment('page:1', $french, 'p1/text')->state);
    }

    public function testAChoicePreparesTheDocumentFirst(): void
    {
        $pending = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'page:1', [new XliffUnit('p1/text', 'Hello world.', 'Salut.', SegmentState::Translated)]));

        self::assertStringContainsString('1 segment updated', (string) $this->controller()->resolve($this->choose($pending, ['0' => 'file']), 'page:1', 'fr')->getContent());
    }

    public function testRefusesConflictsItCannotRead(): void
    {
        $other = new XliffWriter()->write(new XliffFile(LanguageTag::of('de'), LanguageTag::of('fr'), 'page:1'));

        foreach ([
            'it is not well-formed XML.' => str_repeat(' ', TranslationController::MAX_UPLOAD),
            'The conflicts of an import are at most 10 MiB: import a smaller file.' => str_repeat(' ', TranslationController::MAX_UPLOAD + 1),
            'a document type declaration is not allowed.' => '<!DOCTYPE x><x/>',
            'The source language is &quot;en&quot;, but &quot;de&quot; was given.' => $other,
        ] as $message => $pending) {
            $response = $this->controller()->resolve($this->choose($pending, []), 'page:1', 'fr');

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
            self::assertStringContainsString($message, (string) $response->getContent());
        }
    }

    public function testRefusesAChoiceFromAnotherSiteOrWithoutTheRightToTranslate(): void
    {
        try {
            $this->controller()->resolve($this->post([], ['Sec-Fetch-Site' => 'cross-site']), 'page:1', 'fr');
            self::fail('The form was accepted.');
        } catch (AccessDeniedHttpException $accessDeniedHttpException) {
            self::assertSame('The form was not posted from this site.', $accessDeniedHttpException->getMessage());
        }

        $this->policy->translate = false;
        $this->expectException(AccessDeniedHttpException::class);
        $this->controller()->resolve($this->choose('', []), 'page:1', 'fr');
    }

    public function testAnImportMarksReviewedOnlyForAReviewer(): void
    {
        $xml = new XliffWriter()->write(new XliffFile(LanguageTag::of('en'), LanguageTag::of('fr'), 'page:1', [
            new XliffUnit('p1/text', 'Hello world.', 'Bonjour le monde.', SegmentState::Reviewed),
        ]));

        $this->policy->review = false;
        $this->controller()->import($this->upload($xml), 'page:1', 'fr');
        self::assertSame(SegmentState::Translated, $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->state);

        $this->policy->review = true;
        $this->controller()->import($this->upload($xml), 'page:1', 'fr');
        self::assertSame(SegmentState::Reviewed, $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text')->state);
    }

    public function testRefusesAnXliffFileOfTooManyNodes(): void
    {
        $file = static fn (int $elements): string => '<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="fr"><file>'.str_repeat('<a/>', $elements).'</file></xliff>';

        // The root, its four attributes and the file are six nodes.
        self::assertSame(200, $this->controller()->import($this->upload($file(999_994)), 'page:1', 'fr')->getStatusCode());

        $response = $this->controller()->import($this->upload($file(999_995)), 'page:1', 'fr');
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('a file holds at most 1000000 XML nodes.', (string) $response->getContent());
    }

    public function testRefusesAnImportWithoutAnUsableFile(): void
    {
        $missing = $this->controller()->import($this->post([]), 'page:1', 'fr');
        $failed = $this->controller()->import($this->post([], files: ['xliff' => new UploadedFile(__FILE__, 'a.xlf', null, \UPLOAD_ERR_PARTIAL, true)]), 'page:1', 'fr');

        foreach ([$missing, $failed] as $response) {
            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
            self::assertStringContainsString('Choose an XLIFF file of at most 10 MiB.', (string) $response->getContent());
        }

        $this->upload = (string) tempnam(sys_get_temp_dir(), 'xlf');
        file_put_contents($this->upload, str_repeat(' ', TranslationController::MAX_UPLOAD));
        self::assertStringContainsString('it is not well-formed XML.', (string) $this->controller()->import($this->post([], files: ['xliff' => new UploadedFile($this->upload, 'a.xlf', null, null, true)]), 'page:1', 'fr')->getContent());
        file_put_contents($this->upload, ' ', \FILE_APPEND);
        self::assertStringContainsString('Choose an XLIFF file', (string) $this->controller()->import($this->post([], files: ['xliff' => new UploadedFile($this->upload, 'a.xlf', null, null, true)]), 'page:1', 'fr')->getContent());
    }

    public function testShowsWhyAFileCannotBeImported(): void
    {
        $other = new XliffWriter()->write(new XliffFile(LanguageTag::of('de'), LanguageTag::of('fr'), 'page:1'));

        foreach (['<!DOCTYPE x><x/>' => 'a document type declaration is not allowed.', $other => 'The source language is &quot;en&quot;, but &quot;de&quot; was given.'] as $xml => $message) {
            $response = $this->controller()->import($this->upload($xml), 'page:1', 'fr');

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
            self::assertStringContainsString($message, (string) $response->getContent());
        }
    }

    /**
     * The fields of a form that showed these texts.
     *
     * @return array{shown_source: string, shown_target: string}
     */
    private function shown(string $source, string $target): array
    {
        $shown = ShownSegment::of(new Segment('k', $source)->translate($target));

        return ['shown_source' => $shown->source, 'shown_target' => $shown->target];
    }

    /**
     * The first segment translated, stale when it waits for a confirmation, and the source the page then shows.
     *
     * @return array{Sources, string}
     */
    private function waiting(string $action, string $target = 'Bonjour.'): array
    {
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), LanguageTag::of('fr'));
        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p2/text', 'La porte.');
        $this->stores->translations->translate('page:1', LanguageTag::of('fr'), 'p1/text', $target);

        $source = 'confirm' === $action ? 'Hello world!' : 'Hello world.';

        return [new Sources(['page:1' => new SourceDocument(Sources::page($source, 'The <b>red</b> door.'), LanguageTag::of('en'))]), $source];
    }

    private function assertNotApproved(string $action, string $target): void
    {
        $segment = $this->stores->translations->segment('page:1', LanguageTag::of('fr'), 'p1/text');

        self::assertSame(['confirm' === $action ? SegmentState::Stale : SegmentState::Translated, $target], [$segment->state, $segment->target]);
    }

    /**
     * The export of a document whose two targets changed since: one corrected and reviewed, one cleared.
     */
    private function corrected(): string
    {
        $this->stores = new Stores(prefill: false);
        $french = LanguageTag::of('fr');
        $this->stores->translations->prepare('page:1', new Sources()->documents['page:1']->content, LanguageTag::of('en'), $french);
        $this->stores->translations->translate('page:1', $french, 'p1/text', 'Bonjour.');
        $this->stores->translations->translate('page:1', $french, 'p2/text', 'La <b>porte</b>.');

        $xml = (string) $this->controller()->export('page:1', 'fr')->getContent();
        $this->stores->translations->translate('page:1', $french, 'p1/text', 'Bonjour le monde.');
        $this->stores->translations->review('page:1', $french, 'p1/text');
        $this->stores->translations->clear('page:1', $french, 'p2/text');

        return $xml;
    }

    /**
     * @return list<?string>
     */
    private function targets(): array
    {
        return array_map(static fn (Segment $segment): ?string => $segment->target, $this->stores->translations->segments('page:1', LanguageTag::of('fr')));
    }

    private function pending(string $html): string
    {
        self::assertSame(1, preg_match('/name="pending" value="([^"]+)"/', $html, $match));

        return html_entity_decode($match[1], \ENT_QUOTES | \ENT_HTML5);
    }

    /**
     * @param array<int|string, string> $choices
     */
    private function choose(string $pending, array $choices): Request
    {
        return $this->post(['pending' => $pending, 'choice' => $choices]);
    }

    private function controller(?Sources $sources = null): TranslationController
    {
        return new TranslationController($this->stores->translations, $this->stores->comments, $this->twig(), new Router(), $this->guard, PhilTranslationBundle::DEFAULT_LAYOUT, $sources ?? new Sources(), $this->policy);
    }

    private function twig(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PhilTranslation');

        return new Environment($loader, ['strict_variables' => true]);
    }

    /**
     * @param array<string, string|array<int|string, string>> $fields
     * @param array<string, string>                           $headers
     * @param array<string, UploadedFile>                     $files
     * @param array<string, string>                           $cookies
     */
    private function post(array $fields, array $headers = ['Sec-Fetch-Site' => 'same-origin'], array $files = [], array $cookies = ['csrf-token_'.self::TOKEN => 'csrf-token']): Request
    {
        $request = Request::create('http://localhost/_t/x', 'POST', [SameOriginGuard::FIELD => self::TOKEN, ...$fields], $cookies, $files);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        $this->requests->push($request);

        return $request;
    }

    private function upload(string $xml): Request
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlf');
        file_put_contents($path, $xml);
        $this->upload = $path;

        return $this->post([], files: ['xliff' => new UploadedFile($path, 'page.xlf', 'application/xliff+xml', null, true)]);
    }
}
