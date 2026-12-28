<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Functional;

use DOMElement;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\State\ExpiryStatus;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * The four templates, drawn with the recipes of the kit.
 */
#[CoversNamespace('Phil\ContentExpiry')]
final class TemplatesTest extends ExpiryTestCase
{
    public function testThePanelsOfAContentOnline(): void
    {
        $article = $this->online('article', 'en', 'fr');
        $page = Publication::of($article, 'en');
        $this->keep(new ExpiryRecord($page, reviewer: '7', reviewEveryDays: 30, verifiedAt: self::at('2027-01-01 02:00 UTC'), verifiedBy: 'ada', verifiedVersion: 9, nextReviewAt: self::at('2027-02-01 UTC'), expiresAt: self::at('2027-04-01 03:30 UTC'), action: 'move', target: '7', blockedReason: 'Refused: <b>draft</b>.'));
        $html = $this->panels($page);
        $crawler = new Crawler($html);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('<b>', $html);
        self::assertSame(['/expire', '/keep', '/verify', '/reviewer'], $crawler->filter('form')->extract(['action']));
        // Before the languages, which a request of too many fields loses first.
        self::assertSame(array_fill(0, 4, '_token'), $crawler->filter('form > :first-child')->extract(['name']));
        self::assertSame(array_fill(0, 4, 'token-"1"'), $crawler->filter('form > :first-child')->extract(['value']));
        self::assertSame('post', $crawler->filter('form')->attr('method'));

        self::assertSame('2027-03-31T23:30', $crawler->filter('form[action="/expire"] input[name=at]')->attr('value'));
        self::assertSame(['move', '7'], $crawler->filter('form[action="/expire"] option[selected]')->extract(['value']));
        self::assertSame(['mark', 'unpublish', 'move', 'trash'], $crawler->filter('select[name=action] option')->extract(['value']));
        self::assertSame(['', 'archives', '7'], $crawler->filter('select[name=target] option')->extract(['value']));
        self::assertStringContainsString('Refused: <b>draft</b>.', $crawler->filter('p[lang=en]')->text());
        self::assertSame(['1', '1'], $crawler->filter('input[type=checkbox]')->extract(['value']));
        self::assertEqualsCanonicalizing(['versions[en]', 'versions[fr]'], $crawler->filter('input[type=checkbox]')->extract(['name']));
        self::assertSame(['7'], $crawler->filter('select[name=reviewer] option[selected]')->extract(['value']));
        self::assertStringContainsString('Changed since', $crawler->filter('table')->last()->text());
        self::assertSame('30', $crawler->filter('input[name=days]')->attr('value'));

        foreach ($crawler->filter('main input:not([type=hidden]), main select') as $field) {
            self::assertInstanceOf(DOMElement::class, $field);
            self::assertTrue($field->hasAttribute('aria-label') || 1 === $crawler->filter('label[for="'.$field->getAttribute('id').'"]')->count(), $field->getAttribute('name'));
        }

        $ids = $crawler->filter('[id]')->each(static fn (Crawler $element): string => (string) $element->attr('id'));
        self::assertSame(array_unique($ids), $ids);
        self::assertStringNotContainsString('phil_content_expiry', $html);
    }

    public function testThePanelsOfAContentUnderEmbargo(): void
    {
        $article = $this->written('article', 'fr');
        $page = Publication::of($article, 'fr');
        $this->planner()->embargo('ada', $page, self::at('2027-04-01 10:00 UTC'));
        $crawler = new Crawler($this->panels($page, 'fr'));

        self::assertSame(['/embargo', '/lift', '/expire', '/reviewer'], $crawler->filter('form')->extract(['action']));
        self::assertSame('2027-04-01T06:00', $crawler->filter('form[action="/embargo"] input[name=at]')->attr('value'));
        self::assertNull($crawler->filter('form[action="/expire"] input[name=at]')->attr('value'));
        self::assertCount(0, $crawler->filter('aside'));
        self::assertSame(['Juste avant la fin de l’embargo2027-04-01 05:59:59Caché', 'À la fin de l’embargo2027-04-01 06:00:00Visible'], $crawler->filter('table')->first()->filter('tbody tr')->each(static fn (Crawler $row): string => trim((string) preg_replace('/\s*\n\s*/', '', $row->text(normalizeWhitespace: false)))));
        self::assertStringContainsString('Sous embargo', $crawler->filter('table')->last()->text());
        self::assertStringContainsString('Pas en ligne', $crawler->filter('table')->last()->text());
    }

