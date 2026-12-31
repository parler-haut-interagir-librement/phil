<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\Form;

use Override;
use Phil\Availability\Absence;
use Phil\Availability\AbsenceReason;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * An absence: whose, when, why if one wants to say, what visitors read, and whom to ask instead. The reason is left out
 * for whom may not read it.
 *
 * @extends AbstractType<AbsenceInput>
 */
final class AbsenceType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var array<string, string> $resources */
        $resources = $options['resources'];
        /** @var array<string, string> $replacements */
        $replacements = $options['replacements'];
        $day = ['widget' => 'single_text', 'input' => 'string', 'constraints' => [new NotBlank()]];
        $time = ['widget' => 'single_text', 'input' => 'string', 'input_format' => 'H:i', 'required' => false, 'help' => 'form.time_help'];

        $builder
            ->add('resource', ChoiceType::class, ['label' => 'form.resource', 'help' => 'form.resource_help', 'placeholder' => 'form.choose', 'constraints' => [new NotBlank()]] + $this->choices($resources))
            ->add('firstDay', DateType::class, ['label' => 'form.first_day'] + $day)
            ->add('startTime', TimeType::class, ['label' => 'form.start_time'] + $time)
            ->add('lastDay', DateType::class, ['label' => 'form.last_day', 'help' => 'form.last_day_help'] + $day)
            ->add('endTime', TimeType::class, ['label' => 'form.end_time'] + $time);

        if (true === $options['sees_reason']) {
            $builder
                ->add('reason', EnumType::class, [
                    'label' => 'form.reason',
                    'help' => 'form.reason_help',
                    'class' => AbsenceReason::class,
                    'empty_data' => AbsenceReason::Unspecified->value,
                    'choice_label' => static fn (AbsenceReason $reason): string => 'reason.'.$reason->value,
                ])
                ->add('showsReason', CheckboxType::class, ['label' => 'form.shows_reason', 'help' => 'form.shows_reason_help', 'required' => false]);
        }

        $builder
            ->add('publicNote', TextareaType::class, $this->note('public', StoredAbsence::PUBLIC_NOTE_LENGTH))
            ->add('privateNote', TextareaType::class, $this->note('private', Absence::MAX_NOTE_LENGTH))
            ->add('forwardTo', ChoiceType::class, ['label' => 'form.forward_to', 'help' => 'form.forward_to_help', 'required' => false, 'placeholder' => 'form.nobody'] + $this->choices($replacements))
            ->add('version', HiddenType::class, ['required' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AbsenceInput::class,
            'translation_domain' => Pages::DOMAIN,
            'csrf_token_id' => Pages::CSRF_TOKEN_ID,
            'resources' => [],
            'replacements' => [],
            'sees_reason' => true,
        ]);
        $resolver->setAllowedTypes('resources', 'string[]');
        $resolver->setAllowedTypes('replacements', 'string[]');
        $resolver->setAllowedTypes('sees_reason', 'bool');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_availability_absence';
    }

    /**
     * @param array<string, string> $names by identifier: two resources may have the same name
     *
     * @return array<string, mixed>
     */
    private function choices(array $names): array
    {
        return [
            'choices' => array_keys($names),
            'choice_label' => static fn (string $id): string => $names[$id],
            'choice_value' => static fn (?string $id): ?string => $id,
            'choice_translation_domain' => false,
        ];
    }

    /**
     * @param positive-int $length
     *
     * @return array<string, mixed>
     */
    private function note(string $note, int $length): array
    {
        return [
            'label' => \sprintf('form.%s_note', $note),
            'help' => \sprintf('form.%s_note_help', $note),
            'required' => false,
            'constraints' => [new Length(max: $length, normalizer: static fn (string $text): string => AbsenceInput::text($text) ?? '')],
            'attr' => ['maxlength' => $length, 'rows' => 4],
        ];
    }
}
