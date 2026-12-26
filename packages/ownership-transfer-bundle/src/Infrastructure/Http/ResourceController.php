<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Http;

use Phil\OwnershipTransfer\Contract\OwnerRegistryInterface;
use Phil\OwnershipTransfer\Contract\TransferPolicyInterface;
use Phil\OwnershipTransfer\Exception\InvalidTransfer;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransferBundle\Application\Contract\MemberDirectoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The page of one resource for its owner: the offer waiting on it, its history, and the form that offers it to another
 * member with the role the owner keeps; and, for an administrator the policy names, the form that moves it without an
 * offer, with a reason.
 *
 * Both forms, and the pages that show them, sit behind Symfony's sudo mode: a member whose sign-in is older than the
 * firewall allows proves it again, and comes back to the page, its request being a `GET`. A resource the member does not
 * own is refused as Symfony Security refuses: the page never tells who owns it.
 */
final readonly class ResourceController
{
    public const string SHOW = 'phil_ownership_transfer_resource';

    public const string OFFER = 'phil_ownership_transfer_offer';

    public const string FORCE_FORM = 'phil_ownership_transfer_force_form';

    public const string FORCE = 'phil_ownership_transfer_force';

    /**
     * @param list<string> $keptRoles the roles the forms let a former owner keep, in the order they are listed
     */
    public function __construct(
        private OwnershipTransfers $transfers,
        private OwnerRegistryInterface $owners,
        private TransferPolicyInterface $policy,
        private MemberDirectoryInterface $members,
        private Access $access,
        private TransferGuard $guard,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
        private array $keptRoles,
    ) {
    }

    public function show(string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $this->access->confirmIdentity();

        return $this->page($resource, $this->owner($resource), null);
    }

    public function offer(Request $request, string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $this->access->confirmIdentity();
        $owner = $this->owner($resource);
        $recipient = $this->members->find($request->request->getString('recipient'));
        $refusal = $this->refusal($request, $recipient, $owner);

        if ($refusal instanceof Refusal || null === $recipient) {
            return $this->page($resource, $owner, $refusal);
        }

        try {
            $this->transfers->offer($resource, $owner, $recipient, $this->role($request));
        } catch (OwnershipTransferExceptionInterface $ownershipTransferException) {
            return $this->page($resource, $owner, Refusal::of($ownershipTransferException));
        }

        return new RedirectResponse($this->urls->generate(self::SHOW, ['type' => $resource->type, 'id' => $resource->id]), Response::HTTP_SEE_OTHER);
    }

    public function forceForm(string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $this->access->confirmIdentity();

        return $this->forcePage($resource, $this->administrator($resource), null);
    }

    public function force(Request $request, string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $this->access->confirmIdentity();
        $administrator = $this->administrator($resource);
        $recipient = $this->members->find($request->request->getString('recipient'));
        $refusal = $this->refusal($request, $recipient, $this->owners->ownerOf($resource));

        if ($refusal instanceof Refusal || null === $recipient) {
            return $this->forcePage($resource, $administrator, $refusal);
        }

        try {
            $transfer = $this->transfers->force($resource, $administrator, $recipient, $request->request->getString('reason'), $this->role($request));
        } catch (OwnershipTransferExceptionInterface $ownershipTransferException) {
            return $this->forcePage($resource, $administrator, Refusal::of($ownershipTransferException));
        }

        return new RedirectResponse($this->urls->generate(OfferController::SHOW, ['transfer' => $transfer->id]), Response::HTTP_SEE_OTHER);
    }

    /**
     * @throws NotFoundHttpException when the path names no resource the library takes
     */
    private function resource(string $type, string $id): ResourceRef
    {
        try {
            return new ResourceRef($type, $id);
        } catch (InvalidTransfer) {
            throw new NotFoundHttpException();
        }
    }

    private function role(Request $request): ?string
    {
        $role = $request->request->getString('kept_role');

        return '' === $role ? null : $role;
    }

    /**
     * The member signed in, when they own the resource.
     *
     * @throws AccessDeniedException otherwise
     */
    private function owner(ResourceRef $resource): string
    {
        $member = $this->access->member();

        if ($member !== $this->owners->ownerOf($resource)) {
            throw new AccessDeniedException();
        }

        return $member;
    }

    /**
     * The member signed in, when the policy lets them force a transfer of the resource.
     *
     * @throws AccessDeniedException otherwise
     */
    private function administrator(ResourceRef $resource): string
    {
        $member = $this->access->member();

        if (!$this->policy->mayForce($member, $resource)) {
            throw new AccessDeniedException();
        }

        return $member;
    }

    /**
     * Why the form is refused before the library is asked: a token not the bundle's, a recipient the directory does not
     * know, or the owner naming themselves.
     */
    private function refusal(Request $request, ?string $recipient, ?string $owner): ?Refusal
    {
        return match (true) {
            !$this->guard->isTrusted($request->request->getString('_token')) => Refusal::untrusted(),
            null === $recipient => Refusal::unknownRecipient(),
            $owner === $recipient => Refusal::toSelf(),
            default => null,
        };
    }

    private function page(ResourceRef $resource, string $owner, ?Refusal $refusal): Response
    {
        $pending = $this->transfers->pendingFor($resource);

        return $this->pages->render('resource', [
            'resource' => $resource,
            // An offer a former owner left waiting is not theirs to cancel, and their own offer replaces it.
            'pending' => $owner === $pending?->from ? $pending : null,
            'history' => $this->transfers->historyOf($resource),
            'kept_roles' => $this->keptRoles,
            'can_force' => $this->policy->mayForce($owner, $resource),
            'refusal' => $refusal,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }

    private function forcePage(ResourceRef $resource, string $administrator, ?Refusal $refusal): Response
    {
        return $this->pages->render('force', [
            'resource' => $resource,
            'owner' => $this->owners->ownerOf($resource),
            'administrator' => $administrator,
            'kept_roles' => $this->keptRoles,
            'refusal' => $refusal,
            'token' => $this->guard->token(),
        ], $refusal->status ?? Response::HTTP_OK);
    }
}
