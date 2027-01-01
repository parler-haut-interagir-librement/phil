<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * How far, and from which city when the site has a geocoder. The position of the visitor is no field: it stays in the
 * browser.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NearbyType extends AbstractType
{
    /** In kilometers. */
    public const array RADII = [10, 25, 50, 100, 250];

    public const int DEFAULT_RADIUS = 50;

    public const int MAX_CITY_LENGTH = 120;

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (true === $options['city']) {
            $builder->add('city', TextType::class, [
                'label' => 'phil_directory.nearby_city',
                'required' => false,
                'attr' => ['maxlength' => self::MAX_CITY_LENGTH, 'autocomplete' => 'address-level2'],
            ]);
        }

        $builder->add('radius', ChoiceType::class, [
            'label' => 'phil_directory.nearby_radius',
            'choices' => self::RADII,
            'choice_label' => static fn (int $radius): string => $radius.' km',
            'choice_translation_domain' => false,
            'data' => self::DEFAULT_RADIUS,
            'attr' => ['data-phil--directory-bundle--nearby-target' => 'radius', 'data-action' => 'phil--directory-bundle--nearby#measure'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'phil_directory', 'city' => false])->setAllowedTypes('city', 'bool');
        $resolver->setInfo('city', 'Whether the site finds a city by its name.');
    }
}
