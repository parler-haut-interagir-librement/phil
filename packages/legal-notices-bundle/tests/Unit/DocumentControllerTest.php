<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\LegalNotices\ConsentCategory;
use Phil\LegalNotices\DocumentType;
use Phil\LegalNotices\LegalNotices;
use Phil\LegalNotices\PlainTextBody;
use Phil\LegalNotices\SiteIdentity;
use Phil\LegalNoticesBundle\Infrastructure\Http\DocumentController;
use Phil\LegalNoticesBundle\Infrastructure\Privacy\ScheduleRetentionDurations;
use Phil\LegalNoticesBundle\Infrastructure\Source\ConfigDocumentSource;
use Phil\LegalNoticesBundle\Tests\Unit\Fixture\FixedSchedule;
use Phil\LegalNoticesBundle\Tests\Unit\Fixture\Kit;
use Phil\LegalNoticesBundle\Tests\Unit\Fixture\ListedConsent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

#[CoversClass(DocumentController::class)]
final class DocumentControllerTest extends TestCase
{
    public function testTheVersionInForce(): void
    {
        $response = $this->controller()->current(self::in('fr_CA'), 'legal_notice');

        self::assertSame('legal_notice|1|<p>Publié par Example.</p>||[]|[]|1|2|2026-12-15|layout.html.twig', $response->getContent());
        self::assertSame(DocumentController::CURRENT_CACHE, $response->headers->get('Cache-Control'));
        self::assertSame('fr-CA', $response->headers->get('Content-Language'));
        self::assertSame(200, $response->getStatusCode());
    }

    public function testThePrivacyPolicyListsTheRetentionAndTheConsent(): void
    {
        $response = $this->controller()->current(self::in('fr'), 'privacy_policy');

        self::assertSame('privacy_policy|2|<p>Policy</p>||[{"label":"Comptes","period":"2 ans"},{"label":"orders","period":"the end of the warranty"},{"label":"logs","period":"pas encore fix\u00e9e"}]|[{"label":"Mesure","label_lang":null,"description":"Pages","description_lang":null,"necessary":false,"cookies":["_pk"]}]|2|-|2026-12-15|layout.html.twig', $response->getContent());
        self::assertSame($response->getContent(), $this->controller()->current(self::in('fr-CA'), 'privacy_policy')->getContent());
        self::assertSame('privacy_policy|2|<p>Policy</p>||[]|[]|2|-|2026-12-15|layout.html.twig', $this->controller(false, false)->current(self::in('fr'), 'privacy_policy')->getContent());
        self::assertSame('privacy_policy|2|<p>Policy</p>||[]|[{"label":"Audience","label_lang":"en","description":"Pages","description_lang":"fr","necessary":false,"cookies":["_pk"]}]|2|-|2026-12-15|layout.html.twig', $this->controller(false)->current(self::in('de'), 'privacy_policy')->getContent());
        self::assertStringContainsString('|[{"label":"users","period":"2 years"}', (string) $this->controller(true, false)->current(self::in('en'), 'privacy_policy')->getContent());
    }

    public function testTheSectionsAreShownByDefault(): void
    {
        $notices = Kit::notices(
            new ScheduleRetentionDurations(new FixedSchedule()),
            new ListedConsent([new ConsentCategory('necessary', true, ['en' => 'Necessary']), new ConsentCategory('analytics', false, ['en' => 'Audience'])]),
        );
        $controller = new DocumentController($notices, $this->twig(), new MockClock(new DateTimeImmutable('2026-12-15 UTC')), 'layout.html.twig');

        self::assertSame('privacy_policy|2|<p>Policy</p>||[{"label":"users","period":"2 years"},{"label":"orders","period":"the end of the warranty"},{"label":"logs","period":"not set yet"}]|[{"label":"Necessary","label_lang":null,"description":null,"description_lang":null,"necessary":true,"cookies":[]},{"label":"Audience","label_lang":null,"description":null,"description_lang":null,"necessary":false,"cookies":[]}]|2|-|2026-12-15|layout.html.twig', $controller->current(self::in('en'), 'privacy_policy')->getContent());
    }

