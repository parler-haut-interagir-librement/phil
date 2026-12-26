<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Http;

use Override;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Access;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Pages;
use Phil\OwnershipTransferBundle\Infrastructure\Http\Refusal;
use Phil\OwnershipTransferBundle\Infrastructure\Http\ResourceController;
use Phil\OwnershipTransferBundle\Infrastructure\Http\TransferGuard;
use Phil\OwnershipTransferBundle\Infrastructure\Security\TokenMemberDirectory;
use Phil\OwnershipTransferBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(ResourceController::class)]
#[CoversClass(Pages::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(TransferGuard::class)]
#[CoversClass(Access::class)]
#[CoversClass(TokenMemberDirectory::class)]
final class ResourceControllerTest extends TestCase
{
    private Site $site;

    private ResourceRef $page;

    #[Override]
    protected function setUp(): void
    {
        $this->site = new Site();
        $this->page = $this->site->own('page', 'p1', 'ada');
        $this->site->signIn('ada');
    }

    public function testTheOwnerSeesTheOfferForm(): void
    {
        $response = $this->site->resources->show('page', 'p1');
        $html = (string) $response->getContent();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringContainsString('<title>Hand over page:p1</title>', $html);
        self::assertStringContainsString('action="/transfers/resource/page/p1"', $html);
        self::assertStringContainsString('<option value="editor">Editor</option>', $html);
        self::assertStringContainsString('<option value="viewer">Viewer</option>', $html);
        self::assertStringContainsString('This resource never changed hands.', $html);
        self::assertStringNotContainsString('/force"', $html);
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testAnAdministratorWhoOwnsItSeesTheWayToForce(): void
    {
        $this->site->own('page', 'p2', 'admin-1');
        $this->site->signIn('admin-1');

        self::assertStringContainsString('href="/transfers/resource/page/p2/force"', (string) $this->site->resources->show('page', 'p2')->getContent());
    }

    public function testAStaleSignInIsSentToProveItself(): void
    {
        $this->site->security->granted = [];

        foreach ([
            fn (): Response => $this->site->resources->show('page', 'p1'),
            fn (): Response => $this->site->resources->offer($this->site->post(['recipient' => 'bob']), 'page', 'p1'),
            fn (): Response => $this->site->resources->forceForm('page', 'p1'),
            fn (): Response => $this->site->resources->force($this->site->post(['recipient' => 'bob', 'reason' => 'Asked.']), 'page', 'p1'),
        ] as $page) {
            try {
                $page();
                self::fail('A stale sign-in got through.');
            } catch (AccessDeniedException $exception) {
                self::assertSame(['IS_AUTHENTICATED_RECENTLY'], $exception->getAttributes());
                self::assertSame('IS_AUTHENTICATED_RECENTLY', $exception->getAccessDecision()?->votes[0]->reAuthenticationAttribute);
            }
        }

        self::assertNull($this->site->transfers->pendingFor($this->page));
        self::assertSame('ada', $this->site->owners->ownerOf($this->page));
    }

    public function testAVisitorIsSentToSignIn(): void
    {
        $this->site->signIn(null);

        $this->expectException(AccessDeniedException::class);

        $this->site->resources->show('page', 'p1');
    }

    public function testAResourceOfAnotherIsRefused(): void
    {
        $this->site->signIn('bob');

        $this->expectException(AccessDeniedException::class);

        $this->site->resources->show('page', 'p1');
    }

    public function testAPathNoResourceCanHaveIsNotFound(): void
    {
        foreach ([['Page', 'p1'], ['page', 'a@b']] as [$type, $id]) {
            try {
                $this->site->resources->show($type, $id);
                self::fail($type.':'.$id.' was found.');
            } catch (NotFoundHttpException) {
                self::assertSame([], $this->site->security->asked);
            }
        }
    }

    public function testTheOwnerOffersTheResource(): void
    {
        $response = $this->site->resources->offer($this->site->post(['recipient' => ' bob ', 'kept_role' => 'viewer']), 'page', 'p1');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());
        self::assertSame('/transfers/resource/page/p1', $response->getTargetUrl());

        $offer = $this->site->transfers->pendingFor($this->page);

        self::assertNotNull($offer);
        self::assertSame(['ada', 'bob', 'viewer'], [$offer->from, $offer->to, $offer->keptRole]);
        self::assertSame(['IS_AUTHENTICATED_RECENTLY'], $this->site->security->asked);

        $html = (string) $this->site->resources->show('page', 'p1')->getContent();

        self::assertStringContainsString('Offered to bob until 2026-06-08 10:00.', $html);
        self::assertStringContainsString('action="/transfers/offer/'.$offer->id.'/cancel"', $html);
        self::assertStringNotContainsString('name="recipient"', $html);
        self::assertStringContainsString('Waiting for an answer', $html);
    }

