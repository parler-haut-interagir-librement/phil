<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Unit\Domain;

use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\ActionNotAllowed;
use Phil\IdeasBundle\Domain\Exception\ConsultationNotFound;
use Phil\IdeasBundle\Domain\Exception\IdeaNotFound;
use Phil\IdeasBundle\Domain\Exception\IdeasExceptionInterface;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Exception\SupportRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdeaStatus::class)]
#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(ConsultationNotFound::class)]
#[CoversClass(IdeaNotFound::class)]
#[CoversClass(InvalidIdea::class)]
#[CoversClass(SupportRefused::class)]
final class EnumsAndExceptionsTest extends TestCase
{
    public function testWhichStatusesAreConsidered(): void
    {
        self::assertSame(
            ['open' => true, 'under_review' => true, 'planned' => true, 'in_progress' => true, 'done' => false, 'declined' => false, 'merged' => false],
            array_combine(array_map(static fn (IdeaStatus $status): string => $status->value, IdeaStatus::cases()), array_map(static fn (IdeaStatus $status): bool => $status->isConsidered(), IdeaStatus::cases())),
        );
        self::assertSame([IdeaStatus::Planned, IdeaStatus::InProgress], IdeaStatus::roadmap());
    }

    public function testTheExceptions(): void
    {
        self::assertContainsOnlyInstancesOf(IdeasExceptionInterface::class, [ActionNotAllowed::because('a'), InvalidIdea::because('a'), SupportRefused::because('a'), IdeaNotFound::of('x'), ConsultationNotFound::of('x')]);

        self::assertSame('No idea "'.str_repeat('a', 40).'".', IdeaNotFound::of(str_repeat('a', 50))->getMessage());
        self::assertSame('No consultation "'.str_repeat('a', 40).'".', ConsultationNotFound::of(str_repeat('a', 50))->getMessage());
        self::assertSame('No idea "'.str_repeat('é', 40).'".', IdeaNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No consultation "'.str_repeat('é', 40).'".', ConsultationNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No idea "?".', IdeaNotFound::of("\xff")->getMessage());
        self::assertSame('No consultation "?".', ConsultationNotFound::of("\xff")->getMessage());
        self::assertSame('Why.', SupportRefused::because('Why.')->getMessage());
    }
}
