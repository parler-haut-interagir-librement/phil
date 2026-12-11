<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

use Phil\Assessment\Exception\InvalidDocument;
use Phil\Assessment\Format\Fields;
use Phil\Assessment\Question\PartialCredit;
use Phil\Assessment\Question\QuestionType;

/**
 * Reads the `partial_credit` field of a question, the type's default when it is absent.
 *
 * @internal
 */
final class PartialCreditReader
{
    private function __construct()
    {
    }

    public static function read(Fields $fields, QuestionType $type): PartialCredit
    {
        if (!$fields->has('partial_credit')) {
            return $type->partialCredits()[0];
        }

        return PartialCredit::tryFrom($fields->string('partial_credit')) ?? throw InvalidDocument::at($fields->path().'.partial_credit', 'is not a partial credit');
    }
}
