<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Integration\Notifications;

use Override;
use Phil\NotificationsBundle\Application\Contract\SubjectResolver;
use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Names the item of a roadmap notification by its title, with the absolute address of its page when the application
 * names the route of that page, which takes the item's `id`. A deleted item is left to the other resolvers.
 */
final readonly class RoadmapItemSubjects implements SubjectResolver
{
    public function __construct(
        private RoadmapRepositoryInterface $items,
        private ?UrlGeneratorInterface $urls = null,
        private ?string $route = null,
    ) {
    }

    #[Override]
    public function resolve(SubjectReference $subject, ?string $locale): ?ResolvedSubject
    {
        if (NotifyIdeaAuthors::SUBJECT !== $subject->type) {
            return null;
        }

        $item = $this->items->find($subject->id);

        if (!$item instanceof RoadmapItem) {
            return null;
        }

        return new ResolvedSubject($item->title(), $this->url($item));
    }

    private function url(RoadmapItem $item): ?string
    {
        if (null === $this->route || !$this->urls instanceof UrlGeneratorInterface) {
            return null;
        }

        try {
            return $this->urls->generate($this->route, ['id' => $item->id()], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RoutingException) {
            return null;
        }
    }
}
