<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Http;

use Phil\BookingBundle\Application\Contract\CurrentHolder;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\BookingBundle\Domain\ValueObject\PageType;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\BookingBundle\Infrastructure\Forms\FormQuestions;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\FormsBundle\Domain\Model\Form;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Builds the booking form of a type, and reads what it sent.
 */
final readonly class GuestForms
{
    public function __construct(
        private FormFactoryInterface $forms,
        private TranslatorInterface $translator,
        private ?FormQuestions $questions = null,
        private ?SessionPackages $packages = null,
        private ?CurrentHolder $holder = null,
    ) {
    }

    /**
     * @param bool $withPackages whether the packages of the person signed in may pay
     *
     * @return FormInterface<array<string, mixed>|null>
     *
     * @throws GuestRefused when the form of the type's questions takes no answer
     */
    public function create(PageType $page, bool $withPackages = true): FormInterface
    {
        $options = ['packages' => $withPackages ? $this->packagesFor($page) : []];

        if (null !== $page->form && $this->questions instanceof FormQuestions) {
            $form = $this->questions->form($page->form);
            $options += ['questions' => $form, 'full_choices' => $this->questions->fullChoices($form)];
        }

        return $this->forms->createNamed('booking', GuestBookingType::class, null, $options);
    }

    public function holder(): ?string
    {
        return $this->holder?->current();
    }

    /**
     * @param array<string, mixed> $data the data of a valid form
     *
     * @throws InvalidDefinition when a value is not one
     */
    public function guest(array $data, string $locale): GuestDetails
    {
        $text = static fn (string $field): string => \is_string($data[$field] ?? null) ? $data[$field] : '';

        return new GuestDetails($text('name'), $text('email'), $text('note'), $locale);
    }

    /**
     * Puts each refusal of the answers on its own question.
     *
     * @param FormInterface<array<string, mixed>|null> $form
     */
    public function refuse(FormInterface $form, InvalidEntry $invalid): void
    {
        $answers = $form->has('answers') ? $form->get('answers') : $form;
        $definition = $answers->getConfig()->getOption('phil_form');
        $fields = $definition instanceof Form ? array_column($definition->fields(), null, 'name') : [];

        foreach ($invalid->errors as $name => $error) {
            $target = $answers->has($name) ? $answers->get($name) : $form;
            $parameters = isset($fields[$name]) ? $fields[$name]->errorParameters($error) : [];
            $target->addError(new FormError($this->translator->trans('phil_forms.error.'.$error, $parameters, 'phil_forms')));
        }
    }

    /**
     * @return array<string, string> the identifiers of the packages that pay for the type, by label
     */
    private function packagesFor(PageType $page): array
    {
        $holder = $this->holder();

        if (null === $holder || !$this->packages instanceof SessionPackages) {
            return [];
        }

        $choices = [];

        foreach ($this->packages->usable($holder, $page->type->id) as $rank => $package) {
            $choices[$this->translator->trans('form.package_choice', ['rank' => $rank + 1, 'left' => $this->packages->left($package), 'sessions' => $package->sessions], Refusals::DOMAIN)] = $package->id;
        }

        return $choices;
    }
}
