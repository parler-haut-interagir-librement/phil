<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'fuzz' => [
        // Documents of the exchange format and CSV files of questions nobody wrote, from the seeds of
        // tests/Fuzz/corpus/<target>.
        'targets' => [
            'assessment-document' => 'tests/Fuzz/assessment-document.php',
            'assessment-question-csv' => 'tests/Fuzz/assessment-question-csv.php',
        ],
    ],
    'infection' => [
        'mutators' => [
            // PHP turns a key of digits into a whole number whatever its cast: the cast only gives PHPStan the string
            // keys an answer and a map hold.
            'CastString' => [
                'ignoreSourceCodeByRegex' => ['.*\\$map\\[\\(string\\) \\$name\\] = \\$item;', '.*\\$filled\\[\\(string\\) \\$id\\] = \\$text;'],
            ],
            // PHP reads the digits a pattern matched as a whole number in an arithmetic operation, cast or not.
            'CastInt' => [
                'ignoreSourceCodeByRegex' => ['.*\\$units = \\(int\\) \\$parts\\[2\\] \\* self::ONE.*'],
            ],
            // A share is kept reduced: 0/2 is 0/1 once built.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => ['.*return new self\\(0, 1\\);'],
            ],
            // The public properties of a stimulus are the fields of the format, in the same order: json_encode() writes
            // the same object without the conversion, which keeps the format apart from the class.
            'UnwrapArrayMap' => [
                'ignoreSourceCodeByRegex' => ['.*\'stimuli\' => array_map\\(QuestionFormat::stimulusToArray\\(\\.\\.\\.\\), \\$this->stimuli\\),'],
            ],
            // A single choice and a multiple choice share all or nothing as their first partial credit, the only one the
            // type gives a question that names none.
            'Ternary' => [
                'ignoreSourceCodeByRegex' => ['.*PartialCreditReader::read\\(\$fields, \$multiple \? QuestionType::MultipleChoice : QuestionType::SingleChoice\).*'],
            ],
            // The grader refuses a version the bank lost before the distractor analysis reads it: the null-safe call
            // is never given null, and only gives the type its null.
            'NullSafePropertyCall' => [
                'ignoreSourceCodeByRegex' => ['\\$interaction = \\$questions->find\\(\\$item->question, \\$item->version\\)\\?->interaction;'],
            ],
        ],
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
