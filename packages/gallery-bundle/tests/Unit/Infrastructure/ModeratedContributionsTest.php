<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\GalleryBundle\Infrastructure\Moderation\GalleryModerationTarget;
use Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions;
use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\ModerationBundle\Application\Contract\SandboxPolicy;
use Phil\ModerationBundle\Application\Contract\WordScreen;
use Phil\ModerationBundle\Application\ModerationTargets;
use Phil\ModerationBundle\Application\NoCurrentMember;
use Phil\ModerationBundle\Application\Reasons;
use Phil\ModerationBundle\Application\Reports;
use Phil\ModerationBundle\Application\Screening;
use Phil\ModerationBundle\Application\ScreeningVerdict;
use Phil\ModerationBundle\Application\Submissions;
use Phil\ModerationBundle\Domain\Contract\ReportRepository;
use Phil\ModerationBundle\Domain\ValueObject\Report;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ModeratedContributions::class)]
final class ModeratedContributionsTest extends TestCase
{
    /** @var list<Report> */
    private array $reports = [];

    /** @var list<string> */
    private array $screened = [];

    /**
     * @return iterable<string, array{ScreeningVerdict, bool, bool}>
     */
    public static function verdicts(): iterable
    {
        yield 'allowed' => [ScreeningVerdict::Allow, false, true];
        yield 'flagged' => [ScreeningVerdict::Flag, false, true];
        yield 'held by the words' => [ScreeningVerdict::Hold, false, true];
        yield 'held by the sandbox' => [ScreeningVerdict::Allow, true, true];
        yield 'blocked' => [ScreeningVerdict::Block, false, false];
    }

    #[DataProvider('verdicts')]
    public function testEachVerdict(ScreeningVerdict $verdict, bool $sandbox, bool $admitted): void
    {
        self::assertSame($admitted, new ModeratedContributions($this->submissions($verdict, $sandbox))->admits($this->photo('Day one'), 'ana'));
        self::assertSame(['Day one'], $this->screened);
    }

    public function testTheReportNamesThePhotoAndItsAuthor(): void
    {
        new ModeratedContributions($this->submissions(ScreeningVerdict::Hold, false))->admits($this->photo('Day one'), 'ana');

        self::assertCount(1, $this->reports);
        self::assertSame(GalleryModerationTarget::TYPE, $this->reports[0]->target->type);
        self::assertSame('0192f3c4-1d2e-7a3b-8c4d-000000000001', $this->reports[0]->target->id);
    }

    public function testAPhotoWithoutACaptionIsNotRead(): void
    {
        self::assertTrue(new ModeratedContributions($this->submissions(ScreeningVerdict::Block, false))->admits($this->photo(null), 'ana'));
        self::assertSame([], $this->screened);
    }

    private function submissions(ScreeningVerdict $verdict, bool $sandbox): Submissions
    {
        $reports = self::createStub(ReportRepository::class);
        $reports->method('add')->willReturnCallback(function (Report $report): void {
            $this->reports[] = $report;
        });
        $words = self::createStub(WordScreen::class);
        $words->method('screen')->willReturnCallback(function (string $text) use ($verdict): Screening {
            $this->screened[] = $text;

            return new Screening($verdict, $text);
        });
        $policy = self::createStub(SandboxPolicy::class);
        $policy->method('holds')->willReturn($sandbox);

        return new Submissions(new Reports($reports, new ModerationTargets([]), new Reasons(), new NoCurrentMember(), new MockClock()), $words, $policy);
    }

    private function photo(?string $caption): Photo
    {
        $photo = new Photo('0192f3c4-1d2e-7a3b-8c4d-000000000001', '0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d', MediaId::fromString('0192f3c4-1d2e-7a3b-8c4d-00000000000a'), 0, 'ana', new DateTimeImmutable());
        $photo->describe($caption, null, null);

        return $photo;
    }
}
