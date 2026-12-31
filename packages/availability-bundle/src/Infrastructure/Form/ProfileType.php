<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Override;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * The person a resource is, the calendars of holidays it follows and the holidays it works on.
 *
 * @extends AbstractType<ProfileInput>
 */
final class ProfileType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, string> $calendars */
        $calendars = $options['calendars'];
        /** @var string $personMessage */
        $personMessage = $options['person_message'];

        $builder->add('person', TextType::class, [
            'label' => 'form.person',
            'help' => 'form.person_help',
            'required' => false,
            'constraints' => [new Length(max: ResourceProfile::PERSON_LENGTH), new Regex('/^\S*$/Du', $personMessage)],
            'attr' => ['maxlength' => ResourceProfile::PERSON_LENGTH, 'autocomplete' => 'off'],
        ]);

        if ([] === $calendars) {
            return;
        }

        $builder
            ->add('calendars', ChoiceType::class, [
                'label' => 'form.calendars',
                'required' => false,
                'multiple' => true,
                'expanded' => true,
                'choices' => array_keys($calendars),
                'choice_label' => static fn (string $id): string|TranslatableMessage => HolidayCalendars::ALMANAC === $id ? new TranslatableMessage('holidays.almanac', [], Pages::DOMAIN) : $calendars[$id],
                'choice_translation_domain' => false,
            ])
            ->add('worked', TextareaType::class, [
                'label' => 'form.worked',
                'help' => 'form.worked_help',
                'required' => false,
                'constraints' => [new Length(max: 20_000)],
                'attr' => ['rows' => 5],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProfileInput::class,
            'translation_domain' => Pages::DOMAIN,
            'csrf_token_id' => Pages::CSRF_TOKEN_ID,
            'calendars' => [],
            'person_message' => 'error.person',
        ]);
        $resolver->setAllowedTypes('calendars', 'string[]');
        $resolver->setAllowedTypes('person_message', 'string');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_availability_resource';
    }
}
