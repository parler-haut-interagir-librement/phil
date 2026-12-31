<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Translation;

use DateTimeImmutable;
use Phil\EquipmentRental\RentalDecision;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Says why a rental is refused, each reason with the name of its equipment.
 */
final readonly class RefusalMessages
{
    public function __construct(
        private TranslatorInterface $translator,
        private RentalDirectory $directory,
    ) {
    }

    /**
     * @return non-empty-list<string>
     */
    public function of(RentalDecision $decision): array
    {
        $names = $this->directory->names(array_values(array_filter(array_map(static fn (RentalRefusal $refusal): ?string => $refusal->equipment, $decision->refusals), is_string(...))));
        $messages = [];

        foreach ($decision->refusals as $refusal) {
            $message = $this->translator->trans('refusal.'.($refusal->readyAt instanceof DateTimeImmutable ? 'turnaround' : $refusal->violation->code->value), $refusal->violation->parameters, 'phil_equipment_rental');
            $messages[] = null === $refusal->equipment ? $message : $this->translator->trans(
                'refusal.of_equipment',
                ['equipment' => $names[$refusal->equipment] ?? $refusal->equipment, 'refusal' => $message],
                'phil_equipment_rental',
            );
        }

        return [] === $messages ? [$this->translator->trans('error.retry', [], 'phil_equipment_rental')] : array_values(array_unique($messages));
    }
}
