<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Infrastructure\Http\ConfirmationController;
use Phil\GuardianConsentBundle\Infrastructure\Http\Pages;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use Phil\GuardianConsentBundle\Tests\Unit\Support\FixedMembers;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Extension\CoreExtension;

/**
 * The page of the holder of parental authority, reached from the emailed link, on the library and its Doctrine stores.
 */
#[CoversClass(ConfirmationController::class)]
#[CoversClass(Pages::class)]
final class ConfirmationControllerTest extends TestCase
{
    private Consents $consents;

    private string $token;

    protected function setUp(): void
    {
        $this->consents = new Consents()->registered();
        $this->consents->consent->request(new MemberId(Consents::MEMBER), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('public-profile'), new Feature('classifieds')], new NoticeVersion('2026-01'));

        $this->token = $this->consents->notifier->lastToken();
    }

    public function testTheLinkShowsTheRequestAndDecidesNothing(): void
    {
        $response = $this->controller()->open($this->token);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSealed($response);
        self::assertSame('A consent is asked of you', $page->filter('h1')->text());
        self::assertSame('Ada, below the age of consent, asks your consent, as holder of parental authority, to use these parts of the site.', $page->filter('h1 + p')->text());
        self::assertSame(['Public profile', 'classifieds'], $page->filter('fieldset label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame([null, null], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
        self::assertSame('/guardian-consent/confirm/'.$this->token, $page->filter('form')->attr('action'));
        self::assertSame('This request may be answered until 2026-06-08 10:00 UTC.', $page->filter('form > p')->last()->text());
        self::assertSame('Read the text this consent is given on (version 2026-01)', $page->filter('form a')->text());
        self::assertCount(0, $page->filter('[role=alert]'));
        self::assertSame(ConsentStatus::Pending, $this->consentTo('public-profile'));
    }

    public function testARequestOnAFormerTextNeverLinksToTheCurrentOne(): void
    {
        $page = $this->notice(Web::pages('https://example.org/privacy', '2026-06'));

        self::assertCount(0, $page->filter('a'));
        self::assertSame('The consent is given on version 2026-01 of the text. The text has changed since this request. To read the current text, ask the member to send a new request.', $page->text());

        // It may still be answered.
        $this->controller(pages: Web::pages('https://example.org/privacy', '2026-06'))->decide(new Request(request: ['features' => ['classifieds']]), $this->token);
        self::assertSame(ConsentStatus::Granted, $this->consentTo('classifieds'));
    }

    public function testAnAddressWithTheVersionLinksToTheTextOfTheRequest(): void
    {
        $page = $this->notice(Web::pages('https://example.org/privacy/{version}#minors', '2026-06'));

        self::assertSame('https://example.org/privacy/2026-01#minors', $page->filter('a')->attr('href'));
        self::assertSame('Read the text this consent is given on (version 2026-01)', $page->text());
    }

    public function testTheVersionIsEncodedInTheAddress(): void
    {
        $this->consents->consent->request(new MemberId(Consents::MEMBER), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('messages')], new NoticeVersion('2026+a'));
        $this->token = $this->consents->notifier->lastToken();

        self::assertSame('https://example.org/2026%2Ba', $this->notice(Web::pages('https://example.org/{version}'))->filter('a')->attr('href'));
    }

    public function testATextWithoutAnAddressIsNamedByItsVersion(): void
    {
        self::assertSame('The consent is given on version 2026-01 of the text.', $this->notice(Web::pages(null))->text());
        self::assertStringStartsWith('The consent is given on version 2026-01 of the text. The text has changed since', $this->notice(Web::pages(null, '2026-06'))->text());
    }

    public function testAnExpiryTellsTheTwoHoursOfTheNightTheClocksGoBackApart(): void
    {
        $twig = Web::twig();
        $twig->getExtension(CoreExtension::class)->setTimezone('America/Toronto');

        foreach (['2026-10-25 05:30:00' => '2026-11-01 01:30 EDT', '2026-10-25 06:30:00' => '2026-11-01 01:30 EST'] as $sentAt => $shown) {
            $this->consents->clock->modify($sentAt);
            $this->consents->consent->request(new MemberId(Consents::MEMBER), new Guardian(new GuardianId('guardian-1'), 'parent@example.org'), [new Feature('messages')], new NoticeVersion('2026-01'));
            $page = new Crawler((string) $this->controller(pages: Web::pages(twig: $twig))->open($this->consents->notifier->lastToken())->getContent());

            self::assertSame('This request may be answered until '.$shown.'.', $page->filter('form > p')->last()->text());
        }
    }

    public function testAMemberTheDirectoryDoesNotNameIsNotNamed(): void
    {
        $page = new Crawler((string) $this->controller(new FixedMembers(name: null))->open($this->token)->getContent());

        self::assertSame('A member below the age of consent asks your consent, as holder of parental authority, to use these parts of the site.', $page->filter('h1 + p')->text());
    }

    public function testTheAnswerGrantsWhatIsTickedAndRefusesTheRest(): void
    {
        $response = $this->controller()->decide(new Request(request: ['features' => ['classifieds']]), $this->token);
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSealed($response);
        self::assertSame('Your answer is recorded', $page->filter('h1')->text());
        self::assertSame('The parts of the site you ticked are granted; the others are refused.', $page->filter('[role=status]')->text());
        self::assertSame(ConsentStatus::Granted, $this->consentTo('classifieds'));
        self::assertSame(ConsentStatus::Refused, $this->consentTo('public-profile'));

        $used = $this->controller()->open($this->token);
        self::assertSame(Response::HTTP_NOT_FOUND, $used->getStatusCode());
        self::assertSame('This link is unknown, already used, or replaced by a later answer. Ask the member to send a new request if needed.', new Crawler((string) $used->getContent())->filter('[role=alert]')->text());
    }

    public function testARefusalClosesTheOlderLinksThatAskTheSameFeature(): void
    {
        $this->consents->clock->modify('+1 hour');
        $this->consents->consent->request(new MemberId(Consents::MEMBER), new Guardian(new GuardianId('guardian-2'), 'other@example.org'), [new Feature('classifieds')], new NoticeVersion('2026-01'));
        $this->controller()->decide(new Request(), $this->consents->notifier->lastToken());

        $response = $this->controller()->decide(new Request(request: ['features' => ['classifieds', 'public-profile']]), $this->token);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertSame(ConsentStatus::Refused, $this->consentTo('classifieds'));
        self::assertSame(ConsentStatus::Refused, $this->consentTo('public-profile'));
    }

    public function testAnAnswerThatGrantsNothingRefusesEverything(): void
    {
        $page = new Crawler((string) $this->controller()->decide(new Request(), $this->token)->getContent());

        self::assertSame('Every part of the site asked is refused.', $page->filter('[role=status]')->text());
        self::assertSame(ConsentStatus::Refused, $this->consentTo('classifieds'));
    }

    public function testAnAnswerForAFeatureTheRequestDoesNotAskIsShownOnTheForm(): void
    {
        foreach ([['messages', 'classifieds'], ['Not a feature!']] as $features) {
            $response = $this->controller()->decide(new Request(request: ['features' => $features]), $this->token);
            $page = new Crawler((string) $response->getContent());

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
            $this->assertSealed($response);
            self::assertSame('This answer cannot be recorded: tick only the parts of the site the request asks.', $page->filter('[role=alert]')->text());
        }

        self::assertSame(ConsentStatus::Pending, $this->consentTo('classifieds'));
    }

    public function testTheBoxesTickedStayTickedOnARefusal(): void
    {
        $page = new Crawler((string) $this->controller()->decide(new Request(request: ['features' => ['classifieds', 'messages']]), $this->token)->getContent());

        self::assertSame([null, ''], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testAnUnknownOrForgedTokenOpensNothing(): void
    {
        $forged = substr($this->token, 0, -1).(str_ends_with($this->token, 'A') ? 'B' : 'A');

        foreach (['nothing', $forged] as $token) {
            $open = $this->controller()->open($token);
            $decide = $this->controller()->decide(new Request(request: ['features' => ['classifieds']]), $token);

            self::assertSame(Response::HTTP_NOT_FOUND, $open->getStatusCode());
            self::assertSame(Response::HTTP_NOT_FOUND, $decide->getStatusCode());
            $this->assertSealed($open);
            self::assertSame('This link opens nothing', new Crawler((string) $decide->getContent())->filter('h1')->text());
        }

        self::assertSame(ConsentStatus::Pending, $this->consentTo('classifieds'));
    }

    public function testAnExpiredRequestOpensNothing(): void
    {
        $this->consents->clock->modify('2026-06-09 10:00:00');

        $open = $this->controller()->open($this->token);
        $decide = $this->controller()->decide(new Request(request: ['features' => ['classifieds']]), $this->token);

        self::assertSame(Response::HTTP_GONE, $open->getStatusCode());
        self::assertSame(Response::HTTP_GONE, $decide->getStatusCode());
        self::assertSame('This request has expired. Ask the member to send a new one.', new Crawler((string) $decide->getContent())->filter('[role=alert]')->text());
    }

    public function testARequestAnsweredAfterTheAgeOfConsentIsNoLongerNeeded(): void
    {
        $this->consents->consent->register(new MemberId(Consents::MEMBER), CalendarDate::fromString('2012-06-02'));
        $this->consents->clock->modify('2026-06-02 12:00:00');

        $response = $this->controller()->decide(new Request(request: ['features' => ['classifieds']]), $this->token);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame('The member has reached the age of consent: they now decide for themselves.', new Crawler((string) $response->getContent())->filter('[role=alert]')->text());
    }

    private function assertSealed(Response $response): void
    {
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    private function consentTo(string $feature): ConsentStatus
    {
        return $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature($feature));
    }

    /**
     * The paragraph that names the text the consent is given on.
     */
    private function notice(Pages $pages): Crawler
    {
        return new Crawler((string) $this->controller(pages: $pages)->open($this->token)->getContent())->filter('form > p')->first();
    }

    private function controller(FixedMembers $directory = new FixedMembers(), ?Pages $pages = null): ConfirmationController
    {
        return new ConfirmationController(
            $this->consents->consent,
            new FeatureCatalog(['messages' => 'Private messages', 'public-profile' => 'Public profile']),
            $directory,
            $pages ?? Web::pages(),
        );
    }
}
