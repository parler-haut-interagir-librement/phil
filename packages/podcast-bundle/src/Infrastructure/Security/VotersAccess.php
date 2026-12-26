<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Security;

use Override;
use Phil\PodcastBundle\Application\Contract\SubscriberAccess;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Asks the voters of the application, on the podcast. Without a voter that knows the attribute, nobody is a subscriber.
 */
final readonly class VotersAccess implements SubscriberAccess
{
    public const string ATTRIBUTE = 'PHIL_PODCAST_LISTEN';

    public function __construct(
        private ?AuthorizationCheckerInterface $checker = null,
    ) {
    }

    #[Override]
    public function isSubscriber(Podcast $podcast): bool
    {
        return $this->checker?->isGranted(self::ATTRIBUTE, $podcast) ?? false;
    }
}
