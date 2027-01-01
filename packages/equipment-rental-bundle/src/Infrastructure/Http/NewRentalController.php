<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use DateInterval;
use DateTimeImmutable;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRentalBundle\Infrastructure\Form\RentalData;
use Phil\EquipmentRentalBundle\Infrastructure\Form\RentalType;
use Phil\Reservation\Interval;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new rental. A span refused comes with the next free one, and a button that puts it in the form.
 */
final readonly class NewRentalController
{
    public const string ROUTE = 'phil_equipment_rental_new';

    public function __construct(
        private Pages $pages,
        private FormFactoryInterface $forms,
        private Attempts $attempts,
        private Offer $offer,
        private RentalDesk $desk,
        private RentalAvailability $availability,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $this->pages->denyUnlessCounter();
        $offers = $this->offer->all();
        $data = new RentalData(Offer::withEmptyLines([]));
        $form = $this->form($data, $offers);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->pages->render('new', ['form' => $form->createView(), 'next' => null, 'none' => false]);
        }

        if ($this->isClicked($form, 'more')) {
            return $this->again($data, $offers, 5);
        }

        if ($this->isClicked($form, 'suggest')) {
            $next = $this->next($data);

            if ($next instanceof Interval) {
                [$data->start, $data->end] = [$next->start, $next->end];
            }

            return $this->again($data, $offers, 0, !$next instanceof Interval);
        }

        $rental = null;

        if ($form->isValid() && $this->attempts->run($form, 'new', function () use ($data, &$rental): void {
            $selection = $this->offer->selection($data->lines);
            $span = new Interval($data->start ?? $this->clock->now(), $data->end ?? $this->clock->now());
            $rental = $data->hold
                ? $this->desk->hold($selection, $span, (string) $data->holder, $data->reference)
                : $this->desk->book($selection, $span, (string) $data->holder, $data->reference);
        }) && $rental instanceof Rental) {
            return $this->pages->done($request, 'done.new', RentalController::ROUTE, ['id' => $rental->id]);
        }

        return $this->pages->render('new', ['form' => $form->createView(), 'next' => $this->next($data), 'none' => false], true);
    }

    /**
     * The form filled in again, without an error. The status stays that of a form to complete: Turbo leaves a page
     * unchanged when a form answers with a 200.
     *
     * @param array<string, string> $offers
     */
    private function again(RentalData $data, array $offers, int $empty, bool $none = false): Response
    {
        $data->lines = Offer::withEmptyLines($data->lines, $empty);

        return $this->pages->render('new', ['form' => $this->form($data, $offers)->createView(), 'next' => null, 'none' => $none], true);
    }

    /**
     * The next free span of the same length; null when there is none, or when the form does not say what is rented and
     * when.
     */
    private function next(RentalData $data): ?Interval
    {
        $next = null;
        // Takes the errors of the search, which nobody reads: the form of the page has its own.
        $form = $this->forms->create();

        if ($data->start instanceof DateTimeImmutable && $data->end instanceof DateTimeImmutable) {
            $span = [$data->start, $data->end];
            $this->attempts->run($form, 'new', function () use ($data, $span, &$next): void {
                $next = $this->availability->next($this->offer->selection($data->lines), new Interval(...$span));
            });
        }

        return $next;
    }

    /**
     * @param array<string, string> $offers
     *
     * @return FormInterface<RentalData>
     */
    private function form(RentalData $data, array $offers): FormInterface
    {
        if (!$data->start instanceof DateTimeImmutable) {
            $data->start = $this->nextHour();
        }

        return $this->forms->create(RentalType::class, $data, ['offers' => $offers, 'action' => $this->pages->path(self::ROUTE)]);
    }

    private function nextHour(): DateTimeImmutable
    {
        $soon = $this->clock->now()->add(new DateInterval('PT1H'));

        return $soon->setTimestamp($soon->getTimestamp() - $soon->getTimestamp() % 3600);
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function isClicked(FormInterface $form, string $button): bool
    {
        $button = $form->get($button);

        return $button instanceof ClickableInterface && $button->isClicked();
    }
}
