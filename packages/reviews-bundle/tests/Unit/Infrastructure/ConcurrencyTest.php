<?php

declare(strict_types=1);

namespace Phil\ReviewsBundle\Tests\Unit\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\ReviewsBundle\Application\ErasureMode;
use Phil\ReviewsBundle\Application\Event\ReviewPublished;
use Phil\ReviewsBundle\Application\Reviews;
use Phil\ReviewsBundle\Domain\Exception\DuplicateReview;
use Phil\ReviewsBundle\Domain\Exception\ReviewRefused;
use Phil\ReviewsBundle\Domain\Exception\StaleReview;
use Phil\ReviewsBundle\Domain\Model\Review;
use Phil\ReviewsBundle\Domain\ValueObject\Compensation;
use Phil\ReviewsBundle\Domain\ValueObject\ReviewContent;
use Phil\ReviewsBundle\Domain\ValueObject\ReviewId;
use Phil\ReviewsBundle\Infrastructure\Doctrine\Columns;
use Phil\ReviewsBundle\Infrastructure\Doctrine\DbalRatingRepository;
use Phil\ReviewsBundle\Infrastructure\Doctrine\DbalReviewRepository;
use Phil\ReviewsBundle\Infrastructure\Privacy\ReviewPrivacy;
use Phil\ReviewsBundle\Tests\Unit\Fixture\InterruptedReviews;
use Phil\ReviewsBundle\Tests\Unit\Fixture\StaleReviews;
use Phil\ReviewsBundle\Tests\Unit\Fixture\Store;
use Phil\ReviewsBundle\Tests\Unit\Fixture\UnchangedRowsConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Two requests at the same moment, as two connections to one SQLite file: the unique constraints decide who writes a
 * review or a vote, and the ratings computed in any order come to the same.
 */
#[CoversClass(DbalReviewRepository::class)]
#[CoversClass(DbalRatingRepository::class)]
#[CoversClass(Reviews::class)]
#[CoversClass(ReviewPrivacy::class)]
final class ConcurrencyTest extends TestCase
{
    private string $path;

    private Store $first;

    private Store $second;

