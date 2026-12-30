<?php

declare(strict_types=1);

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'deptrac' => [
        // The columns of VersionableEntity, which the entities use, are typed with the constants of DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            'UnwrapArrayFilter' => [
                'ignoreSourceCodeByRegex' => [
                    // The state holds texts and nulls only, and a null reads as an absent key; the filter is for the type.
                    '.*\\$state = array_filter\\(\\$version->state\\(\\), is_string\\(\\.\\.\\.\\)\\);.*',
                ],
            ],
            'UnwrapArrayMap' => [
                'ignoreSourceCodeByRegex' => [
                    // Doctrine binds an entity in a list as its identifier: the query is the same.
                    '.*\\$this->store->of\\(\\$class, array_map\\(.*',
                ],
            ],
            // The limit of the read of the replies of a thread only has to hold them all: more than the store has, or the
            // same number, reads the same.
            'IncrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    // The offset is only refused below zero.
                    '.*Identifier::page\\(\\$limit, 0\\);.*',
                    '.*\\$this->postsIn\\(\\$threadId, false, \\\\count\\(\\$this->posts\\) \\+ 1, 0\\).*',
                    // The database reads the first of the rows ordered newest first: asking for two reads the same row.
                    '.*->addOrderBy\\(\'p\\.id\', \'DESC\'\\)->setMaxResults\\(1\\)->getQuery\\(\\)->getResult\\(\\);.*',
                    // Doctrine counts the rows it deletes or updates as an integer; the zero is for the type only.
                    '.*return \\\\is_int\\(\\$deleted\\) \\? \\$deleted : 0;.*',
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                ],
            ],
            'DecrementInteger' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$this->postsIn\\(\\$threadId, false, \\\\count\\(\\$this->posts\\) \\+ 1, 0\\).*',
                    '.*return \\\\is_int\\(\\$deleted\\) \\? \\$deleted : 0;.*',
                    '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
                ],
            ],
            // The lists are only walked, counted or sorted again: a gap in the keys reads the same. The two ranges of
            // reassign() are spread without their keys; the identifiers of the threads and of the replies never meet, since
            // a reply that opens a thread is removed when the thread takes its identifier.
            'UnwrapArrayValues' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$votes = array_values\\(array_filter\\(\\$this->votes, .*',
                    '.*foreach \\(\\[\\.\\.\\.array_values\\(\\$this->threads\\), \\.\\.\\.array_values\\(\\$this->posts\\)\\] as \\$post\\).*',
                    '.*return array_values\\(array_filter\\(\\$this->posts, .*',
                    // The tags are made a list again by Identifier::tags().
                    '.*\\$thread->moveTo\\(\\$target->key\\(\\), array_values\\(array_intersect\\(.*',
                    // The identifiers are only walked, and counted once.
                    '.*\\$postIds = array_values\\(array_unique\\(\\$postIds\\)\\);.*',
                ],
            ],
            // The identifier of a reply that opens a merged thread is a ULID that Identifier::body() trims once more.
            'UnwrapTrim' => ['ignoreSourceCodeByRegex' => ['.*\\$opening = new Post\\(\\$from->id\\(\\), \\$into->id\\(\\), .*trim\\(.*']],
            // Two replies of the same instant read as one instant: either is the latest.
            'GreaterThan' => [
                'ignoreSourceCodeByRegex' => [
                    '.*\\$latest = null === \\$latest \\|\\| \\$post->createdAt\\(\\) > \\$latest \\? .*',
                    '.*if \\(\\$post->author\\(\\) === \\$author && \\(null === \\$latest \\|\\| \\$post->createdAt\\(\\) > \\$latest\\)\\) \\{.*',
                ],
            ],
            // The keys of the marks and of the votes join a ULID of 26 characters and a member, which holds no null byte:
            // the order of the parts, or their separator, never makes two keys meet.
            'Concat' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\$id\\."\\\\0"\\.\\$member;.*',
                    // The names of the tables hold no identifier: the separator never tells two keys apart.
                    '.*return \\$post::TABLE\\.\'\\|\'\\.\\$post->id\\(\\);.*',
                ],
            ],
            'ConcatOperandRemoval' => [
                'ignoreSourceCodeByRegex' => [
                    '.*return \\$id\\."\\\\0"\\.\\$member;.*',
                    // The names of the tables hold no identifier: the separator never tells two keys apart.
                    '.*return \\$post::TABLE\\.\'\\|\'\\.\\$post->id\\(\\);.*',
                ],
            ],
        ],
    ],
];
