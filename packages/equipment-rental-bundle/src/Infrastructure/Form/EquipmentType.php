<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\LateFee;
use Phil\MoneyBundle\Infrastructure\Form\MoneyType;
use Phil\Stockroom\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * An equipment: its items, how long its pieces take to prepare and to turn around, its deposit and its late fee, each for one piece.
 *
 * @extends AbstractType<EquipmentData>
 */
final class EquipmentType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['new']) {
            $builder->add('id', TextType::class, ['label' => 'form.id', 'help' => 'form.id_help', 'constraints' => [new NotBlank(), new Regex(pattern: IdentifierFormat::PATTERN, message: 'An identifier is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.')], 'attr' => ['autocomplete' => 'off']]);
        }

        $builder
            ->add('name', TextType::class, ['label' => 'form.name', 'constraints' => [new NotBlank(), new Length(max: Text::NAME)]])
            ->add('items', TextareaType::class, ['label' => 'form.items', 'help' => 'form.items_help', 'constraints' => [new NotBlank()], 'attr' => ['rows' => 5]])
            ->add('preparationMinutes', IntegerType::class, ['label' => 'form.preparation', 'constraints' => [new NotNull(), new Range(min: 0, max: Equipment::MAX_MINUTES)], 'attr' => ['min' => 0]])
            ->add('turnaroundMinutes', IntegerType::class, ['label' => 'form.turnaround', 'constraints' => [new NotNull(), new Range(min: 0, max: Equipment::MAX_MINUTES)], 'attr' => ['min' => 0]])
            ->add('deposit', MoneyType::class, ['label' => 'form.deposit', 'required' => false])
            ->add('lateAmount', MoneyType::class, ['label' => 'form.late_amount', 'required' => false])
            ->add('lateEvery', IntegerType::class, ['label' => 'form.late_every', 'constraints' => [new NotNull(), new Range(min: 1, max: LateFee::MAX_MINUTES)], 'attr' => ['min' => 1]])
            ->add('lateGrace', IntegerType::class, ['label' => 'form.late_grace', 'constraints' => [new NotNull(), new Range(min: 0, max: LateFee::MAX_MINUTES)], 'attr' => ['min' => 0]])
            ->add('lateMaximum', MoneyType::class, ['label' => 'form.late_maximum', 'required' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EquipmentData::class,
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_equipment',
        ]);
        $resolver->define('new')->default(false)->allowedTypes('bool')->info('Whether the identifier is still to be chosen.');
    }
}
