<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Moderation;

use Override;
use Phil\ModerationBundle\Application\Contract\TrustedHiders;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLevels;

/**
 * The trusted hiders of phil/moderation-bundle: the members whose trust level opens the privilege `hide_content`, or
 * the one configured. An identifier the trust levels refuse is trusted with nothing.
 */
final readonly class TrustLevelsTrustedHiders implements TrustedHiders
{
    public function __construct(
        private TrustLevels $trust,
        private string $privilege = Privilege::HIDE_CONTENT,
    ) {
    }

    #[Override]
    public function canHide(MemberId $member): bool
    {
        try {
            return $this->trust->allows($member->value, $this->privilege);
        } catch (TrustLevelsExceptionInterface) {
            return false;
        }
    }
}
