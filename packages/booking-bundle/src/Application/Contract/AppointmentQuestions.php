<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

/**
 * The questions a type asks and where the answers are kept. The adapter of the bundle uses `phil/forms-bundle`.
 */
interface AppointmentQuestions
{
    /**
     * Keeps the answers.
     *
     * @param string                  $form    the key of the form
     * @param array<array-key, mixed> $answers by field
     *
     * @return string the identifier of the entry, of at most 36 characters
     */
    public function answer(string $form, array $answers, string $locale, ?string $holder): string;

    /**
     * Deletes an entry whose appointment was not booked after all.
     */
    public function withdraw(string $entry): void;
}
