<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Security;

use Override;
use Phil\CarpoolBundle\Application\Contract\EventAccess;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Asks the voters of the application, with the event as their subject. Without a voter for these two attributes, nobody
 * gets in.
 */
final readonly class VotedEventAccess implements EventAccess
{
    public const string JOIN = 'PHIL_CARPOOL_JOIN';

    public const string TEAM = 'PHIL_CARPOOL_TEAM';

    public function __construct(
        private ?AuthorizationCheckerInterface $authorization = null,
    ) {
    }

    #[Override]
    public function takesPart(CarpoolEvent $event, string $member): bool
    {
        return $this->authorization?->isGranted(self::JOIN, $event) ?? false;
    }

    #[Override]
    public function isTeam(CarpoolEvent $event, string $member): bool
    {
        return $this->authorization?->isGranted(self::TEAM, $event) ?? false;
    }
}
