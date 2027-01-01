<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DirectoryBundle\Domain\Enum\ClaimStatus;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Domain\ValueObject\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListingClaim::class)]
#[CoversClass(Listing::class)]
#[CoversClass(ListingDimension::class)]
#[CoversClass(Words::class)]
#[CoversClass(ListingRefused::class)]
final class ListingClaimTest extends TestCase
{
    public function testAClaimWaitsThenIsAnsweredOnce(): void
    {
        $listing = ListingId::generate();
        $claim = new ListingClaim($listing, 'grace', Words::of('La preuve'), new DateTimeImmutable('2027-01-01 12:00', new DateTimeZone('America/Toronto')));
        self::assertSame([$listing, 'grace', ClaimStatus::Pending, 'La preuve', null, null], [$claim->listing(), $claim->claimant(), $claim->status(), $claim->proof(), $claim->reason(), $claim->decidedAt()]);
        self::assertSame('2027-01-01T17:00:00+00:00', $claim->askedAt()->format('c'));

        $claim->refuse(Words::of('Non.'), new DateTimeImmutable('2027-01-02 12:00', new DateTimeZone('America/Toronto')));
        self::assertSame([ClaimStatus::Refused, false, null, 'Non.'], [$claim->status(), $claim->isPending(), $claim->proof(), $claim->reason()]);
        self::assertSame('2027-01-02T17:00:00+00:00', $claim->decidedAt()?->format('c'));

        $claim->askAgain(Words::of('Mieux'), new DateTimeImmutable('2027-01-03 12:00', new DateTimeZone('America/Toronto')));
        self::assertSame([true, 'Mieux', null, null, '2027-01-03T17:00:00+00:00'], [$claim->isPending(), $claim->proof(), $claim->reason(), $claim->decidedAt(), $claim->askedAt()->format('c')]);

        $claim->accept(new DateTimeImmutable('2027-01-04'));
        self::assertSame([ClaimStatus::Accepted, null, null], [$claim->status(), $claim->proof(), $claim->reason()]);

        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('This claim is already decided.');
        $claim->refuse(Words::of('Trop tard'), new DateTimeImmutable('2027-01-05'));
    }

    public function testAClaimThatWaitsIsNotAskedAgain(): void
    {
        $claim = new ListingClaim(ListingId::generate(), 'grace', Words::of('La preuve'), new DateTimeImmutable('2027-01-01'));
        $this->expectException(ListingRefused::class);
        $claim->askAgain(Words::of('Encore'), new DateTimeImmutable('2027-01-02'));
    }

    public function testWordsAreKeptAsWrittenWithinTheirBounds(): void
    {
        self::assertSame("Une ligne\n\tet une autre\nencore", Words::of("  Une ligne\r\n\tet une autre\rencore \n")->text);
        self::assertSame(2000, mb_strlen(Words::of('  '.str_repeat('é', 2000)."\n")->text));
        self::assertNull(Words::problem('  '.str_repeat('é', 2000)), 'What surrounds the text is not kept.');
        self::assertNull(Words::problem(str_repeat("é\r\n", 999).'éé'), 'A line break counts once, however the browser sends it.');
    }

    #[TestWith(['', 'empty'])]
    #[TestWith([" \r\n\t", 'empty'])]
    #[TestWith(["a\0b", 'unreadable'])]
    #[TestWith(["a\x7Fb", 'unreadable'])]
    #[TestWith(["\xFF", 'unreadable'])]
    #[TestWith(["a\n\x1B", 'unreadable'])]
    public function testWordsThatCannotBeKeptAreRefused(string $text, string $problem): void
    {
        self::assertSame($problem, Words::problem($text));
        $this->expectException(ListingRefused::class);
        $this->expectExceptionMessageIsOrContains('this is '.$problem);
        Words::of($text);
    }

    public function testWordsTooLongAreRefused(): void
    {
        self::assertSame('long', Words::problem(str_repeat('é', 2001)));
    }

    public function testAListingIsHandedOver(): void
    {
        $listing = new Listing();
        $listing->assign('podcast', 'ada');
        $listing->addEditor('grace');
        $listing->addEditor('bob');

        $listing->handOver('grace');
        self::assertSame(['grace', ['bob', 'ada']], [$listing->author(), $listing->editors()]);
        $listing->handOver('grace');
        self::assertSame(['grace', ['bob', 'ada']], [$listing->author(), $listing->editors()], 'To its own author, nothing changes.');

        $listing->forget('grace');
        $listing->handOver('eve');
        self::assertSame(['eve', ['bob', 'ada']], [$listing->author(), $listing->editors()]);

        $this->expectException(ListingRefused::class);
        $listing->handOver('');
    }

    public function testAListingIsHiddenAndConfirmed(): void
    {
        $listing = new Listing();
        self::assertSame([false, null], [$listing->isHidden(), $listing->confirmedAt()]);
        $listing->hide();
        self::assertTrue($listing->isHidden());
        $listing->unhide();
        self::assertFalse($listing->isHidden());
        $listing->confirm(new DateTimeImmutable('2027-01-01 20:00', new DateTimeZone('America/Toronto')));
        self::assertSame('2027-01-02T01:00:00+00:00', $listing->confirmedAt()?->format('c'));
    }
}
