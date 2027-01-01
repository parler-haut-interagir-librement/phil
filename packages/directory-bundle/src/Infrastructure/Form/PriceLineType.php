<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Infrastructure\Form;

use Override;
use Phil\ContentBundle\Domain\Capability\CapabilityText;
use Phil\DirectoryBundle\Infrastructure\Money\PriceLine;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\MoneyBundle\Application\AcceptedCurrencies;
use Phil\MoneyBundle\Infrastructure\Form\MoneyType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A line of the prices of a listing: who or what it is for, an amount or the box that says it is free, and a note.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class PriceLineType extends AbstractType
{
    private readonly FormErrors $errors;

    public function __construct(
        private readonly AcceptedCurrencies $accepted,
        private readonly ?TranslatorInterface $translator = null,
    ) {
        $this->errors = new FormErrors($translator);
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'phil_directory.price_label', 'required' => false, 'attr' => ['maxlength' => CapabilityText::LINE_LENGTH]])
            ->add('amount', MoneyType::class, ['label' => 'phil_directory.price_amount', 'required' => false])
            ->add('free', CheckboxType::class, ['label' => 'phil_directory.price_free', 'required' => false])
            ->add('note', TextType::class, ['label' => 'phil_directory.price_note', 'required' => false, 'attr' => ['maxlength' => CapabilityText::LINE_LENGTH]]);
        WrittenEntries::addControls($builder);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $line = $event->getData();
            $amount = \is_array($line) ? $line['amount'] ?? null : null;
            $offered = array_map(static fn (Currency $currency): string => $currency->code, $this->accepted->all());

            if ($amount instanceof Money && !\in_array($amount->currency->code, $offered, true)) {
                // Saved again under a currency of the list, the amount would be another price.
                $event->getForm()->add('amount', MoneyType::class, ['label' => 'phil_directory.price_amount', 'required' => false, 'currencies' => [...$offered, $amount->currency->code]]);
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $this->check($event->getForm());
        });
    }

    /**
     * Names the fields of the amount, which MoneyType leaves without a label.
     */
    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $amount = $view->children['amount'];
        /** @var string $id */
        $id = $amount->vars['id'];
        $amount->vars['label_attr'] = ['id' => $id.'_label'];
        $this->describe($amount->children['amount'], 'aria-labelledby', $id.'_label');

        if (isset($amount->children['currency'])) {
            $this->describe($amount->children['currency'], 'aria-label', $this->translator?->trans('phil_directory.price_currency', [], 'phil_directory') ?? 'phil_directory.price_currency');
        }
    }

    private function describe(FormView $field, string $attribute, string $value): void
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $field->vars['attr'];
        $field->vars['attr'] = [$attribute => $value] + $attributes;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'phil_directory', 'error_bubbling' => false]);
    }

    /**
     * @param array<array-key, mixed> $entry of a valid form
     *
     * @return array{label: string, free: bool, amount: string|null, currency: string|null, note: string|null}
     */
    public static function toContent(array $entry): array
    {
        $label = $entry['label'] ?? null;
        $label = \is_string($label) ? $label : '';

        $note = $entry['note'] ?? null;
        $note = \is_string($note) ? $note : null;

        $amount = $entry['amount'] ?? null;

        return ($amount instanceof Money ? PriceLine::of($label, $amount, $note) : PriceLine::free($label, $note))->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromLine(PriceLine $line, int $position): array
    {
        return ['position' => $position, 'label' => $line->label, 'amount' => $line->amount, 'free' => !$line->amount instanceof Money, 'note' => $line->note];
    }

    /**
     * @param FormInterface<mixed> $line
     */
    private function check(FormInterface $line): void
    {
        $label = $line->get('label');
        $amount = $line->get('amount');
        $money = $amount->getData();

        if (null === $label->getData()) {
            $label->addError($this->errors->error('phil_directory.price_label_empty'));
        }

        foreach ([$label, $line->get('note')] as $field) {
            $text = $field->getData();

            if (\is_string($text) && 1 === preg_match('/\A.{'.CapabilityText::LINE_LENGTH.'}./us', $text)) {
                $field->addError($this->errors->error('phil_directory.words_long', ['%max%' => CapabilityText::LINE_LENGTH]));
            }
        }

        if (true === $line->get('free')->getData()) {
            if ($money instanceof Money) {
                $amount->addError($this->errors->error('phil_directory.price_free_amount'));
            }
        } elseif (WrittenEntries::isRead($amount) && (!$money instanceof Money || !$money->isPositive())) {
            $amount->addError($this->errors->error('phil_directory.price_amount_empty'));
        }
    }
}
