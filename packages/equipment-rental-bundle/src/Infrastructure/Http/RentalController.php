<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Closure;
use DateTimeImmutable;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Settlement;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\ActionType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\MoveType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\RecordDepositType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\SettleType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\SpanData;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\Stockroom\Stockroom;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A rental: what it takes, where to find the pieces, its deposit, and the gestures its state allows — each a form of
 * its own, posted to its own address. A gesture refused shows the page again, with its reason on the form.
 */
final readonly class RentalController
{
    public const string ROUTE = 'phil_equipment_rental_rental';

    public const string CONFIRM_ROUTE = 'phil_equipment_rental_confirm';

    public const string CANCEL_ROUTE = 'phil_equipment_rental_cancel';

    public const string MOVE_ROUTE = 'phil_equipment_rental_move';

    public const string DEPOSIT_ROUTE = 'phil_equipment_rental_deposit';

    public const string SETTLE_ROUTE = 'phil_equipment_rental_settle';

    public function __construct(
        private Pages $pages,
        private FormFactoryInterface $forms,
        private Attempts $attempts,
        private Rentals $rentals,
        private RentalDirectory $directory,
        private RentalDesk $desk,
        private RentalCounter $counter,
        private RentalDeposits $deposits,
        private Stockroom $stockroom,
        private ClockInterface $clock,
        private bool $manualDeposits,
    ) {
    }

    public function show(string $id): Response
    {
        return $this->page($this->rental($id));
    }

    public function confirm(Request $request, string $id): Response
    {
        return $this->gesture($request, $this->rental($id), ['confirm'], function () use ($id): void {
            $this->desk->confirm($id);
        });
    }

    public function cancel(Request $request, string $id): Response
    {
        return $this->gesture($request, $this->rental($id), ['cancel'], function () use ($id): void {
            $this->desk->cancel($id);
        });
    }

    public function move(Request $request, string $id): Response
    {
        $rental = $this->rental($id);

        return $this->gesture($request, $rental, ['move'], function (string $gesture, FormInterface $form) use ($rental): void {
            $span = $form->getData();

            if ($span instanceof SpanData) {
                $this->desk->reschedule($rental->id, new Interval($span->start ?? $rental->interval->start, $span->end ?? $rental->interval->end));
            }
        });
    }

    /**
     * Holds the deposit, writes down the one received, or gives it back.
     */
    public function deposit(Request $request, string $id): Response
    {
        return $this->gesture($request, $this->rental($id), ['hold', 'record', 'release'], function (string $gesture, FormInterface $form) use ($id): void {
            match ($gesture) {
                'hold' => $this->deposits->hold($id),
                'record' => $this->deposits->record($id, $this->text($form)),
                default => $this->deposits->release($id),
            };
        });
    }

    public function settle(Request $request, string $id): Response
    {
        return $this->gesture($request, $this->rental($id), ['settle'], function (string $gesture, FormInterface $form) use ($id): void {
            $damages = $form->has('damages') ? $form->get('damages')->getData() : null;
            $this->deposits->settle($id, $damages instanceof Money ? $damages : null);
        });
    }

    /**
     * @param non-empty-list<string>                                $gestures the forms the address takes, whichever was sent
     * @param Closure(string, FormInterface<covariant mixed>): void $work
     */
    private function gesture(Request $request, Rental $rental, array $gestures, Closure $work): Response
    {
        $forms = $this->forms($rental);

        foreach ($gestures as $gesture) {
            $form = $forms[$gesture] ?? null;
            $form?->handleRequest($request);

            if (true !== $form?->isSubmitted()) {
                continue;
            }

            if ($form->isValid() && $this->attempts->run($form, $gesture, static fn () => $work($gesture, $form))) {
                return $this->pages->done($request, 'done.'.$gesture, self::ROUTE, ['id' => $rental->id]);
            }

            // The rental may have changed under the lock; the form refused stays, with its errors.
            return $this->page($this->rental($rental->id), [$gesture => $form]);
        }

        // The state of the rental no longer allows the gesture: someone else was faster.
        return $this->pages->done($request, 'done.nothing', self::ROUTE, ['id' => $rental->id]);
    }

    /**
     * @param array<string, FormInterface<covariant mixed>> $refused
     */
    private function page(Rental $rental, array $refused = []): Response
    {
        $prepares = \in_array($rental->status, [RentalStatus::Held, RentalStatus::Confirmed], true);
        $preparation = $prepares ? $this->counter->preparation($rental->id) : [];
        $items = [];
        $containers = [];

        foreach ($preparation as $line) {
            foreach ($line->sources as $holding) {
                $items[$holding->item] ??= $this->stockroom->item($holding->item)?->code;
                $containers[$holding->place->reference] ??= $holding->place->isContainer() ? $this->stockroom->container($holding->place->reference)->name : null;
            }
        }

        foreach ([...$rental->handed, ...$rental->returned] as $piece) {
            $items[$piece->item] ??= $this->stockroom->item($piece->item)?->code;
        }

        return $this->pages->render('rental', [
            'rental' => $rental,
            'names' => $this->directory->names(array_map(static fn (RentedLine $line): string => $line->equipment, $rental->lines)),
            'preparation' => $preparation,
            'items' => $items,
            'containers' => $containers,
            'forms' => array_map(static fn (FormInterface $form): FormView => $form->createView(), $refused + $this->forms($rental)),
            'refused' => array_keys($refused),
            'late_fee' => $rental->settlement->lateFee ?? $rental->lateFee($this->clock->now()),
            'can_hand_over' => RentalStatus::Confirmed === $rental->status,
            'can_take_back' => RentalStatus::Out === $rental->status,
            'now' => $this->clock->now(),
        ], [] !== $refused);
    }

    /**
     * The gestures the state of the rental allows.
     *
     * @return array<string, FormInterface<covariant mixed>>
     */
    private function forms(Rental $rental): array
    {
        $status = $rental->status;
        $waits = RentalStatus::Held === $status || RentalStatus::Confirmed === $status;
        $isOut = RentalStatus::Out === $status;
        $forms = [];

        if (RentalStatus::Held === $status) {
            $forms['confirm'] = $this->form('confirm', ActionType::class, self::CONFIRM_ROUTE, $rental);
        }

        if ($waits || $isOut) {
            $forms['move'] = $this->form('move', MoveType::class, self::MOVE_ROUTE, $rental, ['out' => $isOut], new SpanData($rental->interval->start, $rental->interval->end));
        }

        if ($waits && null === $rental->depositReference && $rental->deposit() instanceof Money) {
            if (!$this->manualDeposits) {
                $forms['hold'] = $this->form('hold', ActionType::class, self::DEPOSIT_ROUTE, $rental);
            }

            $forms['record'] = $this->form('record', RecordDepositType::class, self::DEPOSIT_ROUTE, $rental);
        }

        if (null !== $rental->depositReference && !$rental->handedOverAt instanceof DateTimeImmutable) {
            $forms['release'] = $this->form('release', ActionType::class, self::DEPOSIT_ROUTE, $rental);
        }

        if (RentalStatus::Returned === $status && true !== $rental->settlement?->collected) {
            // Once written, the amounts are those of the first time: only the provider is asked again.
            $forms['settle'] = $this->form('settle', SettleType::class, self::SETTLE_ROUTE, $rental, [
                'damages' => !$rental->settlement instanceof Settlement,
                'currency' => ($rental->deposit() ?? $rental->lateFee($this->clock->now()))?->currency->code,
            ]);
        }

        if ($waits) {
            $forms['cancel'] = $this->form('cancel', ActionType::class, self::CANCEL_ROUTE, $rental);
        }

        return $forms;
    }

    /**
     * @template T
     *
     * @param class-string<FormTypeInterface<T>> $type
     * @param array<string, mixed>               $options
     * @param T|null                             $data
     *
     * @return FormInterface<T|null>
     */
    private function form(string $name, string $type, string $route, Rental $rental, array $options = [], mixed $data = null): FormInterface
    {
        return $this->forms->createNamed($name, $type, $data, $options + ['action' => $this->pages->path($route, ['id' => $rental->id])]);
    }

    private function rental(string $id): Rental
    {
        $this->pages->denyUnlessCounter();

        return $this->rentals->get($id) ?? throw new NotFoundHttpException();
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function text(FormInterface $form): string
    {
        $reference = $form->get('reference')->getData();

        return \is_string($reference) ? $reference : '';
    }
}
