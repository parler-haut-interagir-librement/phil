<?php

declare(strict_types=1);

use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Domain\LinkSyntax;
use Phil\WikiBundle\Domain\Slugs;
use Phil\WikiBundle\Infrastructure\Doctrine\DoctrineWikiRepository;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'phpstan' => [
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // The links are read in the text of a run that starts at its first character: a link of a run of the renderer
            // always begins at offset 0, so adding or taking away that offset reads the same.
            'Plus' => ['ignoreSourceCodeByRegex' => ['.*substr_replace\\(\\$html, \\$anchor, \\$start \\+ \\$link->offset.*']],
            // The text a regular expression reads is a string already, and the group of a title always takes part in a
            // match: the casts only fix the type for the analyser.
            'CastString' => ['ignoreSourceCodeByRegex' => ['.*\\$whole = \\(string\\) \\$whole;.*', '.*\\$title = \\(string\\) \\$decode\\(.*']],
            // `find()` of the links answers [] for a text without `[[` as the search of the links does on any text.
            'ReturnRemoval' => ['ignore' => [LinkSyntax::class.'::find']],
            // A match starts at offset 0 or later: the end of the previous one, -1 or 0, admits the first match alike.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*\\$end = 0;.*', '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*']],
            // The offset of a listing is only checked for its sign, and a DQL update always answers an integer.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*Identifier::page\\(\\$limit, 0\\);.*',
                '.*listable\\(\\$wiki, \\$reader, \\$limit, 0\\).*',
                '.*return \\\\is_int\\(\\$changed\\) \\? \\$changed : 0;.*',
            ]],
            // Only one of the siblings named is given: the move refuses both, so `??` reads the same in either order.
            'Coalesce' => ['ignore' => [Pages::class.'::indexBeside']],
            // A slugger holds no state: a new one at each call answers as the one kept.
            'AssignCoalesce' => ['ignore' => [Slugs::class.'::of']],
            // The slugs are only kept as keys, then read with isset(): a false value holds for a true one.
            'TrueValue' => ['ignoreSourceCodeByRegex' => [
                // Doctrine looks for the hint with isset() too, whatever its value.
                '.*setHint\\(Query::HINT_REFRESH, true\\).*',
                '.*\\$targets\\[\\$link->targetSlug\\(\\)\\] = true;.*',
                '.*\\$held\\[\\$(page|redirect)->slug\\(\\)\\] = true;.*',
            ]],
            // What goes through array_slice(), usort() or array_flip() takes new keys there: the list before them is
            // never read by its keys.
            'UnwrapArrayValues' => ['ignoreSourceCodeByRegex' => [
                '.*return \\\\array_slice\\(array_values\\(array_filter\\(\\$pages,.*',
                '.*\\$orphans = array_values\\(array_filter\\(.*',
                '.*return \\\\array_slice\\(array_values\\(\\$revisions\\), \\$offset, \\$limit\\);.*',
                '.*byTitle\\(array_values\\(\\$linking\\)\\).*',
                '.*\\$redirects = array_values\\(array_filter\\(\\$this->redirects,.*',
                '.*return array_values\\(array_filter\\(\\$this->pages, static fn \\(Page \\$page\\): bool => \\$page->wiki\\(\\) === \\$wiki\\)\\);.*',
            ]],
            // The configuration refuses a page route without a creation route and the other way round, and the types of
            // the levels are those of their nodes: the conditions below hold together or not at all.
            'LogicalAnd' => ['ignoreSourceCodeByRegex' => [
                '.*\\\\is_array\\(\\$levels\\[\'names\'\\]\\) && \\\\is_int.*',
                '.*null !== \\$routes\\[\'page\'\\] && null !== \\$routes\\[\'create\'\\].*',
            ]],
            // Doctrine flushes at the end of a transaction: the flush before its close adds nothing.
            'MethodCallRemoval' => ['ignore' => [
                DoctrineWikiRepository::class.'::remove::70',
                DoctrineWikiRepository::class.'::replace::416',
            ]],
        ],
    ],
    'fuzz' => [
        // The reader of the [[ ]] links, the runs of inline HTML and the title matcher, on any text a page could hold.
        'targets' => [
            'wiki-links' => 'tests/Fuzz/wiki-links.php',
        ],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
