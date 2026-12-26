<?php

declare(strict_types=1);

use Phil\MenuBuilderUi\Domain\ValueObject\Destination;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use Phil\MenuBuilderUi\Infrastructure\Http\EditorStatus;
use Phil\MenuBuilderUi\Infrastructure\Http\MenuBuilderController;
use Phil\MenuBuilderUi\Infrastructure\Http\OutlineForm;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests', 'config'],
    'deptrac' => [
        // The menus are those of phil/menu-bundle, kept with Doctrine and edited in pages rendered by Twig.
        'ruleset' => [
            'PhilMenuBuilderUi' => ['DefaultAllowed', 'Forbidden', 'PhilMenuBundleDomain', 'PhilMenuBundleApplication'],
        ],
    ],
    'twig' => ['paths' => ['templates']],
    'js' => ['paths' => ['assets']],
    'phpstan' => [
        // The fuzz target runs inside nikic/php-fuzzer, which gives it `$config`; PHPStan knows neither.
        'excludePaths' => ['tests/Fuzz/*'],
    ],
    'infection' => [
        'mutators' => [
            // Doctrine asks whether the hint is there, not its value.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*HINT_REFRESH, true.*']],
            // Only an address reads whether this machine is allowed.
            'FalseValue' => ['ignore' => [Destination::class.'::route']],
            // DBAL counts the rows in an int, and in a text only past its range; PHP reads a limit as it was written. The
            // name of a language is false only past the length of a locale. The casts only tell PHPStan so.
            'CastInt' => ['ignore' => [DoctrineOutlineRepository::class.'::write', OutlineForm::class.'::isTooLong']],
            'CastString' => ['ignore' => [MenuBuilderController::class.'::editPage']],
            // An entry that is in the outline has a place there.
            'LogicalOr' => ['ignore' => [EditorStatus::class.'::moved']],
            // Without its end, the loop goes on for ever below the first entry.
            'LogicalAnd' => ['ignore' => [MenuOutline::class.'::previousSiblingOf']],
        ],
    ],
    'fuzz' => [
        // The outline of a menu is read from the database on each page.
        'targets' => ['outline-json' => 'tests/Fuzz/outline-json.php'],
        'corpus' => 'tests/Fuzz/corpus',
    ],
    'docs' => ['translations' => 'blocking', 'words' => ['WCAG']],
];
