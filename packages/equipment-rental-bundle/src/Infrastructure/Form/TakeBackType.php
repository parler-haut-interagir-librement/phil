<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The pieces that come back, one group of fields per item still out, named after its place in the handover so that a page shown before another return cannot count the wrong item.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class TakeBackType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, array{name: string, code: string, quantity: int}> $pieces */
        $pieces = $options['pieces'];

        // A page sent twice, or shown before another return, is not counted against the pieces still out.
        $builder->add('seen', HiddenType::class);

        foreach ($pieces as $name => $piece) {
            $builder->add($name, CountType::class, ['label' => 'form.piece', 'label_translation_parameters' => $piece, 'out' => $piece['quantity']]);
        }

        $builder->add('container', TextType::class, ['label' => 'form.container', 'help' => 'form.container_help', 'required' => false, 'constraints' => [new Regex(pattern: IdentifierFormat::PATTERN, message: 'An identifier is 1 to 128 letters, digits, ".", "_", ":" or "-", starting with a letter or a digit.')], 'attr' => ['autocomplete' => 'off']]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'translation_domain' => 'phil_equipment_rental',
            'csrf_token_id' => 'phil_equipment_rental_take_back',
        ]);
        $resolver->define('pieces')->required()->allowedTypes('array[]')->info('The items still out: the name of the equipment, the code of the item and how many, by the name of their fields.');
    }
}