    public function testAVersionAtItsOwnAddress(): void
    {
        $response = $this->controller()->version(self::in('fr'), 'legal_notice', 2);

        self::assertSame('legal_notice|2|<p>Second</p>|Nouvel hébergeur|[]|[]|1|2|2026-12-15|layout.html.twig', $response->getContent());
        self::assertSame(DocumentController::VERSION_CACHE, $response->headers->get('Cache-Control'));
        self::assertStringContainsString('|New host|', (string) $this->controller()->version(self::in('de'), 'legal_notice', 2)->getContent());
    }

    public function testTheHistory(): void
    {
        $response = $this->controller()->history(self::in('en'), 'privacy_policy');

        self::assertSame('privacy_policy|2,1,|2|-|2026-12-15|layout.html.twig', $response->getContent());
        self::assertSame(DocumentController::CURRENT_CACHE, $response->headers->get('Cache-Control'));
        self::assertSame('en', $response->headers->get('Content-Language'));
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function cacheTimes(): iterable
    {
        yield 'no version is near' => ['2026-12-15 00:00:00', 300, 3600];
        yield 'an hour and a second before' => ['2026-12-31 22:59:59', 300, 3600];
        yield 'less than an hour before' => ['2026-12-31 23:30:00', 300, 1800];
        yield 'a minute before' => ['2026-12-31 23:59:00', 60, 60];
        yield 'when it takes effect' => ['2027-01-01 00:00:00', 300, 3600];
    }

    #[DataProvider('cacheTimes')]
    public function testThePagesAreCachedUntilTheNextVersionTakesEffectAtMost(string $now, int $current, int $version): void
    {
        $controller = new DocumentController(Kit::notices(), $this->twig(), new MockClock(new DateTimeImmutable($now.' UTC')), 'layout.html.twig');

        self::assertSame(\sprintf('max-age=%d, public', $current), $controller->current(self::in('en'), 'legal_notice')->headers->get('Cache-Control'));
        self::assertSame(\sprintf('max-age=%d, public', $current), $controller->history(self::in('en'), 'legal_notice')->headers->get('Cache-Control'));
        self::assertSame(\sprintf('max-age=%d, public', $version), $controller->version(self::in('en'), 'legal_notice', 1)->headers->get('Cache-Control'));
        self::assertSame(\sprintf('max-age=%d, public', $version), $controller->version(self::in('en'), 'legal_notice', 2)->headers->get('Cache-Control'));
    }

    public function testATextInAnotherLanguageThanThePageIsSaidSo(): void
    {
        $twig = new Environment(new ArrayLoader([
            '@PhilLegalNotices/document.html.twig' => '{{ html_lang ?? "-" }}|{{ summary_lang ?? "-" }}|{% for row in consent %}{{ row.label_lang ?? "-" }}|{{ row.description_lang ?? "-" }}{% endfor %}',
            '@PhilLegalNotices/history.html.twig' => '{{ summaries|json_encode|raw }}',
        ]), ['strict_variables' => true]);
        $notices = new LegalNotices(new ConfigDocumentSource([
            'legal_notice' => [
                Kit::version(1, 'published', '2026-11-01', null, ['en' => 'English', 'fr' => 'Français'], ['pt_BR' => 'Novo', 'en' => 'New']),
                Kit::version(2, 'withdrawn', '2026-11-02', null, ['en' => 'English']),
            ],
            'privacy_policy' => [Kit::version(1, 'published', '2026-11-01', null, ['pt_BR' => 'Política'])],
        ]), new PlainTextBody(), new SiteIdentity(), null, new ListedConsent([new ConsentCategory('ads', false, ['fr' => 'Publicité', 'en' => 'Ads'], ['en' => 'Pages'])]));
        $controller = static fn (?string $fallback = null): DocumentController => new DocumentController($notices, $twig, new MockClock(new DateTimeImmutable('2026-12-15 UTC')), 'layout.html.twig', fallbackLocale: $fallback);
        $page = static fn (string $type, string $locale, ?string $fallback = null): array => [($response = $controller($fallback)->current(self::in($locale), $type))->getContent(), $response->headers->get('Content-Language')];

        self::assertSame(['-|en|', 'fr-CA'], $page('legal_notice', 'fr_CA'));
        self::assertSame(['-|-|', 'en'], $page('legal_notice', 'en'));
        self::assertSame(['en|pt-BR|', 'de, en'], $page('legal_notice', 'de', 'pt_BR'));
        self::assertSame(['pt-BR|-|-|en', 'fr, pt-BR'], $page('privacy_policy', 'fr'));
        self::assertSame(['pt-BR|-|-|-', 'en, pt-BR'], $page('privacy_policy', 'en'));
        self::assertSame('{"2":null,"1":{"text":"New","lang":"en"}}', $controller()->history(self::in('fr'), 'legal_notice')->getContent());
        self::assertSame('{"2":null,"1":{"text":"Novo","lang":"pt-BR"}}', $controller('pt_BR')->history(self::in('fr'), 'legal_notice')->getContent());
        self::assertSame('{"2":null,"1":{"text":"New","lang":null}}', $controller('pt_BR')->history(self::in('en-CA'), 'legal_notice')->getContent());
    }

    public function testAnOldPolicySendsToTheOneInForceForTheSectionsOfToday(): void
    {
        $twig = new Environment(new ArrayLoader(['@PhilLegalNotices/document.html.twig' => '{{ retention|length }}|{{ consent|length }}|{{ sections_current ? "sent" : "-" }}']), ['strict_variables' => true]);
        $source = new ConfigDocumentSource([
            'legal_notice' => [Kit::version(1, 'withdrawn', '2026-11-01', null, ['en' => 'a']), Kit::version(2, 'published', '2026-11-01', null, ['en' => 'a'])],
            'privacy_policy' => [
                Kit::version(1, 'withdrawn', '2026-11-01', null, ['en' => 'a']),
                Kit::version(2, 'published', '2026-11-01', null, ['en' => 'a']),
                Kit::version(3, 'published', '2026-12-01', null, ['en' => 'a']),
                Kit::version(4, 'published', '2026-12-01', '2027-01-01', ['en' => 'a']),
            ],
        ]);
        $retention = new ScheduleRetentionDurations(new FixedSchedule());
        $consent = new ListedConsent([new ConsentCategory('ads', false, ['en' => 'Ads'])]);
        $page = static fn (int $number, string $type = 'privacy_policy', ?ScheduleRetentionDurations $periods = null, ?ListedConsent $categories = null, bool $retentionSection = true, bool $consentSection = true, string $now = '2026-12-15'): string => (string) new DocumentController(new LegalNotices($source, new PlainTextBody(), new SiteIdentity(), $periods, $categories), $twig, new MockClock(new DateTimeImmutable($now.' UTC')), 'layout.html.twig', $retentionSection, $consentSection)->version(self::in('en'), $type, $number)->getContent();

        self::assertSame('0|0|sent', $page(1, periods: $retention, categories: $consent));
        self::assertSame('0|0|sent', $page(2, periods: $retention, categories: $consent));
        self::assertSame('3|1|-', $page(3, periods: $retention, categories: $consent));
        self::assertSame('3|1|-', $page(4, periods: $retention, categories: $consent));
        self::assertSame('0|0|sent', $page(1, periods: $retention));
        self::assertSame('0|0|sent', $page(1, categories: $consent));
        self::assertSame('0|0|-', $page(1));
        self::assertSame('0|0|-', $page(1, periods: $retention, categories: $consent, retentionSection: false, consentSection: false));
        self::assertSame('0|0|-', $page(1, 'legal_notice', $retention, $consent));
        self::assertSame('0|0|-', $page(1, periods: $retention, categories: $consent, now: '2026-10-01'));
    }

    private static function in(string $locale): Request
    {
        $request = new Request();
        $request->setLocale($locale);

        return $request;
    }

    public function testTheClockIsReadOncePerPage(): void
    {
        $clock = new class implements ClockInterface {
            public int $read = 0;

            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable(0 === $this->read++ ? '2026-12-31 23:59:59 UTC' : '2027-01-01 00:00:00 UTC');
            }
        };
        $response = new DocumentController(Kit::notices(), $this->twig(), $clock, 'layout.html.twig')->current(self::in('en'), 'legal_notice');

        self::assertSame(1, $clock->read);
        self::assertStringEndsWith('|1|2|2026-12-31|layout.html.twig', (string) $response->getContent());
        self::assertSame('max-age=1, public', $response->headers->get('Cache-Control'));
    }

