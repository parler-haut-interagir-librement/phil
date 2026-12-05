<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits;

use Phil\SuggestedEdits\Contract\SuggestionPolicyInterface;
use Phil\SuggestedEdits\Contract\SuggestionStoreInterface;
use Phil\SuggestedEdits\Event\SuggestionAccepted;
use Phil\SuggestedEdits\Event\SuggestionRejected;
use Phil\SuggestedEdits\Event\SuggestionSubmitted;
use Phil\SuggestedEdits\Event\SuggestionWithdrawn;
use Phil\SuggestedEdits\Exception\ChangeNotApplicable;
use Phil\SuggestedEdits\Exception\InvalidSuggestion;
use Phil\SuggestedEdits\Exception\LimitReached;
use Phil\SuggestedEdits\Exception\SuggestionRefused;
use Phil\SuggestedEdits\Exception\UnknownSuggestion;
use Phil\TextDiff\Tokenizer;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Suggests an edit, reviews it against the content as it is now, accepts it whole or change by change, rejects it with
 * a reason, lets its author withdraw it, gives a reviewer their queue and erases a member.
 *
 * The library never writes the content: an acceptance gives the text to record and the co-author to credit, and the
 * application records the revision, under a lock or in a transaction with the decision.
 *
 * Keeps nothing from one call to the next: one instance serves every request of a worker.
 */
