<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Http;

use Phil\NewsletterBundle\Application\Contract\CurrentSite;
use Phil\NewsletterBundle\Application\Exception\LinkRefused;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SenderNotIdentified;
use Phil\NewsletterBundle\Application\Exception\SubscriptionRefused;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\UnsubscribeReason;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;
use Phil\NewsletterBundle\Infrastructure\RateLimiter\SubscriptionRateLimiter;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The public pages of the newsletter: the subscription form, the confirmation of a double opt-in, the unsubscription —
 * one click from the mail client's button, RFC 8058 —, the page where an inactive subscriber says they stay, and the
 * preference center, where a subscriber chooses their lists, pauses, comes back or leaves.
 *
 * A page reached by a link of a message reads its signed token; a link that is not the newsletter's, or expired, gets a
 * `404`. Following a link never changes anything by itself — mail scanners follow links — : a `POST` from the page, or
 * the mail client's one-click `POST`, does. The subscription form gives the same answer whatever became of the address,
 * so that nobody learns from it who is subscribed; with the limiter, a client or an address that posts too often gets a
 * `429`, counted whether the address is subscribed or not.
 *
 * The text a person agrees to on a page — who asks, for what, how to withdraw — is handed to the template and kept with
 * the consent, under the version of the form the configuration gives. The page sends back the fingerprint of the text it
 * showed: when the text changed while the page was open, a list renamed for instance, nothing is kept and the page shows
 * the new one. The fingerprint is not signed: whoever forges it lies about their own consent only.
 */