    public function testTheRouteNames(): void
    {
        self::assertSame('phil_legal_notices_legal_notice', DocumentController::route(DocumentType::LegalNotice));
        self::assertSame('phil_legal_notices_privacy_policy_history', DocumentController::route(DocumentType::PrivacyPolicy, 'history'));
    }

    public function testWhatIsNotThereIsNotFound(): void
    {
        $empty = new DocumentController(Kit::notices(), $this->twig(), new MockClock(new DateTimeImmutable('2026-10-01 UTC')), 'layout.html.twig');
        $cases = [
            'an unknown document' => fn (): Response => $this->controller()->current(self::in('en'), 'terms'),
            'nothing in force' => static fn (): Response => $empty->current(new Request(), 'legal_notice'),
            'a draft' => fn (): Response => $this->controller()->version(self::in('en'), 'legal_notice', 3),
            'a version that is none' => fn (): Response => $this->controller()->version(self::in('en'), 'privacy_policy', 9),
            'an unknown history' => fn (): Response => $this->controller()->history(self::in('en'), 'cookies'),
        ];

        foreach ($cases as $case => $call) {
            try {
                $call();
                self::fail($case.' was found.');
            } catch (NotFoundHttpException $notFoundHttpException) {
                self::assertSame(404, $notFoundHttpException->getStatusCode(), $case);
            }
        }

        $noVersion = new DocumentController(new LegalNotices(new ConfigDocumentSource(['legal_notice' => [Kit::version(1, 'draft', null, '2026-01-01', ['en' => 'a'])]]), new PlainTextBody(), new SiteIdentity()), $this->twig(), new MockClock(), 'layout.html.twig');
        $this->expectException(NotFoundHttpException::class);
        $noVersion->history(new Request(), 'legal_notice');
    }

