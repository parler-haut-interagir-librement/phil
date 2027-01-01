<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // Doctrine counts the rows it deletes or updates as an integer; the zero is for the type only.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                    '.*return \\\\is_int\\(\\$moved\\) \\? \\$moved : 0;.*',
                ],
            ],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                    '.*return \\\\is_int\\(\\$moved\\) \\? \\$moved : 0;.*',
                ],
            ],
            // The identifiers are only walked or bound to an IN list: a gap in the keys reads the same. The ideas, the
            // updates and the consultations are keyed by ULIDs, which never meet, so that spreading them keeps them all.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*supportedAmong\\(Identifier::member\\(\\$member\\), array_values\\(array_unique\\(.*',
                    '.*foreach \\(\\[\\.\\.\\.array_values\\(\\$this->ideas\\), \\.\\.\\.array_values\\(\\$this->updates\\), \\.\\.\\.array_values\\(\\$this->consultations\\)\\] as \\$row\\).*',
                ],
            ],
            // Doctrine asks whether the hint is set, never for its value.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*setHint\\(Query::HINT_REFRESH, true\\).*']],
            // The members deleted by batches keep the query small; deleting them one by one deletes the same rows.
            'UnwrapArrayChunk' => ['ignoreSourceCodeByRegex' => ['.*foreach \\(array_chunk\\(\\$present, self::BATCH\\) as \\$members\\).*']],
            // The keys of the supports join a ULID of 26 characters and a member, which holds no null byte: the order of
            // the parts, or their separator, never makes two keys meet.
            'Concat' => ['ignoreSourceCodeByRegex' => ['.*return \\$ideaId\\."\\\\0"\\.\\$member;.*']],
            'ConcatOperandRemoval' => ['ignoreSourceCodeByRegex' => ['.*return \\$ideaId\\."\\\\0"\\.\\$member;.*']],
        ],
    ],
];
