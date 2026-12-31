<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Phil\EquipmentRental\Selection;
use Phil\Stockroom\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * A kit: its name and its equipments.
 *
 * @extends AbstractType<KitData>
 */
final class KitType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['new']) {
            $builder->add('id', TextType::class, ['label' => 'form.id', 'help' => 'form.id_help', 'constraints' => [new NotBlank(), new Regex(pattern: IdentifierFormat::PATTERN, message: 'An identifier is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.')], 'attr' => ['autocomplete' => 'off']]);
        }

        $builder
            ->add('name', TextType::class, ['label' => 'form.name', 'constraints' => [new NotBlank(), new Length(max: Text::NAME)]])
            ->add('lines', CollectionType::class, [
                'label' => 'form.lines',
                'entry_type' => LineType::class,
                'entry_options' => ['label' => false, 'offers' => $options['offers']],
                'allow_add' => true,
                'constraints' => [new Count(max: Selection::MAX_LINES)],
            ])
            ->add('more', SubmitType::class, ['label' => 'form.more', 'validation_groups' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => KitData::class,
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_kit',
        ]);
        $resolver->define('new')->default(false)->allowedTypes('bool')->info('Whether the identifier is still to be chosen.');
        $resolver->define('offers')->required()->allowedTypes('string[]')->info('The names of the equipments, by the value of their choice.');
    }
}
