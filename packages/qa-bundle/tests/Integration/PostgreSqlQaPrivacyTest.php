<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Integration;

use Override;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use Phil\QaBundle\Integration\Privacy\QaPrivacy;
use Phil\QaBundle\Tests\Unit\Integration\Privacy\QaPrivacyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineQuestionRepository::class)]
#[CoversClass(QaPrivacy::class)]
#[Group('postgresql')]
final class PostgreSqlQaPrivacyTest extends QaPrivacyTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
