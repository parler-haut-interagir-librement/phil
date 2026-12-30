<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Tests\Integration;

use Override;
use Phil\MentionsBundle\Infrastructure\Doctrine\DoctrineMentionRepository;
use Phil\MentionsBundle\Infrastructure\Privacy\MentionsPrivacy;
use Phil\MentionsBundle\Tests\Unit\Infrastructure\Privacy\MentionsPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineMentionRepository::class)]
#[CoversClass(MentionsPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlMentionsPrivacyTest extends MentionsPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
