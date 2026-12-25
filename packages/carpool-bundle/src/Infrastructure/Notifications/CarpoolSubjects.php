<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Notifications;

use Override;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\NotificationsBundle\Application\Contract\SubjectResolver;
use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Says what a notification of the carpool is about when it is shown: the ride by its neighbourhood, never its meeting
 * point, or the event, and their pages when the routes of the bundle are imported. A ride deleted since has no label.
 */
final readonly class CarpoolSubjects implements SubjectResolver
{
    public function __construct(
        private CarpoolRepository $repository,
        private TranslatorInterface $translator,
        private ?UrlGeneratorInterface $urls = null,
    ) {
    }

    #[Override]
    public function resolve(SubjectReference $subject, ?string $locale): ?ResolvedSubject
    {
        return match ($subject->type) {
            CarpoolNotifier::RIDE => $this->ride($subject->id, $locale),
            CarpoolNotifier::EVENT => $this->event($subject->id),
            default => null,
        };
    }

    private function ride(string $id, ?string $locale): ?ResolvedSubject
    {
        $ride = $this->repository->ride($id);
        $event = $ride instanceof Ride ? $this->repository->event($ride->event) : null;

        if (!$ride instanceof Ride || !$event instanceof CarpoolEvent) {
            return null;
        }

        return new ResolvedSubject(
            $this->translator->trans('subject.'.$ride->direction->value, ['%area%' => $ride->area()->label(), '%event%' => $event->name()], 'phil_carpool', $locale),
            $this->url('phil_carpool_ride', ['event' => $ride->event, 'ride' => $ride->id]),
        );
    }

    private function event(string $id): ?ResolvedSubject
    {
        $event = $this->repository->event($id);

        return $event instanceof CarpoolEvent ? new ResolvedSubject($event->name(), $this->url('phil_carpool_board', ['event' => $event->id])) : null;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters): ?string
    {
        try {
            return $this->urls?->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (RoutingException) {
            return null;
        }
    }
}
