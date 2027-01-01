<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The pieces that leave, and the confirmation asked when a turnaround is not finished.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class HandOverType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('picks', CollectionType::class, ['label' => 'form.picks', 'help' => 'form.picks_help', 'entry_type' => PickType::class, 'entry_options' => ['label' => false]]);

        // The page shows the box only when pieces are in their turnaround; the counter refuses them without it.
        $builder->add('accepted', CheckboxType::class, ['label' => 'form.turnaround_accepted', 'required' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_hand_over',
        ]);
    }
}
