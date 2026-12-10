<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Form;

use Override;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Report;
use Phil\EasyRead\Rule\Capitals;
use Phil\EasyRead\Rule\LongWords;
use Phil\EasyRead\Rule\NumbersAsWords;
use Phil\EasyRead\Rule\ParagraphLength;
use Phil\EasyRead\Rule\PassiveVoice;
use Phil\EasyRead\Rule\SentenceLength;
use Phil\EasyRead\Rule\SpecialCharacters;
use Phil\EasyRead\Text;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The submission of a draft: one line for each rule that still finds something in its text, saying why what it finds
 * is kept. The data is an array of reasons by rule identifier, ready for `EasyRead::submit()`.
 *
 * Option `report`, required: the `Report` of `EasyRead::check()` on the draft. A rule of the library is named by its
 * translation; a rule of the application by its identifier.
 *
 * @extends AbstractType<array<string, ?string>>
 */
final class JustificationsType extends AbstractType
{
    private const array LIBRARY_RULES = [
        SentenceLength::ID,
        ParagraphLength::ID,
        LongWords::ID,
        PassiveVoice::ID,
        Capitals::ID,
        NumbersAsWords::ID,
        SpecialCharacters::ID,
    ];

    private readonly FormErrors $errors;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Report $report */
        $report = $options['report'];

        foreach ($report->rules() as $rule) {
            $known = \in_array($rule, self::LIBRARY_RULES, true);
            $builder->add($rule, TextType::class, [
                'label' => $known ? 'rule.'.$rule : $rule,
                'label_translation_parameters' => ['%count%' => \count($report->findingsOf($rule))],
                'translation_domain' => $known ? FormErrors::DOMAIN : false,
                'help' => 'form.justification.help',
                'help_translation_parameters' => ['%count%' => \count($report->findingsOf($rule))],
                'attr' => ['maxlength' => Text::MAX_LINE],
            ]);
        }

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();

            foreach ($form as $field) {
                $reason = $field->getData();

                try {
                    Text::line(\is_string($reason) ? $reason : '', 'A justification');
                } catch (InvalidVersion) {
                    $field->addError($this->errors->error('form.error.justification'));
                }
            }
        });
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('report');
        $resolver->setAllowedTypes('report', Report::class);
        $resolver->setDefaults(['translation_domain' => FormErrors::DOMAIN]);
    }
}
