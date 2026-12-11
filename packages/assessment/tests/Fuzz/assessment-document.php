<?php

declare(strict_types=1);

/*
 * The reader of the exchange format on documents nobody wrote: `AssessmentDocument::fromJson()`, then each question it
 * read marking an answer read from the same text. Each returns or throws an AssessmentException; nothing else escapes,
 * and a document read back writes and reads the same.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\Assessment\Exception\AssessmentException;
use Phil\Assessment\Format\AssessmentDocument;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $document = AssessmentDocument::fromJson($input);
    } catch (AssessmentException) {
        return;
    }

    if ($document->toJson() !== AssessmentDocument::fromJson($document->toJson())->toJson()) {
        throw new LogicException('A document read back does not write the same.');
    }

    foreach ($document->questions as $question) {
        foreach (['a', ['a', 'b'], ['a' => 'b'], '3.14', $input] as $raw) {
            try {
                $question->interaction->score($question->interaction->answer($raw));
                $question->interaction->presentation($input);
            } catch (AssessmentException) {
                continue;
            }
        }
    }
});
$config->setMaxLen(4096);
