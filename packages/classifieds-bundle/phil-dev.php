<?php

declare(strict_types=1);

use Phil\ClassifiedsBundle\Application\AdBoard;
use Phil\ClassifiedsBundle\Application\AdRules;
use Phil\ClassifiedsBundle\Application\AdUpkeep;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Category\Field;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\PlainText;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdRepository;
use Phil\ClassifiedsBundle\Infrastructure\Doctrine\DoctrineAdResponseRepository;
use Phil\ClassifiedsBundle\Infrastructure\Twig\ClassifiedsExtension;
use Phil\ClassifiedsBundle\Integration\Calendar\CalendarHandoverEvents;
use Phil\ClassifiedsBundle\PhilClassifiedsBundle;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'deptrac' => [
        // The repositories query through the Doctrine ORM, under the lock of Doctrine DBAL.
        'allow' => ['^Doctrine\\\\DBAL\\\\.*', '^Doctrine\\\\ORM\\\\.*'],
    ],
    'infection' => [
        'mutators' => [
            // One answer per author, kept to ask once: asked again, it is the same.
            'AssignCoalesce' => ['ignore' => [AdBoard::class.'::search']],
            // Doctrine only gives back the ads of the kind; another store may not.
            'LogicalOr' => ['ignore' => [AdBoard::class.'::search']],
            // One ad read past the limit, or two, says that there are more; one response accepted, or two, that contact was
            // made.
            'IncrementInteger' => ['ignore' => [AdBoard::class.'::search', DoctrineAdResponseRepository::class.'::hasMadeContact', ConcurrentChange::class.'::meanwhile']],
            // No line is shorter than 0 character; `4` alone is the whole match and its first end; the code of an
            // exception no one reads.
            'DecrementInteger' => ['ignore' => [AdQuery::class.'::words', Field::class.'::wanted', ConcurrentChange::class.'::meanwhile']],
            // The rules of the ad check its category first: it is always found.
            'NullSafePropertyCall' => ['ignore' => [AdRules::class.'::minimumAge']],
            // Each spares work whose result is the same: no reminder of an expired ad, all of no word, nothing to delete.
            'ReturnRemoval' => ['ignore' => [AdUpkeep::class.'::sweep', AdQuery::class.'::admitsText', DoctrineAdRepository::class.'::remove']],
            // PHP adds a boolean as an integer.
            'CastInt' => ['ignore' => [AdUpkeep::class.'::purge', DoctrineAdRepository::class.'::forgetReporter']],
            // Only an ad that closed has a date until which it is shown.
            'LogicalAnd' => ['ignore' => [Ad::class.'::isShownAt']],
            // The text is valid UTF-8 by then: `preg_replace()` gives no null.
            'CastString' => ['ignore' => [PlainText::class.'::lines']],
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignore' => [DoctrineAdRepository::class.'::change', DoctrineAdResponseRepository::class.'::current', DoctrineAdResponseRepository::class.'::pending']],
            // The store reads the identifiers, not their keys.
            'UnwrapArrayValues' => ['ignore' => [ClassifiedsExtension::class.'::covers']],
            // The words for an amount ICU fails to format, which it never does here.
            'Concat' => ['ignore' => [ClassifiedsExtension::class.'::price']],
            'ConcatOperandRemoval' => ['ignore' => [ClassifiedsExtension::class.'::price']],
            // An occurrence that ends at the instant is not read.
            'GreaterThan' => ['ignore' => [CalendarHandoverEvents::class.'::next']],
            // The parameter is a list in every kernel.
            'CastArray' => ['ignore' => [PhilClassifiedsBundle::class.'::loadExtension']],
        ],
    ],
];
