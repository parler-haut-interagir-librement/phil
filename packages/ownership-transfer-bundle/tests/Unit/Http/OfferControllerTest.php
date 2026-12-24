<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Http;

use Override;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\OfferController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Refusal;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\OwnershipTransferBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(OfferController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(TransferGuard::class)]
#[CoversClass(Access::class)]
#[CoversClass(TokenMemberDirectory::class)]
final class OfferControllerTest extends TestCase
{
    private Site $site;

    private Transfer $offer;

    #[Override]
    protected function setUp(): void
    {
        $this->site = new Site();
        $page = $this->site->own('page', 'p1', 'ada');
        $this->offer = $this->site->transfers->offer($page, 'ada', 'bob', 'editor');
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->site->offers->index();
    }

    public function testTheOffersToAndFromTheMember(): void
    {
        $this->site->transfers->offer($this->site->own('course', 'c1', 'bob'), 'bob', 'ada');
        $this->site->signIn('bob');

        $response = $this->site->offers->index();
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<title>Ownership offers</title>', $html);
        self::assertStringContainsString('<a href="/transfers/offer/'.$this->offer->id.'">page:p1</a>', $html);
        self::assertStringContainsString('from ada, until 2026-06-08 10:00', $html);
        self::assertStringContainsString('course:c1', $html);
        self::assertStringContainsString('to ada, until 2026-06-08 10:00', $html);
        self::assertStringNotContainsString('Nobody is offering you anything.', $html);
    }

    public function testNoOffersSaySo(): void
    {
        $this->site->signIn('carol');
        $html = (string) $this->site->offers->index()->getContent();

        self::assertStringContainsString('Nobody is offering you anything.', $html);
        self::assertStringContainsString('None of your offers is waiting.', $html);
        self::assertStringContainsString('<html lang="en">', $html);
    }