final readonly class SubscriptionController
{
    public const string SUBSCRIBE_TOKEN = 'phil_newsletter_subscribe';

    public const string PREFERENCES_TOKEN = 'phil_newsletter_preferences';

    /** The pauses the preference center offers, in weeks. */
    public const array PAUSES = [1, 4, 12];

    private const string SAVED = 'saved';

    private const string CHANGED = 'changed';

    public function __construct(
        private Subscriptions $subscriptions,
        private MailingListRepository $lists,
        private SubscriberRepository $subscribers,
        private SignedLinks $links,
        private CurrentSite $site,
        private CsrfTokenManagerInterface $csrf,
        private Environment $twig,
        private ClockInterface $clock,
        private SenderProfiles $profiles,
        private TranslatorInterface $translator,
        private string $formVersion,
        private ?SubscriptionRateLimiter $limiter = null,
    ) {
    }

    /**
     * @throws SenderNotIdentified when the sender profile of the list does not say who asks for the consent
     */
    public function subscribe(Request $request, string $list): Response
    {
        $mailingList = $this->lists->byKey($this->site->site(), $list);

        if (!$mailingList instanceof MailingList) {
            return $this->page('missing', [], 404);
        }

        $consent = $this->consentText($mailingList);

        if (!$request->isMethod('POST')) {
            return $this->subscribePage($mailingList, $consent);
        }

        if (!$this->validToken(self::SUBSCRIBE_TOKEN, $request)) {
            return $this->subscribePage($mailingList, $consent, ['error' => 'expired'], 400);
        }

        if ('' !== (string) $request->request->get('website', '')) {
            return $this->page('subscribe', ['list' => $mailingList, 'sent' => true]);
        }

        $email = (string) $request->request->get('email', '');

        if (!$this->hasShown($consent, $request)) {
            return $this->subscribePage($mailingList, $consent, ['error' => 'changed', 'email' => $email], 422);
        }

        if ($this->limiter instanceof SubscriptionRateLimiter && !$this->limiter->allowsSubscription($request, $mailingList->site->key, $email)) {
            return $this->subscribePage($mailingList, $consent, ['error' => 'too_many'], 429);
        }

        try {
            $this->subscriptions->subscribe($mailingList, $email, new ConsentEvidence(ConsentSource::Form, $consent, $this->formVersion));
        } catch (SubscriptionRefused $subscriptionRefused) {
            return $this->subscribePage($mailingList, $consent, ['error' => 'address', 'suggestion' => $subscriptionRefused->suggestion], 422);
        }

        return $this->page('subscribe', ['list' => $mailingList, 'sent' => true]);
    }

    public function confirm(Request $request, string $token): Response
    {
        try {
            $link = $this->links->verify($token, LinkPurpose::Confirm);
        } catch (LinkRefused) {
            return $this->page('missing', [], 404);
        }

        $list = $this->lists->get($link->extra);

        if (!$list instanceof MailingList) {
            return $this->page('missing', [], 404);
        }

        $consent = $this->text('confirmation.intro', ['%list%' => $list->name]);
        $shown = ['token' => $token, 'list' => $list, 'consent' => $consent, 'fingerprint' => $this->fingerprint($consent)];

        if (!$request->isMethod('POST')) {
            return $this->page('confirm', $shown);
        }

        if (!$request->request->has('consent')) {
            // A template the application copied from an earlier version shows the title alone.
            $consent = $this->text('confirm.title');
        } elseif (!$this->hasShown($consent, $request)) {
            return $this->page('confirm', [...$shown, 'changed' => true], 422);
        }

        try {
            $this->subscriptions->confirm($link->subject, $link->extra, new ConsentEvidence(ConsentSource::Confirmation, $consent, $this->formVersion));
        } catch (NotFound) {
            return $this->page('missing', [], 404);
        }

        return $this->page('confirm', ['token' => $token, 'done' => true]);
    }

    public function stay(Request $request, string $token): Response
    {
        try {
            $subscriberId = $this->links->verify($token, LinkPurpose::Stay)->subject;
            $subscriber = $this->subscriptions->subscriber($subscriberId);
        } catch (LinkRefused|NotFound) {
            return $this->page('missing', [], 404);
        }

        $lists = $subscriber->isSuppressed() ? [] : $this->subscriptions->activeLists($subscriberId);

        if ([] === $lists) {
            return $this->page('stay', ['ended' => true]);
        }

        $consent = $this->text('stay.consent', ['%list%' => implode(', ', array_map(static fn (MailingList $list): string => $list->name, $lists))]);
        $shown = ['consent' => $consent, 'fingerprint' => $this->fingerprint($consent)];

        if (!$request->isMethod('POST')) {
            return $this->page('stay', $shown);
        }

        if (!$this->hasShown($consent, $request)) {
            return $this->page('stay', [...$shown, 'changed' => true], 422);
        }

        $this->subscriptions->stay($subscriberId, new ConsentEvidence(ConsentSource::Renewal, $consent, $this->formVersion));

        return $this->page('stay', ['done' => true]);
    }

    public function unsubscribe(Request $request, string $token): Response
    {
        try {
            $link = $this->links->verify($token, LinkPurpose::Unsubscribe);
        } catch (LinkRefused) {
            return $this->page('missing', [], 404);
        }

        $listId = '' === $link->extra ? null : $link->extra;

        if ('One-Click' === $request->request->get('List-Unsubscribe')) {
            $this->leave($link->subject, $listId, null);

            return new Response('', Response::HTTP_OK);
        }

        if (!$request->isMethod('POST')) {
            return $this->page('unsubscribe', ['token' => $token, 'reasons' => UnsubscribeReason::cases(), 'list' => null === $listId ? null : $this->lists->get($listId)]);
        }

        $everything = 'all' === $request->request->get('scope');
        $this->leave($link->subject, $everything ? null : $listId, UnsubscribeReason::tryFrom((string) $request->request->get('reason', '')));

        return $this->page('unsubscribe', ['token' => $token, 'done' => true]);
    }

    public function preferences(Request $request, string $token): Response
    {
        try {
            $link = $this->links->verify($token, LinkPurpose::Preferences);
        } catch (LinkRefused) {
            return $this->page('missing', [], 404);
        }

        $subscriber = $this->subscribers->get($link->subject);

        if (!$subscriber instanceof Subscriber) {
            return $this->page('missing', [], 404);
        }

        $outcome = null;

        if ($request->isMethod('POST')) {
            if (!$this->validToken(self::PREFERENCES_TOKEN, $request)) {
                return $this->preferencesPage($token, $subscriber, status: 400);
            }

            $outcome = $this->change($subscriber, $request);
            $subscriber = $this->subscribers->get($link->subject) ?? $subscriber;
        }

        return $this->preferencesPage($token, $subscriber, $outcome, self::CHANGED === $outcome ? 422 : 200);
    }

    /**
     * @return self::SAVED|self::CHANGED|null what became of the choice, `null` when it is refused
     */
    private function change(Subscriber $subscriber, Request $request): ?string
    {
        $action = (string) $request->request->get('action', '');

        if (!\in_array($action, ['pause', 'resume', 'leave'], true)) {
            return $this->choose($subscriber, $request) ? self::SAVED : self::CHANGED;
        }

        try {
            match ($action) {
                'pause' => $this->subscriptions->pause($subscriber->id, $this->clock->now()->modify(\sprintf('+%d weeks', $this->weeks($request)))),
                'resume' => $this->subscriptions->resume($subscriber->id),
                'leave' => $this->subscriptions->leave($subscriber->id, null, UnsubscribeReason::tryFrom((string) $request->request->get('reason', '')), ConsentSource::Preferences),
            };
        } catch (InvalidNewsletterValue) {
            return null;
        }

        return self::SAVED;
    }

    /**
     * Joins the lists chosen first, then leaves the others, so that a subscriber who swaps their only list for another
     * is never left with none, which would unsubscribe them.
     *
     * @return bool `false` when a list is added and the page showed other names: nothing is changed then, since leaving
     *              the others alone could unsubscribe the person; lists only left are left whatever the page showed
     */
    private function choose(Subscriber $subscriber, Request $request): bool
    {
        $chosen = $request->request->all('lists');
        $lists = $this->lists->ofSite($subscriber->site);
        $join = [];
        $leave = [];

        foreach ($lists as $list) {
            $membership = $this->subscribers->membership($subscriber->id, $list->id);
            $active = $membership instanceof Membership && $membership->isActive();
            $wanted = \in_array($list->key, $chosen, true);

            if ($wanted && !$active) {
                $join[] = $list;
            } elseif (!$wanted && $active) {
                $leave[] = $list->id;
            }
        }

        if ([] !== $join && !$this->hasShown($this->choicesText($lists), $request)) {
            return false;
        }

        foreach ($join as $list) {
            $this->subscriptions->join($subscriber->id, $list, new ConsentEvidence(ConsentSource::Preferences, $this->text('preferences.lists').' — '.$list->name, $this->formVersion));
        }

        foreach ($leave as $listId) {
            $this->subscriptions->leave($subscriber->id, $listId, source: ConsentSource::Preferences);
        }

        // Saved without a change, the choice still says the person is there.
        $this->subscriptions->recordAction($subscriber->id);

        return true;
    }

    private function weeks(Request $request): int
    {
        $weeks = (int) $request->request->get('weeks', 4);

        return \in_array($weeks, self::PAUSES, true) ? $weeks : 4;
    }

    private function leave(string $subscriberId, ?string $listId, ?UnsubscribeReason $reason): void
    {
        try {
            $this->subscriptions->leave($subscriberId, $listId, $reason);
        } catch (NotFound) {
            // Already forgotten: leaving is done.
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function subscribePage(MailingList $list, string $consent, array $context = [], int $status = 200): Response
    {
        return $this->page('subscribe', ['list' => $list, 'consent' => $consent, 'fingerprint' => $this->fingerprint($consent), ...$context], $status);
    }

    /**
     * @param self::SAVED|self::CHANGED|null $outcome
     */
    private function preferencesPage(string $token, Subscriber $subscriber, ?string $outcome = null, int $status = 200): Response
    {
        $ofSite = $this->lists->ofSite($subscriber->site);
        $lists = [];

        foreach ($ofSite as $list) {
            $membership = $this->subscribers->membership($subscriber->id, $list->id);
            $lists[] = ['list' => $list, 'active' => $membership instanceof Membership && $membership->isActive()];
        }

        return $this->page('preferences', ['token' => $token, 'subscriber' => $subscriber, 'lists' => $lists, 'pauses' => self::PAUSES, 'reasons' => UnsubscribeReason::cases(), 'saved' => self::SAVED === $outcome, 'changed' => self::CHANGED === $outcome, 'fingerprint' => $this->fingerprint($this->choicesText($ofSite))], $status);
    }

    private function consentText(MailingList $list): string
    {
        $sender = $this->profiles->get($list->senderProfile)->identified();

        return $this->text('subscribe.consent', ['%list%' => $list->name, '%name%' => $sender->name, '%address%' => $sender->mailingAddress, '%contact%' => $sender->contact]);
    }

    /**
     * What the preference center shows of its lists, as one text.
     *
     * @param list<MailingList> $lists
     */
    private function choicesText(array $lists): string
    {
        return implode("\0", [$this->text('preferences.lists'), ...array_map(static fn (MailingList $list): string => $list->name, $lists)]);
    }

    private function fingerprint(string $text): string
    {
        return hash('sha256', $this->formVersion."\0".$text);
    }

    /**
     * Whether the page the request comes from showed this text, in this version of the form.
     */
    private function hasShown(string $text, Request $request): bool
    {
        return hash_equals($this->fingerprint($text), $request->request->getString('consent'));
    }

    /**
     * @param array<string, string> $parameters
     */
    private function text(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'phil_newsletter');
    }

    private function validToken(string $id, Request $request): bool
    {
        return $this->csrf->isTokenValid(new CsrfToken($id, (string) $request->request->get('_token', '')));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $name, array $context, int $status = 200): Response
    {
        $response = new Response($this->twig->render('@PhilNewsletter/pages/'.$name.'.html.twig', $context), $status);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
