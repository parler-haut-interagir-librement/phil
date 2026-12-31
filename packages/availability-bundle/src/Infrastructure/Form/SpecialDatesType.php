<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Override;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The hours of a day, or of each day of a period, or that it is closed: one of the two is asked for, so that hours left
 * out by mistake close nothing.
 *
 * @extends AbstractType<SpecialDatesInput>
 */
final class SpecialDatesType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $day = ['widget' => 'single_text', 'input' => 'string'];

        $builder
            ->add('firstDay', DateType::class, ['label' => 'form.first_day', 'constraints' => [new NotBlank()]] + $day)
            ->add('lastDay', DateType::class, ['label' => 'form.last_day', 'help' => 'form.one_day_help', 'required' => false] + $day)
            ->add('closed', CheckboxType::class, ['label' => 'form.closed', 'required' => false])
            ->add('hours', TextType::class, ['label' => 'form.hours', 'help' => 'form.hours_help', 'required' => false, 'constraints' => [new Length(max: 200)], 'attr' => ['maxlength' => 200, 'autocomplete' => 'off']]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SpecialDatesInput::class,
            'translation_domain' => Pages::DOMAIN,
            'csrf_token_id' => Pages::CSRF_TOKEN_ID,
        ]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_availability_dates';
    }
}