    /**
     * A reviewer the application no longer lists stays chosen: saving the delay would silently replace them.
     */
    public function testAReviewerNoLongerListedStaysChosen(): void
    {
        $page = Publication::of($this->online('article', 'en'), 'en');
        $this->keep(new ExpiryRecord($page, reviewer: 'gone'));

        self::assertSame(['gone'], new Crawler($this->panels($page))->filter('select[name=reviewer] option[selected]')->extract(['value']));
    }

    /**
     * @param array<string, string> $dates
     * @param list<string>          $texts
     */
    #[DataProvider('notices')]
    public function testReadersAreTold(string $language, string $moment, array $dates, array $texts): void
    {
        $page = Publication::of($this->online('article', 'en'), 'en');
        $this->clock()->modify($moment);
        $this->keep(new ExpiryRecord($page, ...array_map(self::at(...), $dates), verifiedVersion: isset($dates['verifiedAt']) ? 1 : null, action: isset($dates['expiresAt']) ? 'mark' : null));
        $crawler = new Crawler($this->panels($page, $language));

        self::assertSame($texts, $crawler->filter('aside p')->each(static fn (Crawler $text): string => $text->text()));
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>, list<string>}>
     */
    public static function notices(): iterable
    {
        yield 'nothing' => ['en', '2027-03-02 UTC', [], []];

        yield 'expired' => ['en', '2027-03-02 UTC', ['expiresAt' => '2027-03-01 UTC'], ['This content expired on 2027-03-01.']];

        yield 'expiré' => ['fr', '2027-03-02 UTC', ['expiresAt' => '2027-03-01 UTC'], ['Ce contenu a expiré le 2027-03-01.']];

        yield 'unverified' => ['fr', '2027-03-02 UTC', ['nextReviewAt' => '2027-03-01 UTC', 'verifiedAt' => '2027-01-01 UTC'], ['Ce contenu n’a pas été vérifié récemment.', 'Dernière vérification : 2027-01-01.']];

        yield 'old' => ['fr', '2030-03-02 UTC', [], ['Publié il y a 3 ans, ce contenu peut être dépassé.']];
    }

    /**
     * Each text of the templates, of the states and of the errors exists in both languages.
     */
    public function testTheTwoLanguagesHaveTheSameTexts(): void
    {
        $translator = $this->service(TranslatorBagInterface::class, 'translator');
        $english = $translator->getCatalogue('en')->all('phil_content_expiry');
        $french = $translator->getCatalogue('fr')->all('phil_content_expiry');

        self::assertSame(array_keys($english), array_keys($french));
        self::assertNotSame([], $english);

        foreach ([...array_map(static fn (ExpiryStatus $status): string => $status->translationKey(), ExpiryStatus::cases()), 'closure.content_deleted', 'action.mark', 'action.unpublish', 'action.move', 'action.archive', 'action.trash', 'error.denied', 'error.action', 'error.changed', 'error.gone', 'error.invalid', 'error.nothing_to_expire'] as $key) {
            self::assertArrayHasKey($key, $english);
        }
    }

    private function panels(Publication $page, string $language = 'en'): string
    {
        $response = $this->request('/panels/'.$page->reference->resourceKey.'/'.$page->reference->resourceId.'/'.$page->locale->value, $language);
        self::assertSame(200, $response->getStatusCode(), substr((string) $response->getContent(), 0, 2000));

        return (string) $response->getContent();
    }

    /**
     * What happened without anybody at the screen is said there, and can be put aside.
     */
    public function testThePanelsSayWhatHappenedMeanwhile(): void
    {
        $page = Publication::of($this->written('article', 'fr'), 'fr');
        $this->keep(new ExpiryRecord($page, visibleFrom: self::at('2027-02-01 UTC'), reminderGivenUpAt: self::at('2027-02-02 UTC'), removedExpiresAt: self::at('2027-01-01 05:00 UTC')));

        $crawler = new Crawler($this->panels($page, 'fr'));

        self::assertSame([
            'Contenu restauré de la corbeille : sa date d’expiration, 2027-01-01 00:00, a été retirée. Fixez-en une autre s’il doit encore expirer.',
            'L’embargo est terminé, mais le contenu n’est pas en ligne. Un nouvel essai de publication a lieu chaque jour.',
            'Le rappel de vérification de ce contenu a échoué plusieurs fois et a été abandonné le 2027-02-02. Vérifiez qui en est responsable, puis enregistrez : les rappels recommencent.',
        ], $crawler->filter('[data-slot=alert] p')->each(static fn (Crawler $text): string => $text->text()));
        self::assertSame(['/embargo', '/lift', '/expire', '/keep', '/reviewer'], $crawler->filter('form')->extract(['action']));
        self::assertSame('Laisser sans date d’expiration', $crawler->filter('form[action="/keep"] button')->text());
        self::assertStringContainsString('Rappel abandonné', $crawler->filter('table')->last()->text());
    }
}
