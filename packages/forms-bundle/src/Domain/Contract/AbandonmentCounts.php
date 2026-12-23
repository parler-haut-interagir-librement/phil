<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Domain\Contract;

use Phil\FormsBundle\Domain\Model\Form;

/**
 * How many times a form was left after each field was the last one touched: a total by field, without a date, a value or
 * anything about the visitor.
 */
interface AbandonmentCounts
{
    public function add(Form $form, string $field): void;

    /**
     * @return array<string, int> by field of the form, in its order; a field never left is 0
     */
    public function of(Form $form): array;

    /**
     * Counts from zero again, as after a change of the form's questions.
     */
    public function reset(Form $form): void;
}
