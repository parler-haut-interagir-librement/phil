<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Tests\Unit\Application;

use Phil\ModerationBundle\Application\Appeals;
use Phil\ModerationBundle\Application\Event\AppealFiled;
use Phil\ModerationBundle\Application\Event\AppealResolved;
use Phil\ModerationBundle\Application\Event\DecisionTaken;
use Phil\ModerationBundle\Application\Exception\ModerationRefused;
use Phil\ModerationBundle\Application\Grounds;
use Phil\ModerationBundle\Application\ModerationTargets;
use Phil\ModerationBundle\Application\TargetView;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Status\AppealOutcome;
use Phil\ModerationBundle\Domain\Status\DecisionAction;
use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\Decision;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;
use Phil\ModerationBundle\Tests\Fixture\Refusals;
use Phil\ModerationBundle\Tests\Fixture\Stage;
use Phil\ModerationBundle\Tests\Fixture\StaleAppeals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Appeals::class)]
#[CoversClass(AppealFiled::class)]
#[CoversClass(AppealResolved::class)]
final class AppealsTest extends TestCase
{
    use Refusals;

    public function testTheAuthorAppealsAndAnotherRoleReversesTheHiding(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $stage->clock->sleep(3600);
        $stage->people->signIn('author');

        self::assertTrue($stage->appeals->mayFile($decision->id));
        $appeal = $stage->appeals->file($decision->id, '  My own shop is allowed.  ');

        self::assertSame('My own shop is allowed.', $appeal->statement);
        self::assertSame('author', $appeal->appellant->value);
        self::assertEquals($decision->target, $appeal->target);
        self::assertSame('2026-11-13 11:00:00', $appeal->filedAt->format('Y-m-d H:i:s'));
        self::assertFalse($stage->appeals->mayFile($decision->id), 'a decision is appealed once');
        self::assertSame($appeal->id, $stage->appeals->forDecision($decision->id)?->id);
        self::assertSame($appeal->id, $stage->events->of(AppealFiled::class)[0]->appeal->id);
        self::assertRefused(ModerationRefused::class, 'already appealed', static fn (): Appeal => $stage->appeals->file($decision->id, 'Again'));

        $stage->people->signIn('admin-1', $stage->administrator);
        self::assertSame(1, $stage->appeals->countOpen());
        self::assertSame([$appeal->id], array_map(static fn (Appeal $open): string => $open->id, $stage->appeals->open(10)));
        self::assertTrue($stage->appeals->mayResolve($appeal));
        self::assertSame($decision->id, $stage->appeals->decisionOf($appeal)?->id);
        $stage->clock->sleep(60);
        $resolved = $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Your shop is allowed.');

        self::assertSame(AppealOutcome::Reversed, $resolved->outcome);
        self::assertSame('administrator', $resolved->reviewerRole);
        self::assertSame('admin-1', $resolved->reviewer?->value);
        self::assertSame('Your shop is allowed.', $resolved->response);
        self::assertSame('2026-11-13 11:01:00', $resolved->resolvedAt?->format('Y-m-d H:i:s'));
        self::assertSame([['1', DecisionAction::Hide], ['1', DecisionAction::Restore]], $stage->posts->applied);
        self::assertSame(0, $stage->appeals->countOpen());
        self::assertSame([], $stage->appeals->open(10));
        self::assertFalse($stage->appeals->mayResolve($resolved));

        $restoration = $stage->decisionRepository->on($decision->target)[0];
        self::assertSame(DecisionAction::Restore, $restoration->action);
        self::assertSame('administrator', $restoration->role);
        self::assertSame('admin-1', $restoration->moderator?->value);
        self::assertSame('author', $restoration->author?->value);
        self::assertFalse($restoration->public, 'the restoration is as public as the decision');
        self::assertSame(\sprintf('Appeal %s reversed decision %s.', $appeal->id, $decision->id), $restoration->note);
        self::assertSame($restoration->id, $stage->events->of(DecisionTaken::class)[1]->decision->id);
        self::assertSame($resolved, $stage->events->of(AppealResolved::class)[0]->appeal);
        self::assertRefused(InvalidModeration::class, 'already resolved', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Upheld, 'No.'));
    }

    public function testTheRoleThatDecidedDoesNotResolveTheAppeal(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Remove);
        $stage->people->signIn('author');
        $appeal = $stage->appeals->file($decision->id, 'Wrong.');

        $stage->people->signIn('mod-2', $stage->moderator);
        self::assertFalse($stage->appeals->mayResolve($appeal));
        self::assertRefused(ModerationRefused::class, 'The role "moderator" took the decision: another role resolves its appeal.', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));

        $stage->people->signIn('mod-1', $stage->administrator);
        self::assertFalse($stage->appeals->mayResolve($appeal));
        self::assertRefused(ModerationRefused::class, 'The moderator who took the decision does not resolve its appeal.', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));

        $stage->people->signIn('keeper', $stage->commentsOnly);
        self::assertFalse($stage->appeals->mayResolve($appeal));
        self::assertNull($stage->appeals->find($appeal->id), 'a role that does not cover the type does not read the appeal');
        self::assertSame([], $stage->appeals->open(10));
        self::assertSame(0, $stage->appeals->countOpen());
        self::assertRefused(ModerationRefused::class, 'does not decide on "forum.post"', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));

        $stage->people->signIn('author');
        self::assertFalse($stage->appeals->mayResolve($appeal));
        self::assertNull($stage->appeals->find($appeal->id));
        self::assertSame([], $stage->appeals->open(10));
        self::assertSame(0, $stage->appeals->countOpen());
        self::assertRefused(ModerationRefused::class, 'Only a moderator resolves an appeal.', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));

        self::assertSame([['1', DecisionAction::Remove]], $stage->posts->applied, 'nothing was restored');
        self::assertTrue($stage->appealRepository->find($appeal->id)?->isOpen());
        self::assertRefused(ModerationRefused::class, 'No such appeal.', static fn (): Appeal => $stage->appeals->resolve('01890a5d-ac96-774b-bcce-b302099a8057', AppealOutcome::Upheld, 'No.'));
    }

    public function testAnUpheldDecisionOrAReversedWarningChangesNothing(): void
    {
        [$stage, $hidden] = $this->decided(DecisionAction::Hide);
        $stage->people->signIn('mod-1', $stage->moderator);
        $warning = $stage->reasoned->decide(TargetReference::of('forum.post', '1'), DecisionAction::Warn, grounds: new Grounds('spam', 'Ads'));
        $stage->people->signIn('author');
        $first = $stage->appeals->file($hidden->id, 'Wrong.');
        $second = $stage->appeals->file($warning->id, 'Wrong too.');

        $stage->people->signIn('admin-1', $stage->administrator);
        self::assertRefused(InvalidModeration::class, 'The answer to an appeal tells the member why.', static fn (): Appeal => $stage->appeals->resolve($first->id, AppealOutcome::Upheld, '  '));
        self::assertSame(AppealOutcome::Upheld, $stage->appeals->resolve($first->id, AppealOutcome::Upheld, 'It stands.')->outcome);
        self::assertSame(AppealOutcome::Reversed, $stage->appeals->resolve($second->id, AppealOutcome::Reversed, 'The warning is lifted.')->outcome);

        self::assertSame([['1', DecisionAction::Hide]], $stage->posts->applied);
        self::assertCount(2, $stage->decisionRepository->on($hidden->target), 'no restoration is recorded');
    }

    public function testOnlyTheAuthorAppealsARestrictionWithinTheWindow(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $second = $stage->reasoned->decide(TargetReference::of('forum.post', '1'), DecisionAction::Warn, grounds: new Grounds('spam', 'Ads'));
        $stage->people->signOut();
        self::assertFalse($stage->appeals->mayFile($decision->id));
        self::assertRefused(ModerationRefused::class, 'Only a signed-in member appeals a decision.', static fn (): Appeal => $stage->appeals->file($decision->id, 'Wrong.'));

        $stage->people->signIn('m-1');
        self::assertFalse($stage->appeals->mayFile($decision->id));
        self::assertRefused(ModerationRefused::class, 'only the decisions on their own content', static fn (): Appeal => $stage->appeals->file($decision->id, 'Wrong.'));
        self::assertRefused(ModerationRefused::class, 'only the decisions on their own content', static fn (): Appeal => $stage->appeals->file('01890a5d-ac96-774b-bcce-b302099a8057', 'Wrong.'));
        self::assertFalse($stage->appeals->mayFile('01890a5d-ac96-774b-bcce-b302099a8057'));

        $stage->people->signIn('mod-1', $stage->moderator);
        $approved = $stage->decisions->decide(TargetReference::of('forum.post', '1'), DecisionAction::Dismiss);
        $anonymous = $stage->reasoned->decide(TargetReference::of('forum.post', '2'), DecisionAction::Hide);
        $stage->people->signIn('author');
        self::assertFalse($stage->appeals->mayFile($approved->id));
        self::assertRefused(ModerationRefused::class, 'Only a decision that restricts the author is appealed.', static fn (): Appeal => $stage->appeals->file($approved->id, 'Wrong.'));
        self::assertFalse($stage->appeals->mayFile($anonymous->id), 'a content without an author has nobody to appeal');
        self::assertRefused(InvalidModeration::class, 'An appeal says why the decision is contested.', static fn (): Appeal => $stage->appeals->file($decision->id, ' '));
        self::assertNull($stage->appeals->forDecision($decision->id), 'a refused appeal keeps nothing');

        $stage->clock->sleep(183 * 86400);
        self::assertTrue($stage->appeals->mayFile($decision->id), 'the last moment of the window is in it');
        self::assertSame($second->id, $stage->appeals->file($second->id, 'Just in time.')->decisionId, 'an appeal on the last moment is taken');
        $stage->clock->sleep(1);
        self::assertFalse($stage->appeals->mayFile($decision->id));
        self::assertRefused(ModerationRefused::class, 'A decision is appealed within 183 days.', static fn (): Appeal => $stage->appeals->file($decision->id, 'Late.'));
        self::assertSame(183, $stage->appeals->windowDays());
    }

    public function testAppealsWithoutEvents(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $appeals = new Appeals($stage->appealRepository, $stage->decisionRepository, new ModerationTargets([$stage->posts]), $stage->people, $stage->people, $stage->clock);
        $stage->events->events = [];
        $stage->people->signIn('author');

        $appeal = $appeals->file($decision->id, 'Wrong.');
        $stage->people->signIn('admin-1', $stage->administrator);

        self::assertSame(AppealOutcome::Reversed, $appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.')->outcome);
        self::assertSame([], $stage->events->events);
        self::assertSame(DecisionAction::Restore, $stage->decisionRepository->on($decision->target)[0]->action);
    }

    public function testAFailedRestorationLeavesTheAppealOpen(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $stage->people->signIn('author');
        $appeal = $stage->appeals->file($decision->id, 'Wrong.');
        $stage->posts->failure = new RuntimeException('storage down');
        $stage->people->signIn('admin-1', $stage->administrator);

        self::assertRefused(RuntimeException::class, 'storage down', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));
        self::assertTrue($stage->appealRepository->find($appeal->id)?->isOpen());
        self::assertCount(1, $stage->decisionRepository->on($decision->target));
    }

    public function testAnotherReviewerResolvedItFirst(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $stage->people->signIn('author');
        $appeal = $stage->appeals->file($decision->id, 'Wrong.');
        $stage->appealRepository->resolve($appeal->resolve(AppealOutcome::Upheld, MemberId::of('admin-2'), 'administrator', 'No.', $stage->clock->now()));
        // The appeal as the reviewer read it, before the other reviewer kept their outcome.
        $stale = new StaleAppeals($stage->appealRepository, $appeal);
        $appeals = new Appeals($stale, $stage->decisionRepository, new ModerationTargets([$stage->posts]), $stage->people, $stage->people, $stage->clock);
        $stage->people->signIn('admin-1', $stage->administrator);

        self::assertRefused(ModerationRefused::class, 'Another reviewer resolved the appeal first.', static fn (): Appeal => $appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Yes.'));
        self::assertSame(AppealOutcome::Upheld, $stage->appealRepository->find($appeal->id)?->outcome);
        self::assertCount(1, $stage->decisionRepository->on($decision->target), 'no restoration is recorded');
        self::assertRefused(InvalidModeration::class, 'already resolved', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Yes.'));
    }

    public function testAppealsOfAGoneTargetOrDecision(): void
    {
        [$stage, $decision] = $this->decided(DecisionAction::Hide);
        $stage->people->signIn('author');
        $appeal = $stage->appeals->file($decision->id, 'Wrong.');
        $stage->connection->executeStatement('DELETE FROM phil_moderation_decision');
        $stage->people->signIn('admin-1', $stage->administrator);

        self::assertFalse($stage->appeals->mayResolve($appeal));
        self::assertRefused(ModerationRefused::class, 'The decision of the appeal is gone.', static fn (): Appeal => $stage->appeals->resolve($appeal->id, AppealOutcome::Reversed, 'Sorry.'));
        self::assertNull($stage->appeals->decisionOf($appeal));
        self::assertSame($appeal->id, $stage->appeals->find($appeal->id)?->id);
    }

    /**
     * A decision of a moderator on the author's post, kept out of the public journal.
     *
     * @return array{Stage, Decision}
     */
    private function decided(DecisionAction $action): array
    {
        $stage = new Stage(sandboxTypes: []);
        $stage->posts->contents['1'] = new TargetView('A post', author: MemberId::of('author'));
        $stage->people->signIn('mod-1', $stage->moderator);
        $decision = $stage->reasoned->decide(TargetReference::of('forum.post', '1'), $action, public: false, grounds: new Grounds('spam', 'Ads'));

        return [$stage, $decision];
    }
}
