<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Http;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\AvailabilityException;
use Phil\Availability\Exception\InvalidDay;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Infrastructure\Form\DayHoursText;
use Phil\AvailabilityBundle\Infrastructure\Form\SpecialDatesInput;
use Phil\AvailabilityBundle\Infrastructure\Form\SpecialDatesType;
use Phil\OpeningHours\Exception\OpeningHoursException;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The days with hours of their own of a resource, from today, and the form that sets them.
 */
final readonly class DatesController
{
    public function __construct(
        private Pages $pages,
        private SpecialDates $dates,
        private DateRepository $stored,
        private FormFactoryInterface $forms,
        private ClockInterface $clock,
    ) {
    }

    public function dates(Request $request, string $resource): Response
    {
        $entered = $this->pages->resource($resource);
        $input = new SpecialDatesInput();
        $form = $this->forms->create(SpecialDatesType::class, $input)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->set($form, $input, $entered)) {
            return $this->pages->redirect('phil_availability_dates', ['resource' => $entered->id, 'saved' => 'dates']);
        }

        $dates = $this->stored->between($entered->id, CalendarDays::of($this->clock->now(), $entered->timezone()), CalendarDays::LAST);
        $page = Pages::paginate($request, \count($dates));

        return $this->pages->render('dates', [
            'resource' => $entered,
            'dates' => \array_slice($dates, $page['offset'], Pages::LINES),
            'total' => \count($dates),
            'saved' => Pages::saved($request, ['dates', 'date_removed']),
        ] + $page, $form);
    }

    public function delete(Request $request, string $resource, string $day): Response
    {
        $entered = $this->pages->resource($resource);
        $this->pages->check($request);

        try {
            CalendarDays::check($day);
        } catch (InvalidDay) {
            throw new NotFoundHttpException();
        }

        $this->dates->remove($entered->id, $day);

        return $this->pages->redirect('phil_availability_dates', ['resource' => $entered->id, 'saved' => 'date_removed']);
    }

    /**
     * @param FormInterface<SpecialDatesInput> $form
     */
    private function set(FormInterface $form, SpecialDatesInput $input, BookableResource $resource): bool
    {
        $typed = trim($input->hours ?? '');

        if ($input->closed === ('' !== $typed)) {
            $this->pages->refuse($form->get('hours'), $input->closed ? 'error.closed_with_hours' : 'error.no_hours');

            return false;
        }

        try {
            $this->dates->set($resource->id, $input->firstDay ?? '', $input->lastDay ?? $input->firstDay ?? '', DayHoursText::parse($typed));

            return true;
        } catch (OpeningHoursException) {
            $this->pages->refuse($form->get('hours'), 'error.hours');
        } catch (InvalidDay) {
            $this->pages->refuse($form->get('lastDay'), 'error.last_day');
        } catch (InvalidStoredValue) {
            $this->pages->refuse($form->get('lastDay'), 'error.too_many_days', ['max' => SpecialDates::MAX_DAYS]);
        } catch (AvailabilityException) {
            $this->pages->refuse($form->get('hours'), 'error.hours');
        }

        return false;
    }
}
