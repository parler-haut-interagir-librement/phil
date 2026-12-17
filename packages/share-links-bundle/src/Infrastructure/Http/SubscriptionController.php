<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\Refusal;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The pages of a reader's subscription: the form of a shared page, the confirmation its email links to, and the
 * unsubscription of each change.
 *
 * Each form carries a CSRF token kept in the session, and a GET never changes a subscription: a mail scanner that
 * follows the links confirms nothing. Only the one-click unsubscription of RFC 8058, which a mailbox posts without a
 * session, goes without the token; the token of the subscription in its path is the secret.
 */
final readonly class SubscriptionController
{
    public const string SUBSCRIBE = 'phil_share_links_subscribe';

    public const string CONFIRM = 'phil_share_links_subscription_confirm';

    public const string STOP = 'phil_share_links_subscription_stop';

    public const string CSRF_TOKEN_ID = 'phil_share_links_subscription';

    public function __construct(
        private Subscriptions $subscriptions,
        private ShareLinks $links,
        private ShareLinkStore $store,
        private TokenHasher $tokens,
        private Pages $templates,
        private PasswordCookie $cookie,
        private RateLimiterFactoryInterface $requests,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
        private CsrfTokenManagerInterface $csrf,
    ) {
    }

    /**
     * The form of a shared page, open to whoever the link opens for. Whatever the address, a valid one gets the same
     * answer: the confirmation is on its way.
     */
    public function subscribe(Request $request, string $address): Response
    {
        $token = LinkAddress::tokenOf($address);
        $link = $this->store->findByTokenHash($this->tokens->hash($token));
        if (!$link instanceof ShareLink) {
            return $this->unknown();
        }

        $opening = $this->links->open($token, $link->resource, $this->clock->now(), $this->cookie->open($request, $link));
        if (Refusal::PasswordRequired === $opening->refusal || Refusal::WrongPassword === $opening->refusal) {
            return new RedirectResponse($this->urls->generate(ShareController::OPEN, ['address' => $address]), Response::HTTP_SEE_OTHER);
        }

        if (Refusal::Revoked === $opening->refusal || Refusal::Expired === $opening->refusal) {
            return $this->templates->render('refused.html.twig', ['reason' => 'share.refused.ended'], Response::HTTP_GONE);
        }

        if ($opening->refusal instanceof Refusal) {
            return $this->unknown();
        }

        $action = $this->urls->generate(self::SUBSCRIBE, ['address' => $address]);
        if (!$request->isMethod('POST')) {
            return $this->form('subscribe', $action, $link->label);
        }

        if (!$this->hasCsrfToken($request)) {
            return $this->form('subscribe', $action, $link->label, 'share.subscription.expired', Response::HTTP_FORBIDDEN);
        }

        $email = $request->request->getString('email');
        $byAddress = $this->requests->create(\sprintf('%s %s', $link->id, $request->getClientIp() ?? ''))->consume();
        $byEmail = $this->requests->create(\sprintf('%s %s', $link->id, $this->subscriptions->emailKey($email)))->consume();
        if (!$byAddress->isAccepted() || !$byEmail->isAccepted()) {
            return $this->form('subscribe', $action, $link->label, 'share.subscription.too_many', Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $this->subscriptions->subscribe($link, $address, $email, $request->getLocale());
        } catch (InvalidEmailAddress) {
            return $this->form('subscribe', $action, $link->label, 'share.subscription.invalid', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->message('share.subscription.sent');
    }

    public function confirm(Request $request, string $token): Response
    {
        $subscription = $this->subscriptions->find($token);
        if (!$subscription instanceof Subscription || !$subscription->awaitsConfirmation($this->clock->now())) {
            return $this->message('share.subscription.unknown', Response::HTTP_NOT_FOUND);
        }

        $action = $this->urls->generate(self::CONFIRM, ['token' => $token]);
        if (!$request->isMethod('POST')) {
            return $this->form('confirm', $action);
        }

        if (!$this->hasCsrfToken($request)) {
            return $this->form('confirm', $action, null, 'share.subscription.expired', Response::HTTP_FORBIDDEN);
        }

        $this->subscriptions->confirm($subscription);

        return $this->message('share.subscription.confirmed');
    }

    public function stop(Request $request, string $token): Response
    {
        $subscription = $this->subscriptions->find($token);
        if (!$subscription instanceof Subscription) {
            return $this->message('share.subscription.unknown', Response::HTTP_NOT_FOUND);
        }

        $action = $this->urls->generate(self::STOP, ['token' => $token]);
        if (!$request->isMethod('POST')) {
            return SubscriptionStatus::Stopped === $subscription->status ? $this->message('share.subscription.stopped') : $this->form('stop', $action);
        }

        $oneClick = 'One-Click' === $request->request->getString('List-Unsubscribe');
        if (!$oneClick && !$this->hasCsrfToken($request)) {
            return $this->form('stop', $action, null, 'share.subscription.expired', Response::HTTP_FORBIDDEN);
        }

        $this->subscriptions->stop($subscription);

        return $this->message('share.subscription.stopped');
    }

    private function hasCsrfToken(Request $request): bool
    {
        return $this->csrf->isTokenValid(new CsrfToken(self::CSRF_TOKEN_ID, $request->request->getString('_token')));
    }

    private function form(string $step, string $action, ?string $label = null, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->templates->render('subscription/form.html.twig', [
            'step' => $step,
            'action' => $action,
            'label' => $label,
            'error' => $error,
            'csrf_token' => $this->csrf->getToken(self::CSRF_TOKEN_ID)->getValue(),
        ], $status);
    }

    private function message(string $message, int $status = Response::HTTP_OK): Response
    {
        return $this->templates->render('subscription/message.html.twig', ['message' => $message], $status);
    }

    private function unknown(): Response
    {
        return $this->templates->render('refused.html.twig', ['reason' => 'share.refused.unknown'], Response::HTTP_NOT_FOUND);
    }
}
