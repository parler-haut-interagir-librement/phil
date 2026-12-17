<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\Exception\SharingRefused;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinks;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The page that manages the links of a resource: each link with its state and its visits, the form that creates one,
 * and the button that revokes one. Who may manage the links of a resource is the application's voter, asked for the
 * attribute `PHIL_SHARE_LINKS_MANAGE` on the SharedResource.
 *
 * The token of a new link is shown once, on the answer to the form, and kept nowhere.
 */
final readonly class ManageController
{
    public const string INDEX = 'phil_share_links_manage';

    public const string CREATE = 'phil_share_links_manage_create';

    public const string REVOKE = 'phil_share_links_manage_revoke';

    public const string ATTRIBUTE = 'PHIL_SHARE_LINKS_MANAGE';

    public const string TOKEN_ID = 'phil_share_links_manage';

    public function __construct(
        private ShareLinks $links,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokenStorage,
        private CsrfTokenManagerInterface $csrf,
        private Pages $pages,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
    ) {
    }

    public function index(string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $this->actor($resource);

        return $this->page($resource);
    }

    public function create(Request $request, string $type, string $id): Response
    {
        $resource = $this->resource($type, $id);
        $actor = $this->actor($resource);
        $form = $request->request;

        if (!$this->isTrusted($request)) {
            return $this->page($resource, 'share.manage.stale', Response::HTTP_FORBIDDEN);
        }

        try {
            $prefix = LinkAddress::prefix(trim($form->getString('prefix')));
            $neverExpires = $form->getBoolean('never_expires');
            $threshold = trim($form->getString('alert_threshold'));
            $password = $form->getString('password');
            $issued = $this->links->create(
                sodium_bin2hex(random_bytes(16)),
                trim($form->getString('label')),
                $resource,
                $actor,
                $this->clock->now(),
                $neverExpires ? null : $this->expiry($form->getString('expires_on')),
                $neverExpires,
                '' === $password ? null : $password,
                $form->getBoolean('include_descendants'),
                '' === $threshold ? null : $this->threshold($threshold),
            );
            $address = LinkAddress::of($issued->token, $prefix);
        } catch (InvalidShareLink) {
            return $this->page($resource, 'share.manage.invalid', Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (SharingRefused) {
            return $this->page($resource, 'share.manage.disabled', Response::HTTP_CONFLICT);
        }

        return $this->pages->render('manage/created.html.twig', [
            'resource' => $resource,
            'link' => $issued->link,
            'url' => $this->urls->generate(ShareController::OPEN, ['address' => $address], UrlGeneratorInterface::ABSOLUTE_URL),
        ], Response::HTTP_CREATED);
    }

    public function revoke(Request $request, string $type, string $id, string $link): Response
    {
        $resource = $this->resource($type, $id);
        $actor = $this->actor($resource);

        if (!$this->isTrusted($request)) {
            return $this->page($resource, 'share.manage.stale', Response::HTTP_FORBIDDEN);
        }

        if (!array_any($this->links->linksFor($resource), static fn (ShareLink $candidate): bool => $candidate->id === $link)) {
            throw new NotFoundHttpException('The resource has no such link.');
        }

        $this->links->revoke($link, $actor, $this->clock->now());

        return new RedirectResponse($this->urls->generate(self::INDEX, ['type' => $type, 'id' => $id]), Response::HTTP_SEE_OTHER);
    }

    private function page(SharedResource $resource, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        $now = $this->clock->now();
        $rows = array_map(fn (ShareLink $link): array => [
            'link' => $link,
            'status' => $link->status($now)->name,
            'visits' => $this->links->visits($link->id),
        ], $this->links->linksFor($resource));

        return $this->pages->render('manage/index.html.twig', [
            'resource' => $resource,
            'rows' => $rows,
            'error' => $error,
            'csrf_token' => $this->csrf->getToken(self::TOKEN_ID)->getValue(),
        ], $status);
    }

    private function resource(string $type, string $id): SharedResource
    {
        try {
            return new SharedResource($type, $id);
        } catch (InvalidShareLink $invalidShareLink) {
            throw new NotFoundHttpException('No resource has this type and identifier.', $invalidShareLink);
        }
    }

    /**
     * @return string the user who manages the links, named by their identifier
     *
     * @throws AccessDeniedException when the application's voter refuses, or nobody is signed in
     */
    private function actor(SharedResource $resource): string
    {
        $user = $this->tokenStorage->getToken()?->getUserIdentifier() ?? '';
        if ('' === $user || !$this->authorization->isGranted(self::ATTRIBUTE, $resource)) {
            throw new AccessDeniedException('The links of this resource are not yours to manage.');
        }

        return $user;
    }

    private function isTrusted(Request $request): bool
    {
        $token = $request->request->getString('_token');

        return '' !== $token && $this->csrf->isTokenValid(new CsrfToken(self::TOKEN_ID, $token));
    }

    /**
     * A date from the form ends the link at the end of that day, in the application's time zone; none gives the
     * default lifetime.
     */
    private function expiry(string $day): ?DateTimeImmutable
    {
        if ('' === $day) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone(date_default_timezone_get()));
        if (false === $date || $date->format('Y-m-d') !== $day) {
            throw InvalidShareLink::because('an expiry is a date of the form YYYY-MM-DD');
        }

        return $date->modify('+1 day');
    }

    private function threshold(string $value): int
    {
        if (1 !== preg_match('/\A[1-9][0-9]{0,8}\z/', $value)) {
            throw InvalidShareLink::because('an alert threshold is a whole number from 1');
        }

        return (int) $value;
    }
}
