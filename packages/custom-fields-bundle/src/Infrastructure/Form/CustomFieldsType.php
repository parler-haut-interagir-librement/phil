<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Infrastructure\Form;

use LogicException;
use Override;
use Phil\CustomFields\Audience;
use Phil\CustomFields\Condition;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\Record;
use Phil\CustomFields\Violation;
use Phil\CustomFields\Visibility;
use Phil\CustomFieldsBundle\Application\Exposures;
use Phil\CustomFieldsBundle\Application\FieldValues;
use Phil\CustomFieldsBundle\Application\Schemas;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\Util\StringUtil;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The edit form of a record's custom fields, generated from its field set: one child per field the person may edit,
 * for the audience of the page, grouped by section.
 *
 * The data is the record's stored values, by key. On submission, the values the form does not show — internal or
 * restricted fields the person may not see — are kept as they were, an empty secret keeps its value, and the whole
 * record is checked by the library's validator, whose violations are shown beside their fields. A field its condition
 * hides is never required, what is sent for it is ignored, and it keeps the value it had. A valid submission
 * gives `Record::stored()`, ready for a JSON column, or the `Record` itself with `output: record`, which a field set with
 * secret fields needs, since stored values leave secrets out.
 *
 * @extends AbstractType<array<string, mixed>|Record>
 */
final class CustomFieldsType extends AbstractType
{
    /** The translation domain of the messages. */
    public const string DOMAIN = 'phil_custom_fields';