    public function testTheRecipientSeesTheOfferAndItsButtons(): void
    {
        $this->site->signIn('bob');

        $response = $this->site->offers->show($this->offer->id);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('Ownership of page:p1', $html);
        self::assertStringContainsString('Waiting for an answer', $html);
        self::assertStringContainsString('<dd>Editor</dd>', $html);
        self::assertStringContainsString('2026-06-08T10:00:00+00:00', $html);
        self::assertStringContainsString('action="/transfers/offer/'.$this->offer->id.'/accept"', $html);
        self::assertStringContainsString('action="/transfers/offer/'.$this->offer->id.'/decline"', $html);
        self::assertStringNotContainsString('/cancel"', $html);
        self::assertMatchesRegularExpression('/<input type="hidden" name="_token" value="[^"]+">/', $html);
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testTheAuthorSeesTheCancelButtonOnly(): void
    {
        $this->site->signIn('ada');
        $html = (string) $this->site->offers->show($this->offer->id)->getContent();

        self::assertStringContainsString('action="/transfers/offer/'.$this->offer->id.'/cancel"', $html);
        self::assertStringNotContainsString('/accept"', $html);
        self::assertStringNotContainsString('/decline"', $html);
    }

    public function testAnOfferOfOthersIsNotFound(): void
    {
        $this->site->signIn('carol');

        $this->expectException(NotFoundHttpException::class);

        $this->site->offers->show($this->offer->id);
    }

    #[DoesNotPerformAssertions]
    public function testAMalformedOrUnknownIdentifierIsNotFound(): void
    {
        $this->site->signIn('bob');

        foreach (['not-a-ulid', '01JD5Z0000000000000000000A'] as $identifier) {
            try {
                $this->site->offers->show($identifier);
                self::fail($identifier.' was found.');
            } catch (NotFoundHttpException) {
            }
        }
    }

    public function testTheRecipientAccepts(): void
    {
        $this->site->signIn('bob');

        $response = $this->site->offers->accept($this->site->post(), $this->offer->id);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/transfers/offer/'.$this->offer->id, $response->getTargetUrl());
        self::assertSame('bob', $this->site->owners->ownerOf($this->offer->resource));
        self::assertSame('editor', $this->site->owners->roleOf($this->offer->resource, 'ada'));

        $html = (string) $this->site->offers->show($this->offer->id)->getContent();

        self::assertStringContainsString('Accepted', $html);
        self::assertStringNotContainsString('<form', $html);
        self::assertStringNotContainsString('Answer before', $html);
    }

    public function testTheRecipientDeclines(): void
    {
        $this->site->signIn('bob');

        $response = $this->site->offers->decline($this->site->post(), $this->offer->id);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(Status::Declined, $this->site->transfers->find($this->offer->id)?->status);
        self::assertSame('ada', $this->site->owners->ownerOf($this->offer->resource));
    }

    public function testTheAuthorCancels(): void
    {
        $this->site->signIn('ada');

        $response = $this->site->offers->cancel($this->site->post(), $this->offer->id);

        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame(Status::Cancelled, $this->site->transfers->find($this->offer->id)?->status);
    }

    public function testOnlyTheAuthorCancelsAndOnlyTheRecipientAnswers(): void
    {
        $offers = $this->site->offers;

        foreach ([['bob', 'cancel', $offers->cancel(...)], ['ada', 'accept', $offers->accept(...)], ['ada', 'decline', $offers->decline(...)]] as [$member, $action, $answer]) {
            $this->site->signIn($member);

            try {
                $answer($this->site->post(), $this->offer->id);
                self::fail($member.' could '.$action.'.');
            } catch (NotFoundHttpException) {
                self::assertSame(Status::Pending, $this->site->transfers->find($this->offer->id)?->status);
            }
        }
    }

    public function testAFormFromElsewhereChangesNothing(): void
    {
        $this->site->signIn('bob');

        $response = $this->site->offers->accept($this->site->post([], 'forged'), $this->offer->id);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertStringContainsString('<p data-slot="alert" class="isWarning" role="alert">This form expired. Reload the page and send it again.</p>', (string) $response->getContent());
        self::assertSame('ada', $this->site->owners->ownerOf($this->offer->resource));
        self::assertSame(Status::Pending, $this->site->transfers->find($this->offer->id)?->status);
    }

    public function testAnOfferThatNoLongerWaitsSaysSoWithItsNewStatus(): void
    {
        $this->site->signIn('bob');
        $this->site->clock->modify('+8 days');

        $response = $this->site->offers->accept($this->site->post(), $this->offer->id);
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('This offer no longer waits for an answer.', $html);
        self::assertStringContainsString('Expired', $html);
        self::assertStringNotContainsString('/accept"', $html);
    }

    public function testAnOfferRemovedMeanwhileStillShowsWhatWasRead(): void
    {
        $this->site->signIn('bob');
        $request = $this->site->post();
        $this->site->transfers->forgetResource($this->offer->resource);

        $this->expectException(NotFoundHttpException::class);

        $this->site->offers->accept($request, $this->offer->id);
    }

    public function testAForcedTransferShowsItsReasonToItsRecipient(): void
    {
        $forced = $this->site->transfers->force($this->offer->resource, 'admin-1', 'carol', 'Asked by the group.');
        $this->site->signIn('carol');

        $html = (string) $this->site->offers->show($forced->id)->getContent();

        self::assertStringContainsString('Moved by an administrator', $html);
        self::assertStringContainsString('Reason given by the administrator', $html);
        self::assertStringContainsString('Asked by the group.', $html);
        self::assertStringContainsString('<dd>None</dd>', $html);
    }

    public function testAForgottenMemberShowsAsNobody(): void
    {
        $this->site->transfers->forgetMember('ada');
        $this->site->signIn('bob');

        self::assertStringContainsString('<dd>nobody</dd>', (string) $this->site->offers->show($this->offer->id)->getContent());
    }

    public function testThePagesSpeakTheLanguageOfTheTranslator(): void
    {
        $site = new Site('fr');
        $site->signIn('ada');

        self::assertStringContainsString('Offres de propriété', (string) $site->offers->index()->getContent());
    }
}
