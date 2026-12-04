<?php

declare(strict_types=1);

namespace Phil\FieldLayoutBundle\Infrastructure\Form;

use LogicException;
use Override;
use Phil\FieldLayout\Decision;
use Phil\FieldLayout\FieldLayout;
use Phil\FieldLayout\LayoutJudge;
use Phil\FieldLayout\Placement;
use Phil\FieldLayout\PlacementState;
use Phil\FieldLayout\Tab;
use Phil\FieldLayoutBundle\Application\BrowserRules;
use Phil\FieldLayoutBundle\Application\LayoutContext;
use Phil\FieldLayoutBundle\Application\Layouts;
use Phil\FormLogic\Contract\Expression;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\ResolvedFormTypeInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An edit form laid out by a declared layout: one child per placement, named by its handle, in tabs and rows of
 * quarters, with the label, instructions, tip and warning of its placement.
 *
 * The data is the record's values, by handle. On submission, the layout is judged on the server before any child reads
 * the request, whatever the browser showed, locked or sent: a hidden placement is neither validated nor written, unless
 * it is always saved; a read-only placement keeps its stored value; a handle the request leaves out keeps its stored
 * value, except a checkbox and a multiple choice, which a browser leaves out when nothing is checked. The conditions read
 * the values as the browser's controllers read them: the submitted texts, a checkbox as true or false, a list of choices.
 *
 * In the page, the form carries the logic controller of phil/form-logic, which shows and hides the placements and
 * computes which are editable, with the context variables written in, and the lock controller of this bundle, which
 * locks the read-only ones.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class FieldLayoutType extends AbstractType
{
    /** The attribute of the form's configuration that holds its LayoutState. */
    public const string STATE = 'phil_field_layout';

    public const string LOGIC_CONTROLLER = 'phil--form-logic--logic';

    public const string LOCK_CONTROLLER = 'phil--field-layout-bundle--lock';

    public function __construct(
        private readonly Layouts $layouts,
        private readonly LayoutContext $context,
        private readonly LayoutJudge $judge = new LayoutJudge(),
        private readonly BrowserRules $rules = new BrowserRules(),
    ) {
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['layout', 'fields']);
        $resolver->setDefaults([
            'context' => [],
            'data_class' => null,
            'empty_data' => [],
            'error_bubbling' => false,
        ]);
        $resolver->setAllowedTypes('layout', [FieldLayout::class, 'string']);
        $resolver->setAllowedTypes('fields', 'array');
        $resolver->setAllowedTypes('context', 'array');
        $resolver->setInfo('layout', 'The layout, or the name of a layout of the configuration or of a source.');
        $resolver->setInfo('fields', 'The form type of each field the layout places, by field: a type class, or [type class, options].');
        $resolver->setInfo('context', 'Values of context variables, by name, before those of the providers.');
        $resolver->setNormalizer('layout', fn (Options $options, FieldLayout|string $layout): FieldLayout => $layout instanceof FieldLayout ? $layout : $this->layouts->get($layout));
        $resolver->setNormalizer('fields', static function (Options $options, array $fields): array {
            $normalized = [];

            foreach ($fields as $field => $definition) {
                [$type, $childOptions] = \is_array($definition) ? array_values($definition) + [1 => []] : [$definition, []];

                if (!\is_string($type) || !is_a($type, FormTypeInterface::class, true) || !\is_array($childOptions)) {
                    throw new InvalidOptionsException(\sprintf('The field "%s" is a form type class, or [form type class, options].', $field));
                }

                $normalized[(string) $field] = [$type, $childOptions];
            }

            return $normalized;
        });
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var FieldLayout $layout */
        $layout = $options['layout'];
        /** @var array<string, array{class-string<FormTypeInterface<mixed>>, array<string, mixed>}> $fields */
        $fields = $options['fields'];
        /** @var array<array-key, mixed> $given */
        $given = $options['context'];

        $placed = [];

        foreach ($layout->placements() as $placement) {
            $placed[$placement->field] = true;
        }

        $unknown = array_keys(array_diff_key($placed, $fields) + array_diff_key($fields, $placed));

        if ([] !== $unknown) {
            throw new InvalidOptionsException(\sprintf('The fields and the layout differ on "%s": give the form type of each field the layout places, and of no other.', implode('", "', $unknown)));
        }

        $children = [];

        foreach ($layout->placements() as $handle => $placement) {
            [$type, $childOptions] = $fields[$placement->field];
            $children[$handle] = [$type, $this->childOptions($placement, $childOptions)];
            $builder->add($handle, $type, $children[$handle][1]);
        }

        $state = new LayoutState($layout, $this->context->values($layout, $given), $children);
        $builder->setAttribute(self::STATE, $state);
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($state): void {
            $this->judge($event, $state);
        });
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $state = $this->state($form);
        $decision = $state->decision ?? $this->judge->judge($state->layout, [], $this->browserValues($form), $state->context);

        $view->vars['tabs'] = array_map(static fn (Tab $tab): array => [
            'name' => $tab->name,
            'label' => $tab->label,
            'rows' => array_map(static fn (array $row): array => array_map(static fn (Placement $placement): string => $placement->handle, $row), $tab->rows()),
        ], $state->layout->tabs);

        foreach ($state->layout->placements() as $handle => $placement) {
            $child = $view->children[$handle];
            $placementState = $decision->state($handle) ?? PlacementState::Editable;

            if ($state->decision instanceof Decision && !\array_key_exists($handle, $decision->values)) {
                // Kept by the judgement, not disabled by the application: shown as the application built it.
                self::disable($child, true === ($state->children[$handle][1]['disabled'] ?? false));
            }

            $child->vars['field_layout'] = [
                'handle' => $handle,
                'width' => $placement->width->value,
                'tip' => $placement->tip,
                'warning' => $placement->warning,
                'state' => $placementState->value,
            ];

            if (PlacementState::ReadOnly === $placementState) {
                $child->vars['attr'] = ['readonly' => 'readonly', 'aria-readonly' => 'true', 'data-field-layout-locked' => ''] + $this->array($child->vars['attr'] ?? []);
            }

            // Before the unique prefix of the child: its row is the bundle's, its widget its own.
            $prefixes = array_values($this->array($child->vars['block_prefixes'] ?? []));
            array_splice($prefixes, -1, 0, ['phil_field_layout_entry']);
            $child->vars['block_prefixes'] = $prefixes;
        }

        $browser = $this->browserAttributes($state);
        $view->vars['field_layout_attr'] = $browser;

        if ($form->isRoot()) {
            $view->vars['attr'] = $this->mergeAttributes($this->array($view->vars['attr'] ?? []), $browser);
        }
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'phil_field_layout';
    }

    private function judge(FormEvent $event, LayoutState $state): void
    {
        $form = $event->getForm();
        $raw = $event->getData();
        $raw = \is_array($raw) ? $raw : [];

        $submitted = [];

        foreach ($state->children as $handle => $child) {
            $control = $form->get($handle);

            if (\array_key_exists($handle, $raw)) {
                $submitted[$handle] = $this->browserValue($control, $raw[$handle]);
            } elseif ($this->isCheckbox($control)) {
                $submitted[$handle] = false;
            } elseif (true === $control->getConfig()->getOption('multiple')) {
                $submitted[$handle] = [];
            }
        }

        $decision = $this->judge->judge($state->layout, $submitted, $this->browserValues($form), $state->context);
        $state->decision = $decision;

        foreach ($state->children as $handle => [$type, $options]) {
            if (!\array_key_exists($handle, $decision->values)) {
                // Disabled, it is neither read from the request, nor validated, nor written: the stored value stays.
                $form->add($handle, $type, ['disabled' => true] + $options);
            }
        }
    }

    /**
     * The stored values as the browser reads them from the rendered controls.
     *
     * @template TData
     *
     * @param FormInterface<TData> $form
     *
     * @return array<string, mixed>
     */
    private function browserValues(FormInterface $form): array
    {
        $values = [];

        foreach ($this->state($form)->children as $handle => $child) {
            $control = $form->get($handle);
            $values[$handle] = $this->browserValue($control, $control->getViewData());
        }

        return $values;
    }

    /**
     * A value as the controllers of the browser read it: a checkbox as true or false, an empty text as no value, the
     * checked choices as a list.
     *
     * @param FormInterface<mixed> $control
     */
    private function browserValue(FormInterface $control, mixed $value): mixed
    {
        if ($this->isCheckbox($control)) {
            return null !== $value && false !== $value;
        }

        if (\is_array($value)) {
            return true === $control->getConfig()->getOption('multiple') ? array_values($value) : $value;
        }

        return '' === $value ? null : $value;
    }

    /**
     * @param FormInterface<mixed> $control
     */
    private function isCheckbox(FormInterface $control): bool
    {
        for ($type = $control->getConfig()->getType(); $type instanceof ResolvedFormTypeInterface; $type = $type->getParent()) {
            if ($type->getInnerType() instanceof CheckboxType) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function childOptions(Placement $placement, array $options): array
    {
        $options['property_path'] = '['.$placement->handle.']';

        if (null !== $placement->label) {
            $options['label'] = $placement->label;
        }

        if (null !== $placement->instructions) {
            $options['help'] = $placement->instructions;
        }

        return $options;
    }

    /**
     * The attributes of the form element: the controllers that replay the conditions, with their steps.
     *
     * @return array<string, string>
     */
    private function browserAttributes(LayoutState $state): array
    {
        $steps = $this->rules->steps($state->layout, $state->context);

        if ([] === $steps) {
            return [];
        }

        $locks = array_any($state->layout->placements(), static fn (Placement $placement): bool => $placement->editableWhen instanceof Expression);

        return [
            // The lock controller first: it listens to the logic controller, which judges as soon as it connects.
            'data-controller' => ($locks ? self::LOCK_CONTROLLER.' ' : '').self::LOGIC_CONTROLLER,
            'data-'.self::LOGIC_CONTROLLER.'-steps-value' => json_encode($steps, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION),
        ];
    }

    /**
     * @param array<array-key, mixed> $attr
     * @param array<string, string>   $added
     *
     * @return array<array-key, mixed>
     */
    private function mergeAttributes(array $attr, array $added): array
    {
        if (isset($added['data-controller'], $attr['data-controller']) && \is_string($attr['data-controller'])) {
            $added['data-controller'] = trim($attr['data-controller'].' '.$added['data-controller']);
        }

        return $added + $attr;
    }

    private static function disable(FormView $view, bool $disabled): void
    {
        $view->vars['disabled'] = $disabled;

        foreach ($view->children as $child) {
            self::disable($child, $disabled);
        }
    }

    /**
     * @template TData
     *
     * @param FormInterface<TData> $form
     */
    private function state(FormInterface $form): LayoutState
    {
        $state = $form->getConfig()->getAttribute(self::STATE);

        return $state instanceof LayoutState ? $state : throw new LogicException('The form was not built by FieldLayoutType.');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function array(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }
}