    #[Override]
    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'phil-reviews-');
        self::assertIsString($path);
        $this->path = $path;
        Store::create($this->connection());
        $this->first = new Store($this->connection());
        $second = $this->connection();
        $this->second = new Store($second, new StaleReviews(new DbalReviewRepository($second)), $this->first->clock);
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->path);
    }

    public function testTwoRequestsWritingOneReviewLeaveOne(): void
    {
        $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));

        try {
            $this->second->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(1));
            self::fail('The second request wrote a second review.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('You reviewed this subject already: change your review instead.', $reviewRefused->getMessage());
            self::assertInstanceOf(DuplicateReview::class, $reviewRefused->getPrevious());
        }

        self::assertSame(1, $this->second->reviews->count(Store::game()));
        self::assertSame(4, $this->second->ratings->summary(Store::game())->sum);
    }

    public function testTwoVotesOfOneMemberLeaveOne(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));

        $this->first->reviews->vote($review->id, Store::member('bob'), true);
        $this->second->reviews->vote($review->id, Store::member('bob'), false);
        $this->second->reviews->vote($review->id, Store::member('cy'), true);

        self::assertSame(2, Columns::int($this->first->connection->fetchOne('SELECT COUNT(*) FROM phil_review_vote')));
        self::assertSame(1, $this->first->reviews->get($review->id)?->helpful());
        self::assertSame(1, $this->first->reviews->get($review->id)->unhelpful());
        self::assertFalse($this->first->reviews->voteOf($review->id, Store::member('bob')));
    }

    public function testAVoteInsideATransactionOfTheCallerLeavesItUsable(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $this->first->reviews->vote($review->id, Store::member('bob'), true);

        $this->first->connection->transactional(function () use ($review): void {
            $this->first->reviews->vote($review->id, Store::member('bob'), false);
            $this->first->reviews->vote($review->id, Store::member('cy'), false);
        });

        self::assertSame(2, $this->first->reviews->get($review->id)?->unhelpful());
        self::assertSame(0, $this->first->reviews->get($review->id)->helpful());
    }

    public function testTheRatingsComputedInAnyOrderComeToTheSame(): void
    {
        $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4, ['rules' => 2]));
        // Written by the second request, whose computation comes after the first one's.
        $this->second->repository->add(Review::write(ReviewId::generate(), Store::game(), Store::member('bob'), new ReviewContent(2, ['rules' => 4]), Compensation::none(), $this->first->clock->now()));
        $first = $this->first->ratings->recompute(Store::game());
        $second = $this->second->ratings->recompute(Store::game());

        self::assertSame(2, $first->count);
        self::assertSame(6, $first->sum);
        self::assertSame(3.0, $first->criteria['rules']->mean);
        self::assertEquals($first, $second);
        self::assertEquals($first, $this->first->ratings->recompute(Store::game()));
        self::assertSame(4, Columns::int($this->first->connection->fetchOne('SELECT version FROM phil_review_subject')));
    }

    public function testAComputationTakesARowThatAnotherCreatedMeanwhile(): void
    {
        $unchanged = new Store(UnchangedRowsConnection::on($this->path), clock: $this->first->clock);

        $unchanged->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $unchanged->reviews->write(Store::game(), Store::member('bob'), new ReviewContent(2));
        $unchanged->ratings->suspend(Store::game(), true);

        $summary = $unchanged->ratings->summary(Store::game());
        self::assertSame(2, $summary->count);
        self::assertSame(6, $summary->sum);
        self::assertTrue($summary->suspended);
        self::assertSame(1, Columns::int($unchanged->connection->fetchOne('SELECT COUNT(*) FROM phil_review_subject')));
        // Created by the first computation; the second one and the suspension each update it, are told of no row, try an
        // insert the key refuses, and update it again.
        self::assertSame(5, Columns::int($unchanged->connection->fetchOne('SELECT version FROM phil_review_subject')));
    }

    public function testAnEditDoesNotPublishAReviewWithdrawnMeanwhile(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4, ['rules' => 2]));
        $late = $this->interrupted(fn (): Review => $this->first->reviews->withdraw($review->id, 'spam'));

        try {
            $late->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1, ['rules' => 1]));
            self::fail('The edit went over the withdrawal.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('Only a published review of yours can be changed.', $reviewRefused->getMessage());
        }

        $kept = $this->kept($review->id);
        self::assertFalse($kept->isPublished());
        self::assertSame('spam', $kept->removalCriterion());
        self::assertSame(['rules' => 2], $kept->content()->criteria);
        self::assertSame(0, $this->first->ratings->summary(Store::game())->count);
        self::assertSame([], $late->events->events);
    }

    public function testAWithdrawalKeepsTheTextEditedMeanwhile(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $late = $this->interrupted(fn (): Review => $this->first->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1, body: 'Edited')));

        $late->reviews->withdraw($review->id, 'spam');

        self::assertFalse($this->kept($review->id)->isPublished());
        self::assertSame('Edited', $this->kept($review->id)->content()->body);
        self::assertCount(1, $late->events->events);
    }

    /**
     * @param callable(Reviews, ReviewId): Review $change
     */
    #[DataProvider('changes')]
    public function testAnyChangeKeepsTheOneMadeMeanwhile(bool $withdrawn, callable $change): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));

        if ($withdrawn) {
            $this->first->reviews->withdraw($review->id, 'spam');
        }

        $this->first->responders->members = ['shop'];
        $late = $this->interrupted(function () use ($review): void {
            $this->first->connection->executeStatement("UPDATE phil_review SET title = 'Meanwhile', version = version + 1 WHERE id = ?", [$review->id->value]);
        });
        $late->responders->members = ['shop'];

        $changed = $change($late->reviews, $review->id);

        self::assertSame('Meanwhile', $this->kept($review->id)->content()->title);
        self::assertSame($changed->status(), $this->kept($review->id)->status());
        self::assertEquals($changed->response(), $this->kept($review->id)->response());
        self::assertEquals($changed->contest(), $this->kept($review->id)->contest());
    }

    /**
     * @return iterable<string, array{bool, callable(Reviews, ReviewId): Review}>
     */
    public static function changes(): iterable
    {
        yield 'a response' => [false, static fn (Reviews $reviews, ReviewId $id): Review => $reviews->respond($id, Store::member('shop'), 'Thanks')];
        yield 'the end of a response' => [false, static fn (Reviews $reviews, ReviewId $id): Review => $reviews->removeResponse($id, Store::member('shop'))];
        yield 'a hold' => [false, static fn (Reviews $reviews, ReviewId $id): Review => $reviews->hold($id)];
        yield 'a contest' => [true, static fn (Reviews $reviews, ReviewId $id): Review => $reviews->contest($id, Store::member('ada'), 'Evidence')];
        yield 'a publication' => [true, static fn (Reviews $reviews, ReviewId $id): Review => $reviews->publish($id)];
    }

    public function testAResponseIsRefusedToAReviewWithdrawnMeanwhile(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $late = $this->interrupted(fn (): Review => $this->first->reviews->hold($review->id));
        $late->responders->members = ['shop'];

        try {
            $late->reviews->respond($review->id, Store::member('shop'), 'Thanks');
            self::fail('The response went over the withdrawal.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('This review is not published.', $reviewRefused->getMessage());
        }

        self::assertTrue($this->kept($review->id)->isHeld());
    }

    public function testAContestSettledMeanwhileIsNotSettledAgain(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $this->first->reviews->withdraw($review->id, 'spam');
        $this->first->reviews->contest($review->id, Store::member('ada'), 'Evidence');

        $late = $this->interrupted(fn (): Review => $this->first->reviews->settleContest($review->id, false));

        try {
            $late->reviews->settleContest($review->id, true);
            self::fail('The contest was settled twice.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('No contest of this review is open.', $reviewRefused->getMessage());
        }

        self::assertFalse($this->kept($review->id)->isPublished());
    }

    public function testEachSaveGivesTheNextVersionAndAnUnchangedReviewIsNotSaved(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        self::assertSame(0, $review->version);
        self::assertSame(0, $this->kept($review->id)->version);

        $this->first->reviews->hold($review->id);
        self::assertSame(1, $this->kept($review->id)->version);

        $this->first->reviews->publish($review->id);
        self::assertSame(2, $this->kept($review->id)->version);

        self::assertTrue($this->first->reviews->publish($review->id)->isPublished());
        self::assertSame(2, $this->kept($review->id)->version);
    }

    public function testAReviewPublishedMeanwhileIsNotAnnouncedTwice(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $this->first->reviews->hold($review->id);
        $late = $this->interrupted(fn (): Review => $this->first->reviews->publish($review->id));

        self::assertTrue($late->reviews->publish($review->id)->isPublished());
        self::assertSame([], $late->events->events);
        self::assertContainsOnlyInstancesOf(ReviewPublished::class, \array_slice($this->first->events->events, -1));
    }

    public function testAnEditDoesNotBringBackAnAuthorErasedMeanwhile(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4, body: 'Body'));
        $late = $this->interrupted(fn (): mixed => $this->privacy($this->first)->erase(DataSubject::fromString('ada')));

        try {
            $late->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1, body: 'Again'));
            self::fail('The edit went over the erasure.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('Only the author changes a review.', $reviewRefused->getMessage());
        }

        self::assertNull($this->kept($review->id)->author());
        self::assertNull($this->kept($review->id)->content()->body);
    }

    public function testASaveAfterARemovalLeavesNoScore(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4, ['rules' => 2], superlatives: ['quick']));
        $late = $this->interrupted(function () use ($review): void {
            $this->first->repository->remove($review->id);
        });

        try {
            $late->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1, ['rules' => 1], superlatives: ['quick']));
            self::fail('A removed review was saved.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('This review does not exist.', $reviewRefused->getMessage());
        }

        self::assertSame(0, Columns::int($this->first->connection->fetchOne('SELECT COUNT(*) FROM phil_review_score')));
        self::assertSame(0, Columns::int($this->first->connection->fetchOne('SELECT COUNT(*) FROM phil_review_superlative')));
    }

    public function testAResponseForgottenMeanwhileDoesNotComeBack(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $this->first->responders->members = ['shop'];
        $this->first->reviews->respond($review->id, Store::member('shop'), 'Thanks');

        $late = $this->interrupted(fn (): array => $this->first->repository->forgetResponses(Store::member('shop')));

        $late->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1));

        self::assertNull($this->kept($review->id)->response());
        self::assertSame(1, $this->kept($review->id)->content()->overall);
    }

    public function testAChangeIsRefusedWhenTheReviewChangesAtEachAttempt(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $edit = fn (): Review => $this->first->reviews->edit($review->id, Store::member('ada'), new ReviewContent(3));

        $this->interrupted($edit, $edit)->reviews->edit($review->id, Store::member('ada'), new ReviewContent(1));
        self::assertSame(1, $this->kept($review->id)->content()->overall);

        $late = $this->interrupted($edit, $edit, $edit);

        try {
            $late->reviews->edit($review->id, Store::member('ada'), new ReviewContent(2));
            self::fail('The third attempt went over the other change.');
        } catch (ReviewRefused $reviewRefused) {
            self::assertSame('This review was changed at the same moment: reload the page and try again.', $reviewRefused->getMessage());
            self::assertInstanceOf(StaleReview::class, $reviewRefused->getPrevious());
            self::assertSame(0, $reviewRefused->getCode());
        }

        self::assertSame(3, $this->kept($review->id)->content()->overall);
        self::assertSame([], $late->events->events);
    }

    public function testAnErasureTakesTheReviewAsItBecame(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4, body: 'Body'));
        $edit = fn (): Review => $this->first->reviews->edit($review->id, Store::member('ada'), new ReviewContent(3, body: 'Again'));

        $this->privacy($this->interrupted($edit, $edit))->erase(DataSubject::fromString('ada'));

        self::assertNull($this->kept($review->id)->author());
        self::assertNull($this->kept($review->id)->content()->body);
        self::assertSame(3, $this->kept($review->id)->content()->overall);
    }

    public function testAnErasurePassesAReviewRemovedMeanwhile(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $late = $this->interrupted(function () use ($review): void {
            $this->first->repository->remove($review->id);
        });

        $this->privacy($late)->erase(DataSubject::fromString('ada'));

        self::assertNull($this->first->repository->get($review->id));
        self::assertSame(0, $this->first->ratings->summary(Store::game())->count);
    }

    public function testAnErasureThatCannotSaveFails(): void
    {
        $review = $this->first->reviews->write(Store::game(), Store::member('ada'), new ReviewContent(4));
        $edit = fn (): Review => $this->first->reviews->edit($review->id, Store::member('ada'), new ReviewContent(3));

        $this->expectException(StaleReview::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The review %s changed since it was read.', $review->id->value));

        $this->privacy($this->interrupted($edit, $edit, $edit))->erase(DataSubject::fromString('ada'));
    }

    /**
     * @param Closure(): mixed ...$changes made by another request, one before each save
     */
    private function interrupted(Closure ...$changes): Store
    {
        $connection = $this->connection();
        $interrupted = new InterruptedReviews(new DbalReviewRepository($connection));
        $interrupted->changes = array_values($changes);

        return new Store($connection, $interrupted, $this->first->clock);
    }

    private function kept(ReviewId $id): Review
    {
        return $this->first->repository->get($id) ?? self::fail('The review is gone.');
    }

    private function privacy(Store $store): ReviewPrivacy
    {
        return new ReviewPrivacy($store->used, $store->ratings, ErasureMode::Anonymise);
    }

    private function connection(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->path]);
    }
}
