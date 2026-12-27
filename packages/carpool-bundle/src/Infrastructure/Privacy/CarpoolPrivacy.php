<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\CarpoolBundle\Application\Rides;
use Phil\CarpoolBundle\Application\Seats;
use Phil\CarpoolBundle\Application\WaitingList;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\RideFeature;
use Phil\CarpoolBundle\Domain\Exception\NotFound;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Domain\Model\SeatRequest;
use Phil\CarpoolBundle\Domain\Model\WaitingPassenger;
use Phil\CarpoolBundle\Domain\Text;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The bundle's part of an access or erasure request, through the contracts of `phil/privacy-bundle`, the data subject
 * being the member by the identifier the carpool knows.
 *
 * The export gives the rides they offered, the seats they asked for and where they wait; never who asked them, nor the
 * meeting point of someone else's ride. The erasure cancels their rides and gives back their seats as they would have:
 * the people who counted on them are told.
 */
final readonly class CarpoolPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'carpool';

    public function __construct(
        private CarpoolRepository $repository,
        private Rides $rides,
        private Seats $seats,
        private WaitingList $waiting,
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
        return array_filter([
            'rides' => array_map($this->ride(...), $this->repository->ridesOf($subject->value)),
            'seats' => array_map(static fn (SeatRequest $request): array => [
                'event' => $request->event,
                'ride' => $request->ride,
                'seats' => $request->seats(),
                'status' => $request->status()->value,
                'asked_at' => $request->askedAt()->format(DateTimeInterface::ATOM),
            ], $this->repository->requestsOf($subject->value)),
            'waiting' => array_map(static fn (WaitingPassenger $waiting): array => [
                'event' => $waiting->event,
                'direction' => $waiting->direction->value,
                'area' => $waiting->area()->label(),
                'coordinates' => $waiting->area()->coordinates()?->toString(),
                'seats' => $waiting->seats(),
                'since' => $waiting->since()->format(DateTimeInterface::ATOM),
            ], $this->repository->waitingOf($subject->value)),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->repository->waitingOf($subject->value) as $waiting) {
            $this->unlessGone(fn (): bool => $this->waiting->leave($waiting->event, $waiting->direction, $subject->value));
        }

        foreach ($this->repository->requestsOf($subject->value) as $request) {
            $this->unlessGone(fn () => $this->seats->withdraw($request->id, $subject->value));
            // withdraw() does not find a request declined, be it since it was listed: it would stay under their name.
            $this->unlessGone(fn () => $this->seats->forget($request->id));
        }

        foreach ($this->repository->ridesOf($subject->value) as $ride) {
            $this->unlessGone(fn () => $this->rides->cancel($ride->id, $subject->value));
        }

        return ErasureReport::of(self::MODULE, [
            Ride::TABLE => ErasureEffect::Deleted,
            SeatRequest::TABLE => ErasureEffect::Deleted,
            WaitingPassenger::TABLE => ErasureEffect::Deleted,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ride(Ride $ride): array
    {
        return [
            'event' => $ride->event,
            'direction' => $ride->direction->value,
            'departs_at' => $ride->departsAt(Text::timezone('UTC'))->format(DateTimeInterface::ATOM),
            'area' => $ride->area()->label(),
            'coordinates' => $ride->area()->coordinates()?->toString(),
            'meeting_point' => $ride->meetingPoint(),
            'seats' => $ride->seats(),
            'kilometers' => $ride->kilometers(),
            'contribution' => $ride->contribution()->toDecimal().' '.$ride->contribution()->currency->code,
            'features' => array_map(static fn (RideFeature $feature): string => $feature->value, $ride->features()),
            'offered_at' => $ride->offeredAt()->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param callable(): mixed $work
     */
    private function unlessGone(callable $work): void
    {
        try {
            $work();
        } catch (NotFound) {
            // Removed already, by the step before or by someone else since it was listed: it is what was asked.
        }
    }
}
