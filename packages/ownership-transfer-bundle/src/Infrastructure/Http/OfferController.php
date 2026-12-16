<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Phil\OwnershipTransfer\Exception\InvalidTransfer;
use Phil\OwnershipTransfer\Exception\NotAllowed;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\Transfer;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The offers of the member signed in, plain forms that work without JavaScript: those waiting for their answer and those
 * they made, and one offer to accept, decline or, for its author alone, cancel. An offer the member neither made nor
 * received answers 404, as one that does not exist: the page never tells who offers what to whom.
 */
final readonly class OfferController
{
    public const string INDEX = 'phil_ownership_transfer_index';

    public const string SHOW = 'phil_ownership_transfer_show';

    public const string ACCEPT = 'phil_ownership_transfer_accept';

    public const string DECLINE = 'phil_ownership_transfer_decline';

    public const string CANCEL = 'phil_ownership_transfer_cancel';

    public function __construct(
        private OwnershipTransfers $transfers,
        private Access $access,
        private TransferGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function index(): Response
    {
        $member = $this->access->member();

        return $this->pages->render('index', [
            'offers_to' => $this->transfers->offersTo($member),
            'offers_from' => $this->transfers->offersFrom($member),
        ]);
    }

    public function show(string $transfer): Response
    {
        $member = $this->access->member();

        return $this->page($this->involving($transfer, $member), $member, null);
    }

    public function accept(Request $request, string $transfer): Response
    {
        return $this->answer($request, $transfer, $this->transfers->accept(...));
    }

    public function decline(Request $request, string $transfer): Response
    {
        return $this->answer($request, $transfer, $this->transfers->decline(...));
    }

    public function cancel(Request $request, string $transfer): Response
    {
        return $this->answer($request, $transfer, $this->transfers->cancel(...));
    }

    /**
     * @param callable(string, string): Transfer $answer the library's accept, decline or cancel
     */
    private function answer(Request $request, string $transfer, callable $answer): Response
    {
        $member = $this->access->member();
        $found = $this->involving($transfer, $member);

        if (!$this->guard->isTrusted($request->request->getString('_token'))) {
            return $this->page($found, $member, Refusal::untrusted());
        }

        try {
            $answer($found->id, $member);
        } catch (NotAllowed) {
            // The recipient tried to cancel, or the author to accept: the page offers neither.
            throw new NotFoundHttpException();
        } catch (OwnershipTransferExceptionInterface $exception) {
            return $this->page($this->transfers->find($found->id) ?? $found, $member, Refusal::of($exception));
        }

        return new RedirectResponse($this->urls->generate(self::SHOW, ['transfer' => $found->id]), Response::HTTP_SEE_OTHER);
    }

    /**
     * The transfer, when the member gave, received or settled it.
     *
     * @throws NotFoundHttpException otherwise, or when the identifier names no transfer
     */
    private function involving(string $transfer, string $member): Transfer
    {
        try {
            $found = $this->transfers->find($transfer);
        } catch (InvalidTransfer) {
            $found = null;
        }

        if (!$found instanceof Transfer || !$found->involves($member)) {
            throw new NotFoundHttpException();
        }

        return $found;
    }

    private function page(Transfer $transfer, string $member, ?Refusal $refusal): Response
    {
        return $this->pages->render('offer', [
            'transfer' => $transfer,
            'pending' => $this->transfers->pendingFor($transfer->resource)?->id === $transfer->id,
            'is_recipient' => $member === $transfer->to,
            'is_author' => $member === $transfer->from,
            'refusal' => $refusal,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }
}
