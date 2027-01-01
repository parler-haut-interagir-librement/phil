<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Phil\EquipmentRental\Selection;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * A new rental: what, when, for whom, and whether it is only held. `more` asks for more lines and `suggest` for the next free span; neither reads the rest.
 *
 * @extends AbstractType<RentalData>
 */
final class RentalType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('lines', CollectionType::class, [
                'label' => 'form.lines',
                'entry_type' => LineType::class,
                'entry_options' => ['label' => false, 'offers' => $options['offers']],
                'allow_add' => true,
                'constraints' => [new Count(max: Selection::MAX_LINES)],
            ])
            ->add('start', MomentType::class, ['label' => 'form.start', 'constraints' => [new NotBlank()]])
            ->add('end', MomentType::class, ['label' => 'form.end', 'constraints' => [new NotBlank()]])
            ->add('holder', TextType::class, [
                'label' => 'form.holder',
                'help' => 'form.holder_help',
                'constraints' => [new NotBlank(), new Regex(pattern: IdentifierFormat::PATTERN, message: 'A renter is named by an identifier, never by an e-mail address.')],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('reference', TextType::class, [
                'label' => 'form.reference',
                'required' => false,
                'constraints' => [new Regex(pattern: IdentifierFormat::PATTERN, message: 'An identifier is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.')],
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('hold', CheckboxType::class, ['label' => 'form.hold', 'required' => false])
            ->add('more', SubmitType::class, ['label' => 'form.more', 'validation_groups' => false])
            ->add('suggest', SubmitType::class, ['label' => 'form.suggest', 'validation_groups' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RentalData::class,
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_new',
        ]);
        $resolver->define('offers')->required()->allowedTypes('string[]')->info('The names of what is offered, by the value of its choice.');
    }
}
