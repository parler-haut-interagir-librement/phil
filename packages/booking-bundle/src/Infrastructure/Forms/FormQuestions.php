<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\Forms;

use Override;
use Phil\BookingBundle\Application\Contract\AppointmentQuestions;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Exception\InvalidEntry;
use Phil\FormsBundle\Domain\Model\Entry;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\Repository\FormRepository;

/**
 * The questions of a type as a form of `phil/forms-bundle`: its entry keeps the answers, seals the sensitive ones and
 * deletes them after the form's own retention.
 */
final readonly class FormQuestions implements AppointmentQuestions
{
    public function __construct(
        private FormRepository $forms,
        private Submissions $submissions,
    ) {
    }

    /**
     * @throws GuestRefused when no form takes entries under the key
     */
    public function form(string $key): Form
    {
        $form = $this->forms->byKey($key);

        return $form instanceof Form && $form->isOpen() ? $form : throw GuestRefused::questionsClosed($key);
    }

    /**
     * The choices whose places are all taken, by field.
     *
     * @return array<string, list<string>>
     */
    public function fullChoices(Form $form): array
    {
        return $this->submissions->fullChoices($form);
    }

    /**
     * @throws GuestRefused when no form takes entries under the key
     * @throws InvalidEntry when an answer is not accepted
     */
    #[Override]
    public function answer(string $form, array $answers, string $locale, ?string $holder): string
    {
        return $this->submissions->submit($this->form($form), $answers, $locale, $holder)->id;
    }

    #[Override]
    public function withdraw(string $entry): void
    {
        $found = $this->forms->entry($entry);

        if ($found instanceof Entry) {
            $this->forms->remove($found);
        }
    }
}
