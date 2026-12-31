<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Phil\Stockroom\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;

/**
 * A piece chosen, by the code of its label. Left empty, it counts for nothing.
 *
 * @extends AbstractType<PickData>
 */
final class PickType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, ['label' => 'form.code', 'required' => false, 'constraints' => [new Length(max: 128)], 'attr' => ['autocomplete' => 'off']])
            ->add('quantity', IntegerType::class, ['label' => 'form.quantity', 'required' => false, 'constraints' => [new Range(min: 1, max: 10_000)], 'attr' => ['min' => 1]])
            ->add('note', TextType::class, ['label' => 'form.note', 'required' => false, 'constraints' => [new Length(max: Text::NOTE)], 'attr' => ['maxlength' => Text::NOTE]]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PickData::class,
            'translation_domain' => 'phil_equipment_rental',
        ]);
    }
}
