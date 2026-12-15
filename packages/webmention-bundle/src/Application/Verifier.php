<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\ApprovalPolicy;
use Phil\WebmentionBundle\Application\Source\SourcePage;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;
use Psr\Clock\ClockInterface;

/**
 * The second step of the reception: the source of each mention due is read through phil/safe-http — public addresses
 * only, time, bytes and redirects bounded — and the mention updated.
 *
 * - 410: the page is deleted, the mention gone.
 * - Another answer than 2xx, or no answer: the mention is rejected if it was never verified, kept as it was otherwise,
 *   so that a site down for an hour does not erase what it said.
 * - 2xx without a link to the target: rejected, or gone when it was verified before.
 * - 2xx with a link: the facts of its h-entry are kept, and the approval policy says whether it is shown or held,
 *   unless a moderator decided already.
 *
 * A mention that starts waiting for a moderator, becomes shown or stops being shown is told by MentionEvents.
 */
final readonly class Verifier
{
    public const string ACCEPT = 'text/html, application/xhtml+xml;q=0.9, text/plain;q=0.8';

    public function __construct(
        private MentionStore $store,
        private SafeHttpClient $client,
        private ApprovalPolicy $approval,
        private ClockInterface $clock,
        private MentionEvents $events = new MentionEvents(),
    ) {
    }

    /**
     * Verifies the mentions due, the oldest first.
     *
     * @param positive-int $limit
     *
     * @return list<Mention> the mentions verified, as saved
     */
    public function verifyDue(int $limit): array
    {
        $verified = [];

        foreach ($this->store->due($limit) as $mention) {
            $verified[] = $this->verify($mention);
        }

        $this->client->reset();

        return $verified;
    }

    public function verify(Mention $mention): Mention
    {
        $verified = $this->read($mention);
        $this->store->save($verified);
        $this->events->dispatch($mention, $verified);

        return $verified;
    }

    private function read(Mention $mention): Mention
    {
        try {
            $response = $this->client->get($mention->source, new ReadRule(self::ACCEPT, ['text/html', 'application/xhtml+xml', 'text/plain']));
        } catch (SafeHttpException) {
            return $mention->unreachable();
        }

        if (410 === $response->status) {
            return $mention->unlinked(true, $this->clock->now());
        }

        if (!$response->isSuccessful()) {
            return $mention->unreachable();
        }

        $page = SourcePage::of($response->mediaType(), $response->body, $response->url);

        if (!$page->linksTo($mention->target)) {
            return $mention->unlinked(false, $this->clock->now());
        }

        $facts = $page->facts($mention->target);

        return $mention->verified($facts->kind, $facts->author, $facts->content, $facts->published, $this->approves($mention, $response->url), $this->clock->now(), $facts->replyTo);
    }

    /**
     * The facts come from the address that answered, after the redirects: the policy approves the mention only if it
     * would approve one sent from that address too, so that a trusted source redirecting elsewhere is not trusted.
     */
    private function approves(Mention $mention, Url $answered): bool
    {
        return $this->approval->approves($mention)
            && ($answered->equals($mention->source) || $this->approval->approves(Mention::received($mention->id, $answered, $mention->target, $mention->receivedAt)));
    }
}
