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
 * How the pieces of an item came back: in good condition, damaged, lost.
 *
 * @extends AbstractType<CountData>
 */
final class CountType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var int $out */
        $out = $options['out'];

        foreach (['good', 'damaged', 'lost'] as $condition) {
            $builder->add($condition, IntegerType::class, ['label' => 'condition.'.$condition, 'required' => false, 'constraints' => [new Range(min: 0, max: $out)], 'attr' => ['min' => 0, 'max' => $out]]);
        }

        $builder->add('note', TextType::class, ['label' => 'form.note', 'required' => false, 'constraints' => [new Length(max: Text::NOTE)], 'attr' => ['maxlength' => Text::NOTE]]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CountData::class,
            'translation_domain' => 'phil_equipment_rental',
        ]);
        $resolver->define('out')->required()->allowedTypes('int')->info('How many pieces are still out.');
    }
}
