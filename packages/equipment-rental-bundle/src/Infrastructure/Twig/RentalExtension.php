<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Twig;

use Phil\EquipmentRentalBundle\Application\Contract\Renters;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormView;
use Twig\Attribute\AsTwigFunction;

/**
 * What the templates of the rentals call:
 *
 * - `phil_equipment_rental_timezone()`, the time zone of the counter;
 * - `phil_equipment_rental_renter()`, the name of a renter as the application gives it;
 * - `phil_equipment_rental_errors()`, the errors of a form by the control each leads to.
 */
final readonly class RentalExtension
{
    public function __construct(
        private string $timezone = 'UTC',
        private ?Renters $renters = null,
    ) {
    }

    #[AsTwigFunction(name: 'phil_equipment_rental_timezone')]
    public function timezone(): string
    {
        return $this->timezone;
    }

    #[AsTwigFunction(name: 'phil_equipment_rental_renter')]
    public function renter(string $holder): string
    {
        return $this->renters?->label($holder) ?? $holder;
    }

    /**
     * @return array<string, list<string>> the messages by the identifier of their control, as ErrorSummary takes them
     */
    #[AsTwigFunction(name: 'phil_equipment_rental_errors')]
    public function errors(FormView $form): array
    {
        $errors = [];

        foreach (is_iterable($form->vars['errors'] ?? null) ? $form->vars['errors'] : [] as $error) {
            if ($error instanceof FormError && \is_string($form->vars['id'] ?? null)) {
                $errors[$form->vars['id']][] = $error->getMessage();
            }
        }

        foreach ($form->children as $child) {
            $errors += $this->errors($child);
        }

        return $errors;
    }
}
