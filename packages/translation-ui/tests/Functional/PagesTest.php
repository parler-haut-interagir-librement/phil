<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\SegmentState;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

#[CoversNamespace('Phil\TranslationUi')]
final class PagesTest extends ApplicationTestCase
{
    #[DataProvider('pages')]
    public function testEachPageIsDrawn(string $path, string $title, string $language = 'en'): void
    {
        $this->translate('fr', 'p1/text', 'La salle ouvre <b>lundi</b>.');
        $page = $this->get(self::ADMIN.$path, language: $language);

        self::assertSame(200, $this->answer()->getStatusCode(), substr((string) $this->answer()->getContent(), 0, 2000));
        self::assertSame($title, $page->filter('h1')->text());
        self::assertSame($title, $page->filter('title')->text());
        self::assertSame($language, $page->filter('html')->attr('lang'));
        self::assertStringNotContainsString('phil_translation_ui.', $page->html());
        self::assertDoesNotMatchRegularExpression('/>\s*[a-z_]+\.[a-z_-]+\s*</', $page->html(), 'a text is missing');
        $ids = $page->filter('[id]')->each(static fn (Crawler $element): string => (string) $element->attr('id'));
        self::assertSame(array_unique($ids), $ids);

        $named = [...$page->filter('[aria-labelledby]')->each(static fn (Crawler $element): string => (string) $element->attr('aria-labelledby')), ...$page->filter('[aria-describedby]')->each(static fn (Crawler $element): string => (string) $element->attr('aria-describedby'))];

        foreach ($named as $names) {
            self::assertSame([], array_diff(explode(' ', $names), $ids));
        }

        self::assertCount(0, $page->filter('table:not(:has(> caption)):not([aria-labelledby]), th:not([scope])'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function pages(): iterable
    {
        yield 'the contents' => ['/', 'Translations'];
        yield 'a content' => ['/documents/article:1', 'A <new> hall, side by side'];
        yield 'a text' => ['/documents/article:1/fr?key=p1/text', 'A <new> hall, in French'];
        yield 'the preview' => ['/documents/article:1/fr/preview?key=p1/text', 'Preview: A <new> hall, in French'];
        yield 'the review' => ['/review/fr', 'To review: French'];
        yield 'the review of what is missing' => ['/review/fr-CA?filter=missing', 'To review: French (Canada)'];
        yield 'the report' => ['/publication/fr', 'Before publishing: French'];
        yield 'the messages' => ['/documents/messages:messages', 'messages, side by side'];

        foreach (['/' => 'Traductions', '/documents/article:1' => 'A <new> hall, langues côte à côte', '/documents/article:1/fr?key=p1/text' => 'A <new> hall, français', '/review/fr' => 'À relire : français', '/publication/fr' => 'Avant de publier : français'] as $path => $title) {
            yield $path.' in French' => [$path, $title, 'fr'];
        }
    }

    public function testAPersonTranslatesATextWithoutScript(): void
    {
        $page = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text&return=/fr/page');
        self::assertSame('The hall opens on <b>Monday</b>.', $page->filter('.phil-translation-text')->first()->text());
        self::assertSame(['fr', '100000', 'phil-translation-target-description'], [$page->filter('textarea')->attr('lang'), $page->filter('textarea')->attr('maxlength'), $page->filter('textarea')->attr('aria-describedby')]);
        self::assertSame(['save', 'suggest', 'approve', 'keep'], $page->filter('form button')->extract(['value']));
        self::assertCount(0, $page->filter('script, [style], [onclick]'));

        $response = $this->send($page->filter('form'), 'save', ['target' => "\r\nLa salle ouvre\r\n<b>lundi</b>."]);
        self::assertSame(303, $response->getStatusCode());
        $page = $this->get((string) $response->headers->get('Location'));

        self::assertSame('The translation is saved.', $page->filter('[role=status]')->text());
        self::assertSame("\nLa salle ouvre\n<b>lundi</b>.", $this->field($page), 'its first line break too');
        self::assertSame('/fr/page', $page->filter('a')->first()->attr('href'));
        self::assertSame(['save', 'suggest', 'approve', 'keep', 'clear'], $page->filter('form')->first()->filter('button')->extract(['value']));

        // Sent back as it is, it is approved without being written again.
        $this->send($page->filter('form')->first(), 'approve');
        self::assertSame(SegmentState::Reviewed, $this->translations()->segment('article:1', LanguageTag::of('fr'), 'p1/text')->state);
    }

    /**
     * What was written stays in the field, beside what the text became.
     */
    public function testTwoPeopleAtOnce(): void
    {
        $page = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text');
        $this->translate('fr', 'p1/text', 'La <b>grande</b> salle');
        $response = $this->send($page->filter('form'), 'save', ['target' => 'Mon <texte>']);

        self::assertSame(409, $response->getStatusCode());
        $page = new Crawler((string) $response->getContent());
        self::assertStringStartsWith('Nothing was saved', $page->filter('[role=alert]')->text());
        self::assertSame('Not saved. A <new> hall, in French', $page->filter('title')->text());
        self::assertSame('Mon <texte>', $this->field($page));
        self::assertSame('phil-translation-error phil-translation-target-description', $page->filter('textarea')->attr('aria-describedby'));
        self::assertStringContainsString('The translation is now: La <b>grande</b> salle', $page->filter('section')->eq(1)->text());

        self::assertSame(303, $this->send($page->filter('form')->first(), 'save')->getStatusCode(), 'decided again, it is saved');
        self::assertSame('Mon <texte>', $this->translations()->segment('article:1', LanguageTag::of('fr'), 'p1/text')->target);
    }

    public function testATextIsApprovedFromTheReview(): void
    {
        $this->translate('fr', 'p1/text', 'La salle');
        $this->translate('fr', 'p2/text', 'Come and see <a href="https://example.org/">the plans</a>.');
        $page = $this->get(self::ADMIN.'/review/fr');
        self::assertCount(1, $page->filter('ol > li'));
        self::assertSame('page', $page->filter('nav a')->first()->attr('aria-current'));

        $response = $this->send($page->filter('ol form'), 'approve');
        $page = $this->get((string) $response->headers->get('Location'));
        self::assertSame('Done.', $page->filter('[role=status]')->text());
        self::assertStringContainsString('This list is empty.', $page->text());

        $page = $this->get(self::ADMIN.'/review/fr?filter=copied');
        self::assertSame(['approve', 'keep'], $page->filter('ol button')->extract(['value']));
        $this->send($page->filter('ol form'), 'keep');
        self::assertCount(0, $this->get(self::ADMIN.'/review/fr?filter=copied')->filter('ol > li'));
    }

    public function testALongReviewGoesOn(): void
    {
        $page = $this->get(self::ADMIN.'/review/fr?filter=missing');
        self::assertCount(50, $page->filter('ol > li'));
        self::assertSame(['next'], $page->filter('nav[data-slot=pagination] a')->extract(['rel']));
        $page = $this->get((string) $page->filter('a[rel=next]')->attr('href'));
        self::assertSame(['prev', 'next'], $page->filter('nav[data-slot=pagination] a')->extract(['rel']));
        self::assertStringStartsWith('The rooms, text 4', $page->filter('ol h2')->first()->text());

        $page = $this->get(self::ADMIN.'/review/fr?filter=missing&from=1000000');
        self::assertStringContainsString('Nothing is left here: go back to the start of the list.', $page->text());
        self::assertSame(['prev'], $page->filter('nav[data-slot=pagination] a')->extract(['rel']));
    }

    /**
     * Seven digits lead to the last page, not to a page that says there is nothing to translate.
     */
    public function testAPageFarAfterTheEndIsTheLast(): void
    {
        self::assertStringNotContainsString('There is nothing for you to translate.', $this->get(self::ADMIN.'/?from=1000000')->text());
        self::assertCount(20, $this->get(self::ADMIN.'/documents/article:2?from=9999999')->filter('tbody tr'));
        self::assertGreaterThan(0, $this->get(self::ADMIN.'/publication/fr?from=1000000')->filter('tbody tr')->count());
        $this->get(self::ADMIN.'/?from=99999999999999999999999');
        self::assertSame(400, $this->answer()->getStatusCode());
    }

    public function testTheLanguagesSideBySide(): void
    {
        $this->translate('fr', 'h1/text', 'Une nouvelle salle');
        $page = $this->get(self::ADMIN.'/documents/article:1');
        self::assertSame(['English', 'French', 'French (Canada)'], $page->filter('thead th')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertCount(2, $page->filter('input[type=checkbox][checked]'));
        self::assertStringContainsString('Missing Read in French', $page->filter('tbody tr')->first()->filter('td')->last()->text());

        $page = $this->get(self::ADMIN.'/documents/article:1?languages[]=fr-CA');
        self::assertSame(['fr-CA'], $page->filter('input[type=checkbox][checked]')->extract(['value']));

        // One language alone: nothing to choose.
        self::assertCount(0, $this->get(self::ADMIN.'/documents/article:2')->filter('input'));
        self::assertCount(100, $this->get(self::ADMIN.'/documents/article:2')->filter('tbody tr'));
    }

    public function testBeforePublishing(): void
    {
        $page = $this->get(self::ADMIN.'/publication/fr-CA');
        self::assertSame(['A <new> hall', 'The rooms', 'messages'], $page->filter('tbody th')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertSame(['The rooms', 'No', 'Not meant for this language', '–', '–', '–', '–'], $page->filter('tbody tr')->eq(1)->filter('th, td')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertCount(0, $page->filter('tbody tr')->eq(1)->filter('a'));
        self::assertCount(1, $this->get(self::ADMIN.'/publication/fr?waiting=1')->filter('tbody tr'));
    }

    public function testThePluralsOfAMessage(): void
    {
        $key = 'm'.hash('xxh128', 'stars').'/text';
        $page = $this->get(self::ADMIN.'/documents/messages:messages/fr?key='.$key);

        self::assertSame('stars', $page->filter('code')->text());
        self::assertSame(['1.0', 'Other', '1.0 stars'], $page->filter('table tbody tr')->eq(2)->filter('th, td')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertCount(0, $page->filter('a[href*="/preview"]'));
    }

    /**
     * What a translator wrote is never code, on any page.
     */
    public function testAHostileTranslationIsOnlyText(): void
    {
        $this->translate('fr', 'p1/text', '<script>alert(1)</script><img src=x onerror=alert(2)> "><b onclick="alert(3)">Salle</b>');
        $this->translate('fr', 'i1/alt', '"><script>alert(4)</script>');

        foreach (['/documents/article:1', '/documents/article:1/fr?key=p1/text', '/documents/article:1/fr-CA?key=p1/text', '/documents/article:1/fr/preview?key=p1/text', '/review/fr'] as $path) {
            $page = $this->get(self::ADMIN.$path);
            self::assertSame(200, $this->answer()->getStatusCode());
            self::assertCount(0, $page->filter('script, [onerror], [onclick]'), $path);
        }
    }

    #[DataProvider('people')]
    public function testWhoMayDoWhat(string $method, string $path, ?string $user, int $status): void
    {
        $fields = ['_csrf_token' => 'csrf-token', 'key' => 'p1/text', 'action' => 'save', 'target' => 'Salle', 'shown' => 'x'];

        if ('GET' === $method) {
            $this->get(self::ADMIN.$path, $user);
        } else {
            $this->post(self::ADMIN.$path, $fields, $user);
        }

        self::assertSame($status, $this->answer()->getStatusCode());
        self::assertStringNotContainsString('Monday', 200 === $status || 409 === $status ? '' : (string) $this->answer()->headers->get('Location'));
    }

    /**
     * @return iterable<string, array{string, string, string|null, int}>
     */
    public static function people(): iterable
    {
        foreach (['', '/fr?key=p1/text', '/fr/preview'] as $page) {
            foreach (['article:1', 'article:secret', 'article:none'] as $document) {
                yield 'a reader, '.$document.$page => ['GET', '/documents/'.$document.$page, 'reader', 403];
                yield 'nobody, '.$document.$page => ['GET', '/documents/'.$document.$page, null, 401];
            }

            yield 'a lead, a hidden content'.$page => ['GET', '/documents/article:secret'.$page, 'lead', 403];
            yield 'a translator of French'.$page => ['GET', '/documents/article:1'.$page, 'french', 200];
        }

        yield 'a translator of French, in Canadian French' => ['GET', '/documents/article:1/fr-CA?key=p1/text', 'french', 403];
        yield 'a translator of French, a form in Canadian French' => ['POST', '/documents/article:1/fr-CA', 'french', 403];
        yield 'a reader, a form' => ['POST', '/documents/article:1/fr', 'reader', 403];
        yield 'nobody, a form' => ['POST', '/documents/article:1/fr', null, 401];
        yield 'nobody, the switch' => ['POST', '/page-mode', null, 401];
        yield 'a reference that cannot be one' => ['GET', '/documents/a%00b/fr', 'lead', 404];
    }

    public function testSomeoneWhoTranslatesNothingSeesNoContent(): void
    {
        foreach (['/', '/review/fr', '/review/fr?filter=missing', '/publication/fr'] as $path) {
            $page = $this->get(self::ADMIN.$path, 'reader');
            self::assertSame(200, $this->answer()->getStatusCode());
            self::assertStringNotContainsString('hall', $page->text());
        }
    }

    public function testOnlyAReviewerApproves(): void
    {
        $this->translate('fr', 'p1/text', 'La salle');
        self::assertCount(0, $this->get(self::ADMIN.'/review/fr', 'french')->filter('ol button'));
        $page = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text', 'french');
        self::assertNotContains('approve', $page->filter('form')->first()->filter('button')->extract(['value']));

        self::assertSame(422, $this->send($page->filter('form')->first(), 'approve', user: 'french')->getStatusCode());
        self::assertSame(SegmentState::Translated, $this->translations()->segment('article:1', LanguageTag::of('fr'), 'p1/text')->state);
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('forms')]
    public function testAFormWrittenByHand(array $fields, int $status, string $site = 'same-origin'): void
    {
        $form = $this->get(self::ADMIN.'/documents/article:1/fr?key=p1/text')->filter('form');
        $sent = ['_csrf_token' => 'csrf-token', 'key' => 'p1/text', 'action' => 'save', 'target' => 'Salle', 'shown' => $form->filter('[name=shown]')->attr('value'), 'return' => '/fr/page'];

        self::assertSame($status, $this->post(self::ADMIN.'/documents/article:1/fr', array_filter([...$sent, ...$fields], static fn (mixed $value): bool => null !== $value), site: $site)->getStatusCode());
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: int, 2?: string}>
     */
    public static function forms(): iterable
    {
        yield 'as it should be' => [[], 303];
        yield 'from another site' => [[], 403, 'cross-site'];
        yield 'without a token' => [['_csrf_token' => null], 403];

        foreach (['_csrf_token', 'key', 'action', 'target', 'shown', 'return', 'queue_filter'] as $field) {
            yield 'a list for '.$field => [[$field => ['x']], 400];
        }

        yield 'a place that is no number' => [['queue_filter' => 'to-review', 'queue_from' => 'x'], 400];
        yield 'cut before the text' => [['target' => null, 'shown' => null, 'return' => null], 409];
        yield 'cut before the action' => [['action' => null], 400];
        yield 'a null character in the text' => [['target' => "Sal\0le"], 422];
        yield 'a null character in the key' => [['key' => "p1/text\0"], 404];
        yield 'not UTF-8' => [['target' => "Sal\xE9"], 422];
    }

    /**
     * Whatever the number of texts, one read of each content by language, and by parent language.
     */
    public function testTheListReadsOnceEachContentAndLanguage(): void
    {
        $this->translate('fr', 'p1/text', 'La salle');
        $this->get(self::ADMIN.'/');
        $queries = $this->queries(fn (): Crawler => $this->get(self::ADMIN.'/'));

        // French, Canadian French and its parent for two contents; French alone for the third.
        self::assertSame(7, $queries);
    }

    /**
     * What a browser shows in the field.
     */
    private function field(Crawler $page): string
    {
        return $page->filter('textarea')->getNode(0)->textContent ?? '';
    }
}
