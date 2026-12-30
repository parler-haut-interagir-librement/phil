<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Integration\Privacy;

use Override;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use Phil\QaBundle\Integration\Privacy\QaPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineQuestionRepository::class)]
#[CoversClass(QaPrivacy::class)]
final class QaPrivacyTest extends QaPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
