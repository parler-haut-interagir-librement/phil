<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Another span for a rental; only its end once its pieces are out.
 *
 * @extends AbstractType<SpanData>
 */
final class MoveType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true !== $options['out']) {
            $builder->add('start', MomentType::class, ['label' => 'form.start', 'constraints' => [new NotBlank()]]);
        }

        $builder->add('end', MomentType::class, ['label' => 'form.end', 'constraints' => [new NotBlank()]]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SpanData::class,
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_move',
        ]);
        $resolver->define('out')->default(false)->allowedTypes('bool')->info('Whether the pieces are out: the start is then past.');
    }
}
