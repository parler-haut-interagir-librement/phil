<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use DateTimeImmutable;
use Phil\Competencies\EvidenceKind;
use Phil\Competencies\Exception\InvalidRating;
use Phil\Competencies\PriorLearningClaim;
use Phil\Competencies\Rating;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rating::class)]
#[CoversClass(PriorLearningClaim::class)]
#[CoversClass(InvalidRating::class)]
final class RatingTest extends TestCase
{
    private function at(string $instant): DateTimeImmutable
    {
        return new DateTimeImmutable($instant);
    }

    public function testARatingKeepsWhatItIsGiven(): void
    {
        $rating = new Rating('c1', 'proficient', $this->at('2026-11-27T10:00:00+00:00'), EvidenceKind::Assessment, 'attempt-9', 'teacher-2');

        self::assertSame('c1', $rating->competencyId);
        self::assertSame('proficient', $rating->level);
        self::assertSame('2026-11-27T10:00:00+00:00', $rating->ratedAt->format(\DATE_ATOM));
        self::assertSame(EvidenceKind::Assessment, $rating->evidence);
        self::assertSame('attempt-9', $rating->sourceId);
        self::assertSame('teacher-2', $rating->raterId);

        $plain = new Rating('c1', 'not-yet', $this->at('2026-11-27T10:00:00+00:00'));
        self::assertSame(EvidenceKind::Manual, $plain->evidence);
        self::assertNull($plain->sourceId);
        self::assertNull($plain->raterId);
    }

    public function testTheIdentifiersOfARatingAreChecked(): void
    {
        foreach ([
            'competency' => static fn (): Rating => new Rating('', 'l', new DateTimeImmutable()),
            'level' => static fn (): Rating => new Rating('c', '', new DateTimeImmutable()),
            'source' => static fn (): Rating => new Rating('c', 'l', new DateTimeImmutable(), EvidenceKind::Course, ''),
            'rater' => static fn (): Rating => new Rating('c', 'l', new DateTimeImmutable(), EvidenceKind::Course, null, ''),
        ] as $what => $build) {
            try {
                $build();
                self::fail('The rating is accepted.');
            } catch (InvalidRating $invalidRating) {
                self::assertSame(\sprintf('The rating is refused: the identifier of its %s is empty.', $what), $invalidRating->getMessage());
            }
        }
    }

    public function testPriorLearningNamesItsReviewer(): void
    {
        $this->expectExceptionMessageIsOrContains('a rating of prior learning names the reviewer who accepted it');

        new Rating('c', 'l', new DateTimeImmutable(), EvidenceKind::PriorLearning);
    }

    public function testAnAcceptedClaimBecomesARatingOfPriorLearning(): void
    {
        $claim = new PriorLearningClaim('claim-1', 'learner-1', 'c1', 'competent', $this->at('2026-11-01T00:00:00+00:00'), ['doc-1', 'doc-1', 'doc-2']);

        self::assertSame(['doc-1', 'doc-2'], $claim->evidenceIds);

        $rating = $claim->accept('reviewer-1', $this->at('2026-11-02T00:00:00+00:00'));

        self::assertSame('c1', $rating->competencyId);
        self::assertSame('competent', $rating->level);
        self::assertSame(EvidenceKind::PriorLearning, $rating->evidence);
        self::assertSame('claim-1', $rating->sourceId);
        self::assertSame('reviewer-1', $rating->raterId);
        self::assertSame('2026-11-02', $rating->ratedAt->format('Y-m-d'));
        self::assertSame('beginner', $claim->accept('reviewer-1', $this->at('2026-11-02T00:00:00+00:00'), 'beginner')->level);
        self::assertSame('2026-11-01', $claim->accept('reviewer-1', $this->at('2026-11-01T00:00:00+00:00'))->ratedAt->format('Y-m-d'));
    }

    public function testALearnerNeverReviewsTheirOwnClaim(): void
    {
        $claim = new PriorLearningClaim('claim-1', 'learner-1', 'c1', 'competent', $this->at('2026-11-01T00:00:00+00:00'));

        $this->expectExceptionMessageIsOrContains('a person never reviews their own claim of prior learning');

        $claim->accept('learner-1', $this->at('2026-11-02T00:00:00+00:00'));
    }

    public function testAReviewBeforeTheClaimIsRefused(): void
    {
        $claim = new PriorLearningClaim('claim-1', 'learner-1', 'c1', 'competent', $this->at('2026-11-01T00:00:00+00:00'));

        $this->expectExceptionMessageIsOrContains('a claim of prior learning is reviewed after it was submitted');

        $claim->accept('reviewer-1', $this->at('2026-10-31T23:59:59+00:00'));
    }

    public function testTheDocumentsOfAClaimAreBounded(): void
    {
        $documents = array_map(static fn (int $i): string => 'doc-'.$i, range(1, 20));

        self::assertCount(20, new PriorLearningClaim('c', 'l', 'k', 'v', new DateTimeImmutable(), $documents)->evidenceIds);

        $documents[] = 'doc-21';

        $this->expectExceptionMessageIsOrContains('a claim of prior learning holds at most 20 documents');

        new PriorLearningClaim('c', 'l', 'k', 'v', new DateTimeImmutable(), $documents);
    }

    public function testTheIdentifiersOfAClaimAreChecked(): void
    {
        foreach ([
            'claim' => static fn (): PriorLearningClaim => new PriorLearningClaim('', 'l', 'k', 'v', new DateTimeImmutable()),
            'learner' => static fn (): PriorLearningClaim => new PriorLearningClaim('c', '', 'k', 'v', new DateTimeImmutable()),
            'competency' => static fn (): PriorLearningClaim => new PriorLearningClaim('c', 'l', '', 'v', new DateTimeImmutable()),
            'claimed level' => static fn (): PriorLearningClaim => new PriorLearningClaim('c', 'l', 'k', '', new DateTimeImmutable()),
            'document' => static fn (): PriorLearningClaim => new PriorLearningClaim('c', 'l', 'k', 'v', new DateTimeImmutable(), ['']),
        ] as $what => $build) {
            try {
                $build();
                self::fail('The claim is accepted.');
            } catch (InvalidRating $invalidRating) {
                $article = 'document' === $what ? 'a' : 'the';
                self::assertSame(\sprintf('The rating is refused: the identifier of %s %s is empty.', $article, $what), $invalidRating->getMessage());
            }
        }
    }
}
