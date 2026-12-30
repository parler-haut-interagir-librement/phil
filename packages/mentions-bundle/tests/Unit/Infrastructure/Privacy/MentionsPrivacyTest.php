<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Tests\Unit\Infrastructure\Privacy;

use Override;
use Phil\MentionsBundle\Infrastructure\Doctrine\DoctrineMentionRepository;
use Phil\MentionsBundle\Infrastructure\Privacy\MentionsPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineMentionRepository::class)]
#[CoversClass(MentionsPrivacy::class)]
final class MentionsPrivacyTest extends MentionsPrivacyTestCase
{
    #[Override]
    protected function variable(): ?string
    {
        return null;
    }
}
