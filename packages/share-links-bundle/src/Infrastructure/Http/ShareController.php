<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use DateTimeZone;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\Refusal;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinks\Visitor;
use Phil\ShareLinksBundle\Application\Port\SharedPages;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Opens a link for its visitor: the resource it names, or one below it when it covers its descendants, shown by the
 * application's SharedPages; otherwise the page that says why not, or the form of its password.
 *
 * A password is sent by POST, counted against the rate limiter by link and address, then kept in a sealed cookie and
 * answered by a 303 to the same address, whose GET counts the visit. The form carries no CSRF token: the token of the
 * link already is a secret, and with `Referrer-Policy: no-referrer` a browser sends `Origin: null`, which a stateless
 * check would refuse.
 */
final readonly class ShareController
{
    public const string OPEN = 'phil_share_links_open';

    public const string OPEN_DESCENDANT = 'phil_share_links_open_descendant';

    public function __construct(
        private ShareLinks $links,
        private ShareLinkStore $store,
        private TokenHasher $tokens,
        private SharedPages $pages,
        private Pages $templates,
        private PasswordCookie $cookie,
        private RateLimiterFactoryInterface $passwordAttempts,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
    ) {
    }

    public function open(Request $request, string $address, ?string $type = null, ?string $id = null): Response
    {
        $token = LinkAddress::tokenOf($address);
        $link = $this->store->findByTokenHash($this->tokens->hash($token));
        if (!$link instanceof ShareLink) {
            return $this->refused(Refusal::UnknownLink);
        }

        try {
            $requested = null === $type ? $link->resource : new SharedResource($type, $id ?? '');
        } catch (InvalidShareLink) {
            return $this->refused(Refusal::OutsideScope);
        }

        $here = null === $type
            ? $this->urls->generate(self::OPEN, ['address' => $address])
            : $this->urls->generate(self::OPEN_DESCENDANT, ['address' => $address, 'type' => $type, 'id' => $id]);

        if ($request->isMethod('POST')) {
            return $this->unlock($request, $link, $token, $requested, $address, $here);
        }

        $visitor = $request->isMethod('HEAD') ? null : new Visitor($request->getClientIp() ?? '', $request->headers->get('User-Agent') ?? '');
        $opening = $this->links->open($token, $requested, $this->clock->now(), $this->cookie->open($request, $link), $visitor);

        if ($opening->refusal instanceof Refusal) {
            return $this->refused($opening->refusal, $here);
        }

        return $this->pages->show($request, $opening->link ?? $link, $requested, $address);
    }

    private function unlock(Request $request, ShareLink $link, string $token, SharedResource $requested, string $address, string $here): Response
    {
        $limit = $this->passwordAttempts->create(\sprintf('%s %s', $link->id, $request->getClientIp() ?? ''))->consume();
        if (!$limit->isAccepted()) {
            $response = $this->templates->render('password.html.twig', ['action' => $here, 'error' => 'share.password.too_many'], Response::HTTP_TOO_MANY_REQUESTS);
            // An HTTP date: the limiter keeps its own time, not the application's clock.
            $response->headers->set('Retry-After', $limit->getRetryAfter()->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T'));

            return $response;
        }

        $password = $request->request->getString('password');
        $opening = $this->links->open($token, $requested, $this->clock->now(), $password);

        if ($opening->refusal instanceof Refusal) {
            return $this->refused($opening->refusal, $here);
        }

        $redirect = new RedirectResponse($here, Response::HTTP_SEE_OTHER);
        if ($link->requiresPassword()) {
            $path = $this->urls->generate(self::OPEN, ['address' => $address]);
            $redirect->headers->setCookie($this->cookie->seal($link, $password, $path, $request->isSecure()));
        }

        return $redirect;
    }

    /**
     * A visitor without the password learns only that one is asked; an unknown link, one outside its scope and one
     * whose sharing was turned off all answer the same 404.
     */
    private function refused(Refusal $refusal, string $here = ''): Response
    {
        return match ($refusal) {
            Refusal::PasswordRequired => $this->templates->render('password.html.twig', ['action' => $here, 'error' => null]),
            Refusal::WrongPassword => $this->templates->render('password.html.twig', ['action' => $here, 'error' => 'share.password.wrong'], Response::HTTP_UNPROCESSABLE_ENTITY),
            Refusal::Revoked, Refusal::Expired => $this->templates->render('refused.html.twig', ['reason' => 'share.refused.ended'], Response::HTTP_GONE),
            default => $this->templates->render('refused.html.twig', ['reason' => 'share.refused.unknown'], Response::HTTP_NOT_FOUND),
        };
    }
}