    private function controller(bool $retention = true, bool $consent = true): DocumentController
    {
        $notices = Kit::notices(
            new ScheduleRetentionDurations(new FixedSchedule(), ['R-001' => ['fr' => 'Comptes']]),
            new ListedConsent([new ConsentCategory('analytics', false, ['en' => 'Audience', 'fr' => 'Mesure'], ['fr' => 'Pages'], ['_pk'])]),
        );

        return new DocumentController($notices, $this->twig(), new MockClock(new DateTimeImmutable('2026-12-15 UTC')), 'layout.html.twig', $retention, $consent);
    }

    private function twig(): Environment
    {
        return new Environment(new ArrayLoader([
            '@PhilLegalNotices/document.html.twig' => '{{ type.value }}|{{ version.number }}|{{ html|raw }}|{{ summary }}|{{ retention|json_encode|raw }}|{{ consent|json_encode|raw }}|{{ in_force.number|default("-") }}|{{ upcoming.number|default("-") }}|{{ now|date("Y-m-d", false) }}|{{ layout }}',
            '@PhilLegalNotices/history.html.twig' => '{{ type.value }}|{% for version in versions %}{{ version.number }},{% endfor %}|{{ in_force.number|default("-") }}|{{ upcoming.number|default("-") }}|{{ now|date("Y-m-d", false) }}|{{ layout }}',
        ]), ['strict_variables' => true]);
    }
}
