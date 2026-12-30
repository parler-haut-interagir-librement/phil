<?php

declare(strict_types=1);

namespace Phil\PollBundle\Tests\Integration;

use Override;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\PollBundle\Domain\Model\Vote;
use Phil\PollBundle\Infrastructure\Doctrine\DoctrinePollRepository;
use Phil\PollBundle\Infrastructure\Doctrine\DoctrineVoteRepository;
use Phil\PollBundle\Infrastructure\Privacy\PollPrivacy;
use Phil\PollBundle\Tests\Unit\Infrastructure\Privacy\PollPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrinePollRepository::class)]
#[CoversClass(DoctrineVoteRepository::class)]
#[CoversClass(Poll::class)]
#[CoversClass(PollPrivacy::class)]
#[CoversClass(Vote::class)]
#[Group('postgresql')]
final class PostgreSqlPollPrivacyTest extends PollPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
