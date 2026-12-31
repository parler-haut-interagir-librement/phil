<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Http;

use Phil\Availability\Exception\InvalidAbsence;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Forwarder;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Application\Exception\AbsenceNotFound;
use Phil\AvailabilityBundle\Domain\Exception\InvalidStoredValue;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Infrastructure\Form\AbsenceInput;
use Phil\AvailabilityBundle\Infrastructure\Form\AbsenceType;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Reservation\Exception\InvalidInterval;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The absences: the list, the form, the page of one with what visitors read of it and the reservations to move, and its
 * removal.
 */
final readonly class AbsenceController
{
    public function __construct(
        private Pages $pages,
        private Absences $absences,
        private AbsenceRepository $stored,
        private ResourceRepository $resources,
        private Forwarder $forwarder,
        private FormFactoryInterface $forms,
        private ClockInterface $clock,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->pages->enter();
        $past = 'past' === $request->query->getString('show');
        $own = $this->pages->manages() ? null : array_map(strval(...), array_keys($this->pages->resources()));
        $now = $this->clock->now();
        $total = $this->stored->count($own, $now, $past);
        $page = Pages::paginate($request, $total);
        $lines = [];

        foreach ($this->stored->page($own, $now, $past, $page['offset'], Pages::LINES) as $listed) {
            $lines[] = ['absence' => $listed->absence, 'overlapped' => $listed->overlapped, 'sees_reason' => $this->pages->seesReason($listed->absence)];
        }

        return $this->pages->render('absences', [
            'lines' => $lines,
            'total' => $total,
            'past' => $past,
            'resources' => $this->pages->resources(),
            'saved' => Pages::saved($request, ['removed']),
        ] + $page);
    }

    public function new(Request $request): Response
    {
        $this->pages->enter();
        $input = new AbsenceInput();
        $asked = $request->query->getString('resource');
        $resources = $this->pages->resources();
        $input->resource = isset($resources[$asked]) ? $asked : (1 === \count($resources) ? array_key_first($resources) : null);

        return $this->form($request, $input);
    }

    public function show(Request $request, string $id): Response
    {
        $absence = $this->absence($id);
        $answer = $this->forwarder->answer($absence->resource()->id, $absence->interval());

        return $this->pages->render('absence', [
            'absence' => $absence,
            'zone' => $absence->resource()->timezone(),
            'sees_reason' => $this->pages->seesReason($absence),
            'visitors' => $absence->toAbsence()->forVisitors(),
            'taken_by' => $answer->isForwarded() && null !== $answer->takenBy ? $this->resources->get($answer->takenBy)?->name() : null,
            'overlapped' => $this->absences->overlapping($absence->id())->bookings ?? [],
            'saved' => Pages::saved($request, ['recorded', 'changed', 'conflict']),
        ]);
    }

    public function edit(Request $request, string $id): Response
    {
        $absence = $this->absence($id);

        return $this->form($request, AbsenceInput::of($absence), $absence);
    }

    public function delete(Request $request, string $id): Response
    {
        $absence = $this->absence($id);

        if (!$request->isMethod('POST')) {
            return $this->pages->render('absence_delete', ['absence' => $absence, 'zone' => $absence->resource()->timezone()]);
        }

        $this->pages->check($request);

        try {
            $this->absences->remove($absence->id());
        } catch (AbsenceNotFound) {
            // Someone else just removed it: what was asked is done.
        }

        return $this->pages->redirect('phil_availability_absences', ['saved' => 'removed']);
    }

    private function form(Request $request, AbsenceInput $input, ?StoredAbsence $kept = null): Response
    {
        $seesReason = !$kept instanceof StoredAbsence || $this->pages->seesReason($kept);
        $replacements = $this->pages->replacements();

        // One that takes no reservation any more is not offered again: the page says so, and the choice is made anew.
        if (null !== $input->forwardTo && !isset($replacements[$input->forwardTo])) {
            $input->forwardTo = null;
        }

        $form = $this->forms->create(AbsenceType::class, $input, [
            'resources' => array_map(static fn (BookableResource $resource): string => \sprintf('%s (%s)', $resource->name(), $resource->timezone()->getName()), $this->pages->resources()),
            'replacements' => $replacements,
            'sees_reason' => $seesReason,
        ])->handleRequest($request);
        $draft = $form->isSubmitted() && $form->isValid() ? $this->draft($form, $input, $kept, $seesReason) : null;

        if ($draft instanceof AbsenceDraft) {
            $response = $this->save($form, $draft, $input, $kept);

            if ($response instanceof Response) {
                return $response;
            }
        }

        return $this->pages->render('absence_form', ['absence' => $kept, 'sees_reason' => $seesReason], $form);
    }

    /**
     * @param FormInterface<AbsenceInput> $form
     */
    private function draft(FormInterface $form, AbsenceInput $input, ?StoredAbsence $kept, bool $seesReason): ?AbsenceDraft
    {
        // The choices already leave out the resources of the others; the right is asked again for the one sent.
        $resource = $this->pages->resource($input->resource ?? '');

        if ($resource->id === $input->forwardTo) {
            $this->pages->refuse($form->get('forwardTo'), 'error.forward_to_itself');

            return null;
        }

        try {
            return $input->draft($resource->timezone(), $kept, $seesReason);
        } catch (InvalidDay) {
            $this->pages->refuse($form->get('lastDay'), 'error.last_day');
        } catch (InvalidInterval) {
            $this->pages->refuse($form->get('endTime'), 'error.end_time');
        }

        return null;
    }

    /**
     * @param FormInterface<AbsenceInput> $form
     */
    private function save(FormInterface $form, AbsenceDraft $draft, AbsenceInput $input, ?StoredAbsence $kept): ?Response
    {
        try {
            if ($kept instanceof StoredAbsence) {
                $this->absences->change($kept->id(), $draft, (int) $input->version);

                return $this->pages->redirect('phil_availability_absence', ['id' => $kept->id()->toString(), 'saved' => 'changed']);
            }

            return $this->pages->redirect('phil_availability_absence', ['id' => $this->absences->record($draft)->id->toString(), 'saved' => 'recorded']);
        } catch (AbsenceConflict) {
            return $this->pages->redirect('phil_availability_absence', ['id' => $kept->id()->toString(), 'saved' => 'conflict']);
        } catch (AbsenceNotFound) {
            throw new NotFoundHttpException();
        } catch (NotFound) {
            $this->pages->refuse($form->get('forwardTo'), 'error.forward_to');
        } catch (InvalidAbsence|InvalidStoredValue) {
            $this->pages->refuse($form, 'error.note');
        }

        return null;
    }

    private function absence(string $id): StoredAbsence
    {
        $this->pages->enter();

        try {
            $absence = $this->stored->get(AbsenceId::fromString($id));
        } catch (InvalidValue) {
            $absence = null;
        }

        if (!$absence instanceof StoredAbsence) {
            throw new NotFoundHttpException();
        }

        $this->pages->resource($absence->resource()->id);

        return $absence;
    }
}
