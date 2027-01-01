<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Phil\MoneyBundle\Infrastructure\Form\MoneyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The damages someone decided after looking at the pieces, in the currency of the rental.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SettleType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['damages']) {
            $builder->add('damages', MoneyType::class, ['label' => 'form.damages', 'help' => 'form.damages_help', 'required' => false, 'currency' => $options['currency']]);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_settle',
        ]);
        $resolver->define('damages')->default(true)->allowedTypes('bool')->info('Whether the damages are still to be decided.');
        $resolver->define('currency')->default(null)->allowedTypes('null', 'string')->info('The currency of the deposit or of the late fee; any accepted one when the rental has neither.');
    }
}