    public function testAnOfferWithoutARoleKeepsNone(): void
    {
        $this->site->resources->offer($this->site->post(['recipient' => 'bob', 'kept_role' => '']), 'page', 'p1');

        self::assertNull($this->site->transfers->pendingFor($this->page)?->keptRole);
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string, int, string}>
     */
    public static function refusedOffers(): iterable
    {
        yield 'a form from elsewhere' => [['recipient' => 'bob'], 'forged', Response::HTTP_FORBIDDEN, 'This form expired. Reload the page and send it again.'];
        yield 'nobody named' => [['recipient' => '  '], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'No member goes by that name.'];
        yield 'the owner itself' => [['recipient' => 'ada'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'This member already owns this resource.'];
        yield 'a role the policy refuses' => [['recipient' => 'bob', 'kept_role' => 'owner'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Check the member, the role and the reason, then send the form again.'];
        yield 'an email address' => [['recipient' => 'bob@example.com'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Check the member, the role and the reason'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusedOffers')]
    public function testARefusedOfferSaysWhyAndChangesNothing(array $fields, ?string $token, int $status, string $message): void
    {
        $response = $this->site->resources->offer($this->site->post($fields, $token), 'page', 'p1');
        $html = (string) $response->getContent();

        self::assertSame($status, $response->getStatusCode());
        self::assertStringContainsString('role="alert">'.$message, $html);
        self::assertStringContainsString('name="recipient"', $html);
        self::assertNull($this->site->transfers->pendingFor($this->page));
    }

    public function testASecondOfferIsRefusedWhileTheFirstWaits(): void
    {
        $this->site->transfers->offer($this->page, 'ada', 'bob');

        $response = $this->site->resources->offer($this->site->post(['recipient' => 'carol']), 'page', 'p1');

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString('This resource is already offered to someone. Cancel that offer first.', (string) $response->getContent());
        self::assertSame('bob', $this->site->transfers->pendingFor($this->page)?->to);
    }

    public function testTheOfferOfAFormerOwnerDoesNotHoldTheNewOneBack(): void
    {
        $this->site->transfers->offer($this->page, 'ada', 'bob');
        $this->site->own('page', 'p1', 'carol');
        $this->site->signIn('carol');

        $html = (string) $this->site->resources->show('page', 'p1')->getContent();

        self::assertStringContainsString('name="recipient"', $html);
        self::assertStringNotContainsString('/cancel"', $html);

        $this->site->resources->offer($this->site->post(['recipient' => 'dan']), 'page', 'p1');

        self::assertSame('dan', $this->site->transfers->pendingFor($this->page)?->to);
    }

    public function testTheHistoryListsEveryTransfer(): void
    {
        $first = $this->site->transfers->offer($this->page, 'ada', 'bob');
        $this->site->transfers->decline($first->id, 'bob');

        $html = (string) $this->site->resources->show('page', 'p1')->getContent();

        self::assertStringContainsString('ada to bob', $html);
        self::assertStringContainsString('Declined', $html);
        self::assertStringContainsString('<time datetime="2026-06-01T10:00:00+00:00">2026-06-01 10:00</time>', $html);
        self::assertStringNotContainsString('This resource never changed hands.', $html);
    }

    public function testOnlyAnAdministratorSeesTheForceForm(): void
    {
        $this->expectException(AccessDeniedException::class);

        $this->site->resources->forceForm('page', 'p1');
    }

    public function testOnlyAnAdministratorForces(): void
    {
        try {
            $this->site->resources->force($this->site->post(['recipient' => 'bob', 'reason' => 'Asked.']), 'page', 'p1');
            self::fail('The owner forced a transfer.');
        } catch (AccessDeniedException) {
            self::assertSame('ada', $this->site->owners->ownerOf($this->page));
        }
    }

    public function testTheAdministratorSeesTheForceForm(): void
    {
        $this->site->signIn('admin-1');

        $html = (string) $this->site->resources->forceForm('page', 'p1')->getContent();

        self::assertStringContainsString('<title>Move page:p1 without an offer</title>', $html);
        self::assertStringContainsString('Its owner is ada.', $html);
        self::assertStringContainsString('action="/transfers/resource/page/p1/force"', $html);
        self::assertStringContainsString('name="reason" required maxlength="500" aria-describedby="phil-ownership-transfer-reason-help"', $html);
        self::assertStringContainsString('<p id="phil-ownership-transfer-reason-help">The new owner reads it', $html);
        self::assertStringContainsString('It has no owner.', (string) $this->site->resources->forceForm('group', 'g1')->getContent());
    }

    public function testTheAdministratorForcesWithAReason(): void
    {
        $this->site->transfers->offer($this->page, 'ada', 'bob');
        $this->site->signIn('admin-1');

        $response = $this->site->resources->force($this->site->post(['recipient' => 'carol', 'reason' => "Asked by the group.\r\nTwice.", 'kept_role' => 'editor']), 'page', 'p1');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(Response::HTTP_SEE_OTHER, $response->getStatusCode());

        $history = $this->site->transfers->historyOf($this->page);

        self::assertSame([Status::Cancelled, Status::Forced], array_map(static fn (Transfer $transfer): Status => $transfer->status, $history));
        self::assertSame('/transfers/offer/'.$history[1]->id, $response->getTargetUrl());
        self::assertSame(['carol', "Asked by the group.\nTwice.", 'admin-1'], [$history[1]->to, $history[1]->reason, $history[1]->settledBy]);
        self::assertSame('carol', $this->site->owners->ownerOf($this->page));
        self::assertSame('editor', $this->site->owners->roleOf($this->page, 'ada'));
    }

    public function testAResourceWithoutAnOwnerIsGiven(): void
    {
        $this->site->signIn('admin-1');

        $this->site->resources->force($this->site->post(['recipient' => 'carol', 'reason' => 'Orphaned.', 'kept_role' => '']), 'group', 'g1');

        self::assertSame('carol', $this->site->owners->ownerOf(new ResourceRef('group', 'g1')));
    }

    /**
     * @return iterable<string, array{array<string, string>, ?string, int, string}>
     */
    public static function refusedForces(): iterable
    {
        yield 'a form from elsewhere' => [['recipient' => 'bob', 'reason' => 'Asked.'], 'forged', Response::HTTP_FORBIDDEN, 'This form expired.'];
        yield 'nobody named' => [['recipient' => '', 'reason' => 'Asked.'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'No member goes by that name.'];
        yield 'the owner already' => [['recipient' => 'ada', 'reason' => 'Asked.'], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'This member already owns this resource.'];
        yield 'no reason' => [['recipient' => 'bob', 'reason' => '   '], null, Response::HTTP_UNPROCESSABLE_ENTITY, 'Check the member, the role and the reason'];
    }

    /**
     * @param array<string, string> $fields
     */
    #[DataProvider('refusedForces')]
    public function testARefusedForceSaysWhyAndChangesNothing(array $fields, ?string $token, int $status, string $message): void
    {
        $this->site->signIn('admin-1');

        $response = $this->site->resources->force($this->site->post($fields, $token), 'page', 'p1');

        self::assertSame($status, $response->getStatusCode());
        self::assertStringContainsString('role="alert">'.$message, (string) $response->getContent());
        self::assertStringContainsString('name="reason"', (string) $response->getContent());
        self::assertSame('ada', $this->site->owners->ownerOf($this->page));
        self::assertSame([], $this->site->transfers->historyOf($this->page));
    }
}
