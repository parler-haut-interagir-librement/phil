<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Application\FeatureCatalog;
use Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers;
use Phil\GuardianConsentBundle\Infrastructure\Http\FormGuard;
use Phil\GuardianConsentBundle\Infrastructure\Http\MemberController;
use Phil\GuardianConsentBundle\Infrastructure\Http\Pages;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use Phil\GuardianConsentBundle\Tests\Unit\Support\FixedMembers;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The member's two pages on the library and its Doctrine stores: the request sent to the holder of parental
 * authority, and the member's own choices once they reach the age of consent.
 */
#[CoversClass(MemberController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(FormGuard::class)]
final class MemberControllerTest extends TestCase
{
    private Consents $consents;

    private KeyedGuardianIdentifiers $guardians;

    private FormGuard $guard;

    protected function setUp(): void
    {
        $this->consents = new Consents()->registered();
        $this->guardians = new KeyedGuardianIdentifiers('a key of the guardians, long enough for the test');
        $this->guard = Web::guard();
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->controller(new FixedMembers(null))->requestForm(new Request());
    }

    public function testTheRequestPageShowsWhereEachFeatureStands(): void
    {
        $this->consents->consent->request(new MemberId(Consents::MEMBER), new Guardian($this->guardians->of('parent@example.org'), 'parent@example.org'), [new Feature('public-profile')], new NoticeVersion('2026-01'));

        $response = $this->controller()->requestForm(new Request());
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('Ask your parent’s consent', $page->filter('h1')->text());
        self::assertSame(['Not granted', 'Waiting for the answer'], $page->filter('fieldset span')->each(static fn (Crawler $status): string => $status->text()));
        self::assertSame(['Private messages', 'Public profile'], $page->filter('fieldset label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame([null, ''], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
        self::assertTrue($this->guard->isTrusted((string) $page->filter('input[name=_token]')->attr('value')));
        self::assertSame('https://example.org/privacy', $page->filter('form a')->attr('href'));
        self::assertCount(0, $page->filter('[role=status], [role=alert]'));
    }

    public function testTheRequestPageSaysTheRequestIsSent(): void
    {
        $page = new Crawler((string) $this->controller()->requestForm(new Request(['sent' => '1']))->getContent());

        self::assertSame('The request is sent. The parts of the site you asked for wait for the answer.', $page->filter('[role=status]')->text());
    }

    public function testTheRequestIsSentToTheAddressTyped(): void
    {
        $response = $this->controller()->request($this->post(['guardian_email' => '  parent@example.org ', 'features' => ['public-profile', 'messages']]));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/guardian-consent/request?sent=1', $response->getTargetUrl());

        $requests = $this->consents->requests->ofMember(new MemberId(Consents::MEMBER));
        self::assertCount(1, $requests);
        self::assertSame('parent@example.org', $requests[0]->guardian->email);
        self::assertTrue($this->guardians->of('parent@example.org')->equals($requests[0]->guardian->id));
        self::assertSame(['messages', 'public-profile'], array_map(static fn (Feature $feature): string => $feature->name, $requests[0]->features));
        self::assertSame('2026-01', $requests[0]->notice->value);
        self::assertCount(1, $this->consents->notifier->tokens);
    }

    public function testAFormWithoutItsTokenSendsNothing(): void
    {
        $response = $this->controller()->request(new Request(request: ['guardian_email' => 'parent@example.org', 'features' => ['messages'], '_token' => 'forged']));
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('This form has expired. Reload the page and try again.', $page->filter('[role=alert]')->text());
        self::assertSame('parent@example.org', $page->filter('input[name=guardian_email]')->attr('value'));
        self::assertSame([], $this->consents->notifier->tokens);
    }

    public function testARequestTheLibraryRefusesIsShownOnTheForm(): void
    {
        $response = $this->controller()->request($this->post(['guardian_email' => 'not an address', 'features' => ['public-profile', 7]]));
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringStartsWith('This request cannot be sent', $page->filter('[role=alert]')->text());
        self::assertSame('not an address', $page->filter('input[name=guardian_email]')->attr('value'));
        self::assertSame([null, ''], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testAFeatureTheSiteDoesNotOfferIsRefused(): void
    {
        $response = $this->controller()->request($this->post(['guardian_email' => 'parent@example.org', 'features' => ['classifieds']]));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame([], $this->consents->notifier->tokens);
    }

    public function testAMemberAboveTheAgeOfConsentNeedsNoRequest(): void
    {
        $response = $this->controller(new FixedMembers('member-2'))->request($this->post(['guardian_email' => 'parent@example.org', 'features' => ['messages']]));
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame('No consent is needed: you are not below the age of consent.', $page->filter('[role=alert]')->text());
        self::assertSame(['No consent needed', 'No consent needed'], $page->filter('fieldset span')->each(static fn (Crawler $status): string => $status->text()));
    }

    public function testTheMemberConfirmsTheirOwnChoices(): void
    {
        $this->consents->clock->modify('2028-03-10 12:00:00');

        $form = new Crawler((string) $this->controller()->handoverForm(new Request())->getContent());
        self::assertSame('Your own choices', $form->filter('h1')->text());
        self::assertSame(['Waiting for your choice', 'Waiting for your choice'], $form->filter('fieldset span')->each(static fn (Crawler $status): string => $status->text()));

        $response = $this->controller()->handOver($this->post(['features' => ['public-profile']]));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/guardian-consent/handover?saved=1', $response->getTargetUrl());
        self::assertSame(ConsentStatus::Refused, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('messages')));
        self::assertSame(ConsentStatus::Granted, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('public-profile')));

        $saved = new Crawler((string) $this->controller()->handoverForm(new Request(['saved' => '1']))->getContent());
        self::assertSame('Your choices are saved. You may change them at any time.', $saved->filter('[role=status]')->text());
        self::assertSame([null, ''], $saved->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testChoicesMadeOnAFormerTextAreAskedAgain(): void
    {
        $this->consents->clock->modify('2028-03-10 12:00:00');
        $form = new Crawler((string) $this->controller()->handoverForm(new Request())->getContent());
        self::assertSame('2026-01', $form->filter('input[name=notice]')->attr('value'));

        foreach (['2025-06', '', ['2026-01']] as $notice) {
            $response = $this->controller()->handOver($this->post(['features' => ['messages'], 'notice' => $notice]));
            $page = new Crawler((string) $response->getContent());

            self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
            self::assertSame('The text has changed since you opened this page. Read it, then save your choices again.', $page->filter('[role=alert]')->text());
            self::assertSame(['', null], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
            self::assertSame('2026-01', $page->filter('input[name=notice]')->attr('value'));
        }

        self::assertSame([], $this->consents->proofs->ofMember(new MemberId(Consents::MEMBER)));

        $saved = $this->controller()->handOver($this->post(['features' => ['messages'], 'notice' => '2026-01']));
        self::assertSame(Response::HTTP_SEE_OTHER, $saved->getStatusCode());
    }

    public function testTheChoicesWaitForTheAgeOfConsent(): void
    {
        $response = $this->controller()->handOver($this->post(['features' => ['messages']]));
        $page = new Crawler((string) $response->getContent());

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame('You have not reached the age of consent yet: your parent decides.', $page->filter('[role=alert]')->text());
        self::assertSame(['', null], $page->filter('input[type=checkbox]')->each(static fn (Crawler $box): ?string => $box->attr('checked')));
    }

    public function testChoicesTheLibraryRefusesAreShownOnTheForm(): void
    {
        $this->consents->clock->modify('2028-03-10 12:00:00');

        $response = $this->controller()->handOver($this->post(['features' => ['classifieds']]));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertStringStartsWith('These choices cannot be saved', new Crawler((string) $response->getContent())->filter('[role=alert]')->text());
    }

    public function testChoicesWithoutTheFormsTokenAreNotSaved(): void
    {
        $this->consents->clock->modify('2028-03-10 12:00:00');

        $response = $this->controller()->handOver(new Request(request: ['features' => ['messages'], '_token' => 'forged']));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('This form has expired. Reload the page and try again.', new Crawler((string) $response->getContent())->filter('[role=alert]')->text());
        self::assertSame(ConsentStatus::HandoverRequired, $this->consents->consent->status(new MemberId(Consents::MEMBER), new Feature('messages')));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): Request
    {
        return new Request(request: ['_token' => $this->guard->token(), ...$fields]);
    }

    private function controller(FixedMembers $members = new FixedMembers()): MemberController
    {
        return new MemberController(
            $this->consents->consent,
            new FeatureCatalog(['messages' => 'Private messages', 'public-profile' => 'Public profile']),
            new NoticeVersion('2026-01'),
            $members,
            $this->guardians,
            $this->guard,
            Web::pages(),
            Web::urls(),
        );
    }
}