final readonly class SuggestedEdits
{
    public const int DEFAULT_QUEUE = 50;

    private Limits $limits;

    private Merger $merger;

    public function __construct(
        private SuggestionStoreInterface $store,
        private SuggestionPolicyInterface $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?Limits $limits = null,
    ) {
        $this->limits = $limits ?? new Limits();
        $this->merger = new Merger($this->limits->edits);
    }

    /**
     * Records a suggestion: the text the author saw, the text they propose, and why.
     *
     * @throws InvalidSuggestion when a value is out of its bounds, or the proposed text is the base
     * @throws SuggestionRefused when the policy does not let the member suggest an edit of this target
     * @throws LimitReached      when too many suggestions wait for the target, or from the member
     */
    public function submit(string $author, Target $target, string $base, string $proposed, string $summary, Tokenizer $tokenizer = Tokenizer::Words): Suggestion
    {
        Identifier::member($author);
        $this->checkText($base, 'base');
        $this->checkText($proposed, 'proposed');
        $summary = Identifier::summary($summary);

        if ($base === $proposed) {
            throw InvalidSuggestion::because('the proposed text is the text seen: nothing changes');
        }

        if (!$this->policy->maySuggest($author, $target)) {
            throw SuggestionRefused::policy();
        }

        if ($this->store->countPendingFor($target) >= $this->limits->pendingPerTarget) {
            throw LimitReached::target($this->limits->pendingPerTarget);
        }

        if ($this->store->countPendingBy($author) >= $this->limits->pendingPerAuthor) {
            throw LimitReached::author($this->limits->pendingPerAuthor);
        }

        $now = $this->clock->now();
        $suggestion = new Suggestion(Ulid::generate($now), $target, $author, $base, $proposed, $tokenizer, $summary, $now);
        $this->store->save($suggestion);
        $this->events?->dispatch(new SuggestionSubmitted($suggestion->id, $target->subject, $target->block, $author));

        return $suggestion;
    }

    /**
     * The suggestion read against the current text of its target: each change, whether it still applies, and where.
     *
     * @throws UnknownSuggestion when no suggestion has this identifier
     * @throws InvalidSuggestion when the current text is out of its bounds
     */
    public function review(string $id, string $current): Review
    {
        return $this->read($this->find($id), $current);
    }

    /**
     * Accepts the suggestion against the current text, every change or only those listed.
     *
     * @param ?list<int> $changes the indexes of the changes kept, every change when null
     *
     * @throws UnknownSuggestion   when no suggestion has this identifier
     * @throws InvalidSuggestion   when the reviewer, the current text or the list of changes is out of its bounds
     * @throws SuggestionRefused   when the reviewer wrote it, it no longer waits, or the policy refuses
     * @throws ChangeNotApplicable when a change kept no longer applies
     */
    public function accept(string $id, string $reviewer, string $current, ?array $changes = null): Acceptance
    {
        Identifier::member($reviewer);
        $suggestion = $this->reviewable($id, $reviewer);
        $review = $this->read($suggestion, $current);
        $chosen = $review->chosen($changes);
        $text = $review->merged($changes);
        $whole = \count($chosen) === \count($review->changes);

        $decided = $suggestion->decided($whole ? SuggestionStatus::Accepted : SuggestionStatus::PartlyAccepted, $reviewer, $this->clock->now());
        $this->decide($decided);
        $this->events?->dispatch(new SuggestionAccepted($decided->id, $decided->target->subject, $decided->target->block, $reviewer, $decided->author, $whole));

        return new Acceptance($decided, $text, array_map(static fn (SuggestedChange $change): int => $change->index, $chosen), $whole);
    }

    /**
     * Refuses the suggestion with a reason.
     *
     * @throws UnknownSuggestion when no suggestion has this identifier
     * @throws InvalidSuggestion when the reviewer or the reason is out of its bounds
     * @throws SuggestionRefused when the reviewer wrote it, it no longer waits, or the policy refuses
     */
    public function reject(string $id, string $reviewer, string $reason): Suggestion
    {
        Identifier::member($reviewer);
        $reason = Identifier::reason($reason);
        $suggestion = $this->reviewable($id, $reviewer);

        $decided = $suggestion->decided(SuggestionStatus::Rejected, $reviewer, $this->clock->now(), $reason);
        $this->decide($decided);
        $this->events?->dispatch(new SuggestionRejected($decided->id, $reviewer));

        return $decided;
    }

    /**
     * Withdraws a waiting suggestion; only its author does.
     *
     * @throws UnknownSuggestion when no suggestion has this identifier
     * @throws SuggestionRefused when the member is not its author, or it no longer waits
     */
    public function withdraw(string $id, string $author): Suggestion
    {
        $suggestion = $this->find($id);

        if ($author !== $suggestion->author) {
            throw SuggestionRefused::notAuthor();
        }

        // decide() refuses a suggestion that no longer waits, read now or decided meanwhile.
        $withdrawn = $suggestion->withdrawn($this->clock->now());
        $this->decide($withdrawn);
        $this->events?->dispatch(new SuggestionWithdrawn($withdrawn->id));

        return $withdrawn;
    }

    /**
     * The suggestions this member may review, the oldest first: the store read by pages of 200, filtered by the policy,
     * never the member's own.
     *
     * @return list<Suggestion>
     *
     * @throws InvalidSuggestion when the member is out of its bounds or the limit is not between 1 and 200
     */
    public function queueOf(string $reviewer, int $limit = self::DEFAULT_QUEUE): array
    {
        Identifier::member($reviewer);

        if ($limit < 1 || $limit > Limits::MAX_PAGE) {
            throw InvalidSuggestion::because(\sprintf('a queue holds 1 to %d suggestions; got %d', Limits::MAX_PAGE, $limit));
        }

        $queue = [];
        $after = null;

        do {
            $page = $this->store->pending(Limits::MAX_PAGE, $after);

            foreach ($page as $suggestion) {
                if ($reviewer !== $suggestion->author && $this->policy->mayReview($reviewer, $suggestion)) {
                    $queue[] = $suggestion;

                    if (\count($queue) === $limit) {
                        return $queue;
                    }
                }

                $after = $suggestion->id;
            }
        } while (Limits::MAX_PAGE === \count($page));

        return $queue;
    }

    /**
     * Erases a member: their suggestions waiting, rejected or withdrawn are removed, their accepted ones kept without
     * their name, and their name removed from what they reviewed. Says how many suggestions changed.
     */
    public function erase(string $member): int
    {
        $changed = 0;

        foreach ($this->store->involving($member) as $suggestion) {
            if ($member === $suggestion->author && !$suggestion->status->isAccepted()) {
                $this->store->remove($suggestion->id);
            } else {
                $this->store->save($suggestion->without($member));
            }

            ++$changed;
        }

        return $changed;
    }

    /**
     * @throws UnknownSuggestion when no suggestion has this identifier
     */
    public function find(string $id): Suggestion
    {
        return $this->store->find($id) ?? throw UnknownSuggestion::of($id);
    }

    /**
     * The suggestion, when this member may decide it: never the author, only while it waits, and as the policy says.
     *
     * @throws UnknownSuggestion when no suggestion has this identifier
     * @throws SuggestionRefused when the member wrote it, it no longer waits, or the policy refuses
     */
    private function reviewable(string $id, string $reviewer): Suggestion
    {
        $suggestion = $this->find($id);

        if ($reviewer === $suggestion->author) {
            throw SuggestionRefused::own();
        }

        if (!$suggestion->isPending()) {
            throw SuggestionRefused::decided();
        }

        if (!$this->policy->mayReview($reviewer, $suggestion)) {
            throw SuggestionRefused::policy();
        }

        return $suggestion;
    }

    /**
     * Writes the decision only while the suggestion still waits in the store: of an acceptance and a refusal taken at
     * once, or of two acceptances, the second is refused before its event, and its text is never merged.
     *
     * @throws SuggestionRefused when another decision came first
     */
    private function decide(Suggestion $decided): void
    {
        if (!$this->store->decide($decided)) {
            throw SuggestionRefused::decided();
        }
    }

    /**
     * @throws InvalidSuggestion when the current text is out of its bounds
     */
    private function read(Suggestion $suggestion, string $current): Review
    {
        $this->checkText($current, 'current');

        return new Review($suggestion, $current, $this->merger->changes($suggestion->base, $suggestion->proposed, $current, $suggestion->tokenizer));
    }

    /**
     * @throws InvalidSuggestion when the text is not valid UTF-8 or larger than its bound
     */
    private function checkText(string $text, string $what): void
    {
        if (\strlen($text) > $this->limits->textBytes || !mb_check_encoding($text, 'UTF-8')) {
            throw InvalidSuggestion::because(\sprintf('the %s text is valid UTF-8 of at most %d bytes', $what, $this->limits->textBytes));
        }
    }
}