    public function __construct(
        private readonly Schemas $schemas,
        private readonly FieldValues $values,
        private readonly Exposures $exposures,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'field_set' => null,
            'schema' => null,
            'categories' => [],
            'chosen' => [],
            'audience' => Audience::Public,
            'output' => 'stored',
            'related' => [],
            'data_class' => null,
            'empty_data' => [],
            'error_bubbling' => false,
            'translation_domain' => self::DOMAIN,
        ]);
        $resolver->setAllowedTypes('field_set', ['null', FieldSet::class]);
        $resolver->setAllowedTypes('schema', ['null', 'string']);
        $resolver->setAllowedTypes('categories', 'string[]');
        $resolver->setAllowedTypes('chosen', 'string[]');
        $resolver->setAllowedTypes('audience', [Audience::class, 'string']);
        $resolver->setAllowedValues('output', ['stored', 'record']);
        $resolver->setAllowedTypes('related', 'array');
        $resolver->setInfo('field_set', 'The field set of the record; or give "schema".');
        $resolver->setInfo('schema', 'The name of the schema whose field set the record has, with "categories" and "chosen".');
        $resolver->setInfo('audience', 'The audience of the page: "public" or "staff", which needs the staff permission.');
        $resolver->setInfo('output', 'What a valid submission gives: "stored", the stored values, or "record", the Record.');
        $resolver->setNormalizer('audience', static fn (Options $options, Audience|string $audience): Audience => $audience instanceof Audience ? $audience : Audience::tryFrom($audience) ?? throw new InvalidOptionsException(\sprintf('The audience is "public" or "staff", not "%s".', $audience)));
        $resolver->setNormalizer('field_set', function (Options $options, ?FieldSet $fieldSet): FieldSet {
            /** @var ?string $schema */
            $schema = $options['schema'];

            if ($fieldSet instanceof FieldSet && null !== $schema) {
                throw new InvalidOptionsException('Give a field set or a schema, not both.');
            }

            if ($fieldSet instanceof FieldSet) {
                return $fieldSet;
            }

            if (null === $schema) {
                throw new InvalidOptionsException('Give the field set of the record, or the name of its schema.');
            }

            /** @var array<string> $categories */
            $categories = $options['categories'];
            /** @var array<string> $chosen */
            $chosen = $options['chosen'];

            return $this->schemas->get($schema)->fieldSet(array_values($categories), array_values($chosen));
        });
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var FieldSet $fieldSet */
        $fieldSet = $options['field_set'];
        /** @var Audience $audience */
        $audience = $options['audience'];
        /** @var array<string, list<Record>> $related */
        $related = $options['related'];
        $record = 'record' === $options['output'];

        if (!$record && array_any($fieldSet->fields, static fn (Field $field): bool => Visibility::Secret === $field->visibility)) {
            throw new InvalidOptionsException('The field set has secret fields, which stored values leave out: give "output: record" and store Record::secrets() apart.');
        }

        foreach ($this->exposures->for($audience)->editableFields($fieldSet) as $field) {
            [$type, $childOptions] = $this->child($field);
            $builder->add($field->key, $type, $childOptions + [
                'label' => $field->label,
                'row_attr' => $this->conditionAttributes($field->shownWhen),
                'translation_domain' => false,
                'property_path' => '['.$field->key.']',
                'error_bubbling' => false,
            ]);
        }

        if (array_any($fieldSet->fields, static fn (Field $field): bool => $field->shownWhen instanceof Condition)) {
            $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($fieldSet, $related): void {
                $this->dropHidden($event, $fieldSet, $related);
            });
        }

        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event) use ($fieldSet, $record, $related): void {
            $this->submit($event, $fieldSet, $record, $related);
        });
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /** @var FieldSet $fieldSet */
        $fieldSet = $options['field_set'];
        $sections = [];

        foreach ($form as $key => $child) {
            $section = $fieldSet->field($key)->section;
            $sections[$section ?? ''] ??= ['label' => $section, 'children' => []];
            $sections[$section ?? '']['children'][] = $key;
        }

        $view->vars['sections'] = array_values($sections);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_custom_fields';
    }

    /**
     * The form type of a field and its options.
     *
     * @return array{class-string<AbstractType<mixed>>, array<string, mixed>}
     */
    private function child(Field $field): array
    {
        // The browser would refuse to send the form for a hidden field it asks for: the validator alone does.
        $required = $field->required && null === $field->default && !$field->shownWhen instanceof Condition;

        if (Visibility::Secret === $field->visibility) {
            // Never shown again: left empty, the secret keeps its value.
            return [PasswordType::class, ['required' => false, 'always_empty' => true, 'attr' => ['autocomplete' => 'off']]];
        }

        return match ($field->type) {
            FieldType::Text => [TextType::class, ['required' => $required, 'attr' => ['maxlength' => $field->maxLength()]]],
            FieldType::LongText => [TextareaType::class, ['required' => $required, 'attr' => ['maxlength' => $field->maxLength()]]],
            FieldType::Integer => [TextType::class, ['required' => $required, 'attr' => $this->bounds($field, ['inputmode' => 'numeric'])]],
            FieldType::Decimal => [TextType::class, ['required' => $required, 'attr' => $this->bounds($field, ['inputmode' => 'decimal'])]],
            FieldType::Boolean => [CheckboxType::class, ['required' => false]],
            FieldType::Date => [DateType::class, [
                'required' => $required,
                'widget' => 'single_text',
                'input' => 'string',
                'input_format' => 'Y-m-d',
                'invalid_message' => $this->message('violation.invalid'),
                'attr' => $this->bounds($field, []),
            ]],
            FieldType::Choice => [ChoiceType::class, [
                'required' => $required,
                'choices' => array_combine($field->choices, $field->choices),
                'placeholder' => $required ? null : '',
                'invalid_message' => $this->message('violation.not_a_choice'),
            ]],
            FieldType::MultiChoice => [ChoiceType::class, [
                'required' => $required,
                'choices' => array_combine($field->choices, $field->choices),
                'multiple' => true,
                'expanded' => true,
                'invalid_message' => $this->message('violation.not_a_choice'),
            ]],
            FieldType::Formula => throw new LogicException(\sprintf('The formula "%s" is computed, never edited.', $field->key)),
        };
    }

    /**
     * The `min` and `max` attributes of a number or a date, which the browser checks before the validator does.
     *
     * @param array<string, string> $attr
     *
     * @return array<string, string>
     */
    private function bounds(Field $field, array $attr): array
    {
        if (null !== $field->min) {
            $attr['min'] = (string) $field->min;
        }

        if (null !== $field->max) {
            $attr['max'] = (string) $field->max;
        }

        return $attr;
    }

    /**
     * What a script needs to show and hide the row of a field as the form is filled.
     *
     * @return array<string, string>
     */
    private function conditionAttributes(?Condition $condition): array
    {
        if (!$condition instanceof Condition) {
            return [];
        }

        return [
            'data-shown-when' => $condition->field,
            'data-shown-when-values' => json_encode($condition->values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        ];
    }

    /**
     * Takes out what is sent for the hidden fields before their children read it: a date that is not one, in a field
     * nobody sees, would otherwise refuse the whole form.
     *
     * @param array<string, list<Record>> $related
     */
    private function dropHidden(FormEvent $event, FieldSet $fieldSet, array $related): void
    {
        $sent = $event->getData();

        if (!\is_array($sent)) {
            return;
        }

        $form = $event->getForm();
        $input = [];

        // Whoever fills a field may fill the one its condition reads: every value the conditions need is among those sent.
        foreach ($fieldSet->fields as $key => $field) {
            if ($form->has($key)) {
                $value = $sent[$key] ?? null;
                // As the children read it: a box is checked when it is sent, and a text is trimmed.
                $input[$key] = FieldType::Boolean === $field->type ? null !== $value : (\is_string($value) ? StringUtil::trim($value) : $value);
            }
        }

        $event->setData(array_diff_key($sent, array_flip($this->values->validate($fieldSet, $input, $related)->hidden)));
    }

    /**
     * @param array<string, list<Record>> $related
     */
    private function submit(FormEvent $event, FieldSet $fieldSet, bool $record, array $related): void
    {
        $form = $event->getForm();
        $before = $form->getNormData();
        $before = \is_array($before) ? $before : [];

        $submitted = $event->getData();
        $submitted = \is_array($submitted) ? $submitted : [];

        $input = [];

        foreach ($fieldSet->fields as $key => $field) {
            if (FieldType::Formula === $field->type) {
                continue;
            }

            $shown = $form->has($key);
            $value = $shown ? ($submitted[$key] ?? null) : ($before[$key] ?? null);

            if ($shown && Visibility::Secret === $field->visibility && (null === $value || '' === $value)) {
                $value = $before[$key] ?? null;
            }

            if (null !== $value) {
                $input[$key] = $value;
            }
        }

        $validation = $this->values->validate($fieldSet, $input, $related, $before);

        if ($validation->isValid()) {
            $event->setData($record ? $validation->record() : $validation->record()->stored());
        }

        // A valid submission has no violation to show.
        foreach ($validation->violations as $violation) {
            if (!$form->has($violation->field)) {
                $form->addError($this->error('violation.hidden', $violation));

                continue;
            }

            $child = $form->get($violation->field);

            // A value the child could not read already says so.
            if ($child->isSynchronized()) {
                $child->addError($this->error('violation.'.$violation->code->value, $violation));
            }
        }
    }

    private function error(string $id, Violation $violation): FormError
    {
        $parameters = ['%limit%' => (string) $violation->limit];

        return new FormError($this->message($id, $parameters), $id, $parameters, null, $violation);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function message(string $id, array $parameters = []): string
    {
        if ($this->translator instanceof TranslatorInterface) {
            return $this->translator->trans($id, $parameters, self::DOMAIN);
        }

        /** @var array<string, string> $english */
        $english = require \dirname(__DIR__, 3).'/translations/phil_custom_fields.en.php';

        return strtr($english[$id] ?? $id, $parameters);
    }
}
