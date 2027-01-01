<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Range;

/**
 * A line: an equipment or a kit, and how many. Left empty, it counts for nothing.
 *
 * @extends AbstractType<LineData>
 */
final class LineType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, string> $offers */
        $offers = $options['offers'];

        $builder
            ->add('offer', ChoiceType::class, [
                'label' => 'form.offer',
                'required' => false,
                'placeholder' => 'form.offer_none',
                'choices' => array_map(strval(...), array_keys($offers)),
                'choice_label' => static fn (string $offer): string => $offers[$offer],
                'choice_translation_domain' => false,
            ])
            ->add('quantity', IntegerType::class, ['label' => 'form.quantity', 'required' => false, 'constraints' => [new Range(min: 1, max: 10_000)], 'attr' => ['min' => 1]]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LineData::class,
            'translation_domain' => 'phil_equipment_rental',
        ]);
        $resolver->define('offers')->required()->allowedTypes('string[]')->info('The names of what is offered, by the value of its choice.');
    }
}
