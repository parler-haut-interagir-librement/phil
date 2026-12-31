<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A moment at the counter, in its time zone: the browser's own fields for the date and for the time.
 *
 * @extends AbstractType<DateTimeImmutable|null>
 */
final class MomentType extends AbstractType
{
    public function __construct(
        private readonly DateTimeZone $timezone,
    ) {
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $timezone = $this->timezone->getName();
        $resolver->setDefaults([
            'input' => 'datetime_immutable',
            'date_widget' => 'single_text',
            'time_widget' => 'single_text',
            'date_label' => 'form.date',
            'time_label' => 'form.time',
            'model_timezone' => $timezone,
            'view_timezone' => $timezone,
            'translation_domain' => 'phil_equipment_rental',
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return DateTimeType::class;
    }
}
