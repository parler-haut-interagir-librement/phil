<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Http;

use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Form\KitData;
use Phil\EquipmentRentalBundle\Infrastructure\Form\KitType;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The kits: several equipments rented under one name.
 */
final readonly class KitController
{
    public const string LIST_ROUTE = 'phil_equipment_rental_kits';

    public const string NEW_ROUTE = 'phil_equipment_rental_new_kit';

    public const string ROUTE = 'phil_equipment_rental_kit';

    public function __construct(
        private Pages $pages,
        private FormFactoryInterface $forms,
        private Attempts $attempts,
        private Offer $offer,
        private RentalDirectory $directory,
        private EquipmentCatalog $catalog,
        private Kits $kits,
        private int $perPage,
    ) {
    }

    public function list(Request $request): Response
    {
        $this->pages->denyUnlessAdmin();
        $page = Pages::number($request);
        $kits = $this->directory->kits($this->perPage + 1, ($page - 1) * $this->perPage);

        return $this->pages->render('kits', ['kits' => \array_slice($kits, 0, $this->perPage), 'page' => $page, 'more' => \count($kits) > $this->perPage]);
    }

    public function new(Request $request): Response
    {
        $this->pages->denyUnlessAdmin();

        return $this->handle($request, new KitData(lines: Offer::withEmptyLines([])), null);
    }

    public function edit(Request $request, string $id): Response
    {
        $this->pages->denyUnlessAdmin();
        $kit = $this->kits->get($id) ?? throw new NotFoundHttpException();

        return $this->handle($request, new KitData($kit->id, $kit->name, Offer::withEmptyLines(Offer::lines($kit->parts->lines), 3)), $kit);
    }

    private function handle(Request $request, KitData $data, ?Kit $kit): Response
    {
        $offers = $this->offer->equipments();
        $form = $this->form($data, $kit, $offers);
        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return $this->page($form, $kit, false);
        }

        $more = $form->get('more');

        if ($more instanceof ClickableInterface && $more->isClicked()) {
            $data->lines = Offer::withEmptyLines($data->lines);

            return $this->page($this->form($data, $kit, $offers), $kit, true);
        }

        if ($form->isValid() && $this->attempts->run($form, 'kit', function () use ($data, $kit): void {
            if (!$kit instanceof Kit && $this->kits->get((string) $data->id) instanceof Kit) {
                throw InvalidRental::because('A kit has this identifier already.');
            }

            $this->catalog->saveKit(new Kit((string) $data->id, (string) $data->name, $this->offer->selection($data->lines)->lines));
        })) {
            return $this->pages->done($request, 'done.kit', self::ROUTE, ['id' => (string) $data->id]);
        }

        return $this->page($form, $kit, true);
    }

    /**
     * @param array<string, string> $offers
     *
     * @return FormInterface<KitData>
     */
    private function form(KitData $data, ?Kit $kit, array $offers): FormInterface
    {
        return $this->forms->create(KitType::class, $data, [
            'new' => !$kit instanceof Kit,
            'offers' => $offers,
            'action' => $kit instanceof Kit ? $this->pages->path(self::ROUTE, ['id' => $kit->id]) : $this->pages->path(self::NEW_ROUTE),
        ]);
    }

    /**
     * @param FormInterface<covariant mixed> $form
     */
    private function page(FormInterface $form, ?Kit $kit, bool $refused): Response
    {
        return $this->pages->render('kit', ['form' => $form->createView(), 'kit' => $kit], $refused);
    }
}
