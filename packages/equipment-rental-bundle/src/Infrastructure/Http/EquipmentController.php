<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\AsideType;
use Phil\EquipmentRentalBundle\Infrastructure\Form\EquipmentData;
use Phil\EquipmentRentalBundle\Infrastructure\Form\EquipmentType;
use Phil\Money\Money;
use Phil\Stockroom\Exception\UnknownStock;
use Phil\Stockroom\Stockroom;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The equipments rented: the items of the stockroom each offers, its conditions, and its pieces set aside.
 */
final readonly class EquipmentController
{
    public const string LIST_ROUTE = 'phil_equipment_rental_equipments';

    public const string NEW_ROUTE = 'phil_equipment_rental_new_equipment';

    public const string ROUTE = 'phil_equipment_rental_equipment';

    public const string ASIDE_ROUTE = 'phil_equipment_rental_set_aside';

    /** The minutes of a day, the period of a late fee proposed first. */
    private const int DAY = 1440;

    public function __construct(
        private Pages $pages,
        private FormFactoryInterface $forms,
        private Attempts $attempts,
        private RentalDirectory $directory,
        private EquipmentCatalog $catalog,
        private Equipments $equipments,
        private Stockroom $stockroom,
        private int $perPage,
    ) {
    }

    public function list(Request $request): Response
    {
        $this->pages->denyUnlessAdmin();
        $page = Pages::number($request);
        $equipments = $this->directory->equipments($this->perPage + 1, ($page - 1) * $this->perPage);

        return $this->pages->render('equipments', [
            'equipments' => \array_slice($equipments, 0, $this->perPage),
            'page' => $page,
            'more' => \count($equipments) > $this->perPage,
        ]);
    }

    public function new(Request $request): Response
    {
        $this->pages->denyUnlessAdmin();
        $data = new EquipmentData();
        $form = $this->forms->create(EquipmentType::class, $data, ['new' => true, 'action' => $this->pages->path(self::NEW_ROUTE)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempts->run($form, 'equipment', function () use ($data): void {
            $id = (string) $data->id;

            if ($this->equipments->get($id) instanceof Equipment) {
                throw InvalidRental::because('An equipment has this identifier already.');
            }

            $this->catalog->save($this->equipment($id, $data, 0));
        })) {
            return $this->pages->done($request, 'done.equipment', self::ROUTE, ['id' => (string) $data->id]);
        }

        return $this->pages->render('equipment', ['form' => $form->createView(), 'aside' => null, 'equipment' => null], Pages::isRefused($form));
    }

    public function edit(Request $request, string $id): Response
    {
        $equipment = $this->known($id);
        $data = $this->data($equipment);
        $form = $this->editForm($equipment, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempts->run($form, 'equipment', function () use ($id, $data): void {
            // The pieces set aside are those of the moment, not those of the page: a return may have added some.
            $this->catalog->change($id, fn (Equipment $current): Equipment => $this->equipment($id, $data, $current->setAside));
        })) {
            return $this->pages->done($request, 'done.equipment', self::ROUTE, ['id' => $id]);
        }

        return $this->page($equipment, $form, $this->asideForm($equipment));
    }

    public function setAside(Request $request, string $id): Response
    {
        $equipment = $this->known($id);
        $form = $this->asideForm($equipment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->attempts->run($form, 'set_aside', function () use ($form, $id): void {
            $pieces = $form->get('pieces')->getData();
            $this->catalog->setAside($id, \is_int($pieces) ? $pieces : 0);
        })) {
            return $this->pages->done($request, 'done.set_aside', self::ROUTE, ['id' => $id]);
        }

        return $this->page($equipment, $this->editForm($equipment, $this->data($equipment)), $form);
    }

    /**
     * @param FormInterface<covariant mixed> $form
     * @param FormInterface<covariant mixed> $aside
     */
    private function page(Equipment $equipment, FormInterface $form, FormInterface $aside): Response
    {
        return $this->pages->render(
            'equipment',
            ['form' => $form->createView(), 'aside' => $aside->createView(), 'equipment' => $equipment],
            Pages::isRefused($form) || Pages::isRefused($aside),
        );
    }

    /**
     * @return FormInterface<EquipmentData>
     */
    private function editForm(Equipment $equipment, EquipmentData $data): FormInterface
    {
        return $this->forms->create(EquipmentType::class, $data, ['action' => $this->pages->path(self::ROUTE, ['id' => $equipment->id])]);
    }

    /**
     * @return FormInterface<array<string, mixed>>
     */
    private function asideForm(Equipment $equipment): FormInterface
    {
        return $this->forms->create(AsideType::class, ['pieces' => $equipment->setAside], ['action' => $this->pages->path(self::ASIDE_ROUTE, ['id' => $equipment->id])]);
    }

    private function data(Equipment $equipment): EquipmentData
    {
        $codes = array_map(fn (string $item): string => $this->stockroom->item($item)->code ?? $item, $equipment->items);
        $lateFee = $equipment->lateFee;

        return new EquipmentData(
            $equipment->id,
            $equipment->name,
            implode("\n", $codes),
            $equipment->preparationMinutes,
            $equipment->turnaroundMinutes,
            $equipment->deposit,
            $lateFee?->amount,
            $lateFee->everyMinutes ?? self::DAY,
            $lateFee->graceMinutes ?? 0,
            $lateFee?->maximum,
        );
    }

    /**
     * @throws InvalidRental when a value is out of bounds, or two amounts are in two currencies
     * @throws UnknownStock  when no item has one of the codes
     */
    private function equipment(string $id, EquipmentData $data, int $setAside): Equipment
    {
        $lines = preg_split('/\R/u', (string) $data->items);
        $codes = array_values(array_unique(array_filter(array_map(trim(...), false === $lines ? [] : $lines), static fn (string $code): bool => '' !== $code)));

        if (\count($codes) > Equipment::MAX_ITEMS) {
            throw InvalidRental::because(\sprintf('An equipment has at most %d items.', Equipment::MAX_ITEMS));
        }

        $lateAmount = $this->asked($data->lateAmount);

        return new Equipment(
            $id,
            (string) $data->name,
            array_map(fn (string $code): string => $this->stockroom->itemByCode($code)->id, $codes),
            $data->preparationMinutes ?? 0,
            $data->turnaroundMinutes ?? 0,
            $setAside,
            $this->asked($data->deposit),
            $lateAmount instanceof Money
                ? new LateFee($lateAmount, $data->lateEvery ?? self::DAY, $data->lateGrace ?? 0, $this->asked($data->lateMaximum))
                : null,
        );
    }

    /**
     * An amount of zero asks for nothing, as an empty field.
     */
    private function asked(?Money $amount): ?Money
    {
        return true === $amount?->isZero() ? null : $amount;
    }

    private function known(string $id): Equipment
    {
        $this->pages->denyUnlessAdmin();

        return $this->equipments->get($id) ?? throw new NotFoundHttpException();
    }
}
