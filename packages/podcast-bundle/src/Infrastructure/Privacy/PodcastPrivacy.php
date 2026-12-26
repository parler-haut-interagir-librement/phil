<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PodcastBundle\Domain\Contract\PrivateFeedRepository;
use Phil\PodcastBundle\Domain\Event\PrivateFeedRevoked;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The bundle's part of an access or erasure request, through the contracts of `phil/privacy-bundle`: the private feeds
 * of the person, whose identifier is the one the feeds were issued to. The downloads name nobody and are not in it.
 */
final readonly class PodcastPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'podcast';

    public function __construct(
        private PrivateFeedRepository $feeds,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $feeds = array_map(static fn (PrivateFeed $feed): array => [
            'podcast' => $feed->podcast,
            'issued_at' => $feed->issuedAt->format(DateTimeInterface::ATOM),
        ], $this->feeds->ofSubscriber($subject->value));

        return [] === $feeds ? [] : ['private_feeds' => $feeds];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->feeds->ofSubscriber($subject->value) as $feed) {
            if ($this->feeds->remove($feed->id)) {
                $this->dispatcher?->dispatch(new PrivateFeedRevoked($feed->podcast, $feed->subscriber));
            }
        }

        return ErasureReport::of(self::MODULE, [PrivateFeed::TABLE => ErasureEffect::Deleted]);
    }
}
