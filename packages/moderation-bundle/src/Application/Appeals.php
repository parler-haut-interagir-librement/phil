<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Application;

use DateInterval;
use Phil\ModerationBundle\Application\Contract\CurrentMember;
use Phil\ModerationBundle\Application\Contract\CurrentModerator;
use Phil\ModerationBundle\Application\Event\AppealFiled;
use Phil\ModerationBundle\Application\Event\AppealResolved;
use Phil\ModerationBundle\Application\Event\DecisionTaken;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Domain\Contract\AppealRepository;
use Phil\ModerationBundle\Domain\Contract\DecisionRepository;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Identifiers;
use Phil\ModerationBundle\Domain\Status\AppealOutcome;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\Decision;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The internal complaint-handling of article 20 of the European Digital Services Act: the member a decision restricted
 * appeals it within the window — six months at least —, once, and a moderator of another role than the one that
 * decided, who is not the moderator who decided, resolves it. A reversed hiding or removal restores the content, and
 * the history keeps that restoration under the reviewer's role.
 *
 * A site with a single role cannot resolve an appeal: it gives the appeals to a second role.
 */
final readonly class Appeals
{
    /** Six months, the least article 20 allows. */
    public const int DEFAULT_WINDOW_DAYS = 183;

    public function __construct(
        private AppealRepository $appeals,
        private DecisionRepository $decisions,
        private ModerationTargets $targets,
        private CurrentMember $currentMember,
        private CurrentModerator $currentModerator,
        private ClockInterface $clock,
        private int $windowDays = self::DEFAULT_WINDOW_DAYS,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * The current member appeals a decision on their content.
     *
     * @throws ModerationRefused when nobody is signed in, the decision is not theirs, restricts nothing, was already
     *                           appealed, or the window is closed
     * @throws InvalidModeration when the appeal says nothing or is too long
     */
    public function file(string $decisionId, ?string $statement): Appeal
    {
        $member = $this->currentMember->member() ?? throw ModerationRefused::because('Only a signed-in member appeals a decision.');
        $decision = $this->decisions->find($decisionId);

        if (!$decision instanceof Decision || !$decision->author instanceof MemberId || !$decision->author->equals($member)) {
            throw ModerationRefused::because('A member appeals only the decisions on their own content.');
        }

        if (!$decision->action->restricts()) {
            throw ModerationRefused::because('Only a decision that restricts the author is appealed.');
        }

        if ($this->appeals->forDecision($decision->id) instanceof Appeal) {
            throw ModerationRefused::because('The decision is already appealed.');
        }

        $now = $this->clock->now();

        if ($now > $decision->decidedAt->add(new DateInterval('P'.$this->windowDays.'D'))) {
            throw ModerationRefused::because(\sprintf('A decision is appealed within %d days.', $this->windowDays));
        }

        $appeal = Appeal::file($decision->id, $decision->target, $member, $statement, $now);
        $this->appeals->add($appeal);
        $this->events?->dispatch(new AppealFiled($appeal));

        return $appeal;
    }

    /**
     * Whether the current member may still appeal the decision.
     *
     * @phpstan-impure
     */
    public function mayFile(string $decisionId): bool
    {
        $member = $this->currentMember->member();
        $decision = $this->decisions->find($decisionId);

        return $member instanceof MemberId
            && $decision instanceof Decision
            && $decision->author instanceof MemberId
            && $decision->author->equals($member)
            && $decision->action->restricts()
            && $this->clock->now() <= $decision->decidedAt->add(new DateInterval('P'.$this->windowDays.'D'))
            && !$this->appeals->forDecision($decision->id) instanceof Appeal;
    }

    /**
     * A moderator of another role than the one that decided resolves the appeal, with the answer the member reads.
     *
     * @throws ModerationRefused when nobody is a moderator, their role does not cover the type, they decided under the
     *                           same role, they took the decision themselves, or another reviewer resolved it first
     * @throws InvalidModeration when the appeal is already resolved or the answer is missing
     */
    public function resolve(string $appealId, AppealOutcome $outcome, ?string $response): Appeal
    {
        $appeal = $this->appeals->find($appealId) ?? throw ModerationRefused::because('No such appeal.');
        $decision = $this->decisions->find($appeal->decisionId) ?? throw ModerationRefused::because('The decision of the appeal is gone.');
        $moderator = $this->reviewerOf($decision);
        $now = $this->clock->now();
        $resolved = $appeal->resolve($outcome, $moderator->member, $moderator->role->name, $response, $now);
        $restores = AppealOutcome::Reversed === $outcome && $decision->action->changesTarget();

        // Restored before the outcome is kept: a failed restoration leaves the appeal open, for another try.
        if ($restores) {
            $this->targets->get($decision->target->type)->apply($decision->target->id, DecisionAction::Restore);
        }

        if (!$this->appeals->resolve($resolved)) {
            throw ModerationRefused::because('Another reviewer resolved the appeal first.');
        }

        if ($restores) {
            $restoration = new Decision(
                Identifiers::generate(),
                $decision->target,
                DecisionAction::Restore,
                $moderator->member,
                $moderator->role->name,
                null,
                \sprintf('Appeal %s reversed decision %s.', $appeal->id, $decision->id),
                $decision->author,
                $now,
                $decision->public,
            );
            $this->decisions->add($restoration);
            $this->events?->dispatch(new DecisionTaken($restoration));
        }

        $this->events?->dispatch(new AppealResolved($resolved));

        return $resolved;
    }

    /**
     * Whether the current member may resolve the appeal: a moderator of another role than the one that decided, whose
     * role covers the type, who did not decide.
     *
     * @phpstan-impure
     */
    public function mayResolve(Appeal $appeal): bool
    {
        $decision = $this->decisions->find($appeal->decisionId);

        if (!$appeal->isOpen() || !$decision instanceof Decision) {
            return false;
        }

        try {
            $this->reviewerOf($decision);
        } catch (ModerationRefused) {
            return false;
        }

        return true;
    }

    /**
     * The appeal of the decision, when there is one.
     *
     * @phpstan-impure
     */
    public function forDecision(string $decisionId): ?Appeal
    {
        return $this->appeals->forDecision($decisionId);
    }

    /**
     * The appeal of the id, for a moderator whose role covers its type.
     *
     * @phpstan-impure
     */
    public function find(string $id): ?Appeal
    {
        $moderator = $this->currentModerator->moderator();
        $appeal = $this->appeals->find($id);

        return $moderator instanceof Moderator && $appeal instanceof Appeal && $moderator->role->covers($appeal->target->type) ? $appeal : null;
    }

    /**
     * The decision an appeal contests.
     *
     * @phpstan-impure
     */
    public function decisionOf(Appeal $appeal): ?Decision
    {
        return $this->decisions->find($appeal->decisionId);
    }

    /**
     * The open appeals on the types the current moderator's role covers, the earliest first; none for a member who is
     * no moderator.
     *
     * @param positive-int     $limit
     * @param non-negative-int $offset
     *
     * @return list<Appeal>
     *
     * @phpstan-impure
     */
    public function open(int $limit, int $offset = 0): array
    {
        $moderator = $this->currentModerator->moderator();

        return $moderator instanceof Moderator ? $this->appeals->open($limit, $offset, Roles::typesOf([$moderator->role])) : [];
    }

    /**
     * @phpstan-impure
     */
    public function countOpen(): int
    {
        $moderator = $this->currentModerator->moderator();

        return $moderator instanceof Moderator ? $this->appeals->countOpen(Roles::typesOf([$moderator->role])) : 0;
    }

    public function windowDays(): int
    {
        return $this->windowDays;
    }

    private function reviewerOf(Decision $decision): Moderator
    {
        $moderator = $this->currentModerator->moderator() ?? throw ModerationRefused::because('Only a moderator resolves an appeal.');

        if (!$moderator->role->covers($decision->target->type)) {
            throw ModerationRefused::because(\sprintf('The role "%s" does not decide on "%s".', $moderator->role->name, $decision->target->type));
        }

        if ($moderator->role->name === $decision->role) {
            throw ModerationRefused::because(\sprintf('The role "%s" took the decision: another role resolves its appeal.', $decision->role));
        }

        if ($decision->moderator instanceof MemberId && $decision->moderator->equals($moderator->member)) {
            throw ModerationRefused::because('The moderator who took the decision does not resolve its appeal.');
        }

        return $moderator;
    }
}
