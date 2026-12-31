<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * A deposit received by hand: what finds it again.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class RecordDepositType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('reference', TextType::class, ['label' => 'form.deposit_reference', 'help' => 'form.deposit_reference_help', 'constraints' => [new NotBlank(), new Length(max: 255)], 'attr' => ['autocomplete' => 'off']]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_deposit',
        ]);
    }
}
