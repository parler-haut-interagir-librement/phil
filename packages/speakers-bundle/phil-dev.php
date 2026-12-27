<?php

declare(strict_types=1);

use Phil\SpeakersBundle\Application\AvailabilityPlanner;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\SpeakerSpace;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Infrastructure\DependencyInjection\SpeakersServices;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\LockedRow;
use Phil\SpeakersBundle\Infrastructure\Http\SlidesResponse;
use Phil\SpeakersBundle\Infrastructure\Storage\FilesystemSlideStorage;

// Two spans that start or end at the same instant give the same bound, whichever of the two it is read from.
$sameInstant = ['ignore' => [AvailabilityWindows::class.'::__construct', AvailabilityWindows::class.'::intersect', AvailabilityWindows::class.'::without']];

// A key with a NUL byte finds nothing on SQLite either way: the suite of PostgreSQL, which cuts it there, proves the
// check. An empty list of keys finds nothing too, one query later.
$noKey = [
    DoctrineFeedbackRepository::class.'::ofTalks',
    DoctrineFeedbackRepository::class.'::ofAuthors',
    DoctrineMessageRepository::class.'::counts',
    DoctrineParticipationRepository::class.'::select',
    DoctrineTalkRepository::class.'::ofEvent',
    DoctrineTalkRepository::class.'::ofSpeaker',
    DoctrineTalkRepository::class.'::speakers',
    DoctrineTalkRepository::class.'::slidesOf',
    DoctrineTalkRepository::class.'::withdraw',
];
$many = [DoctrineSpeakerEventRepository::class.'::many', DoctrineSpeakerRepository::class.'::many', DoctrineTalkRepository::class.'::many'];

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else. Each mutant ignored here changes nothing a caller can see.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'infection' => [
        'mutators' => [
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*Query::HINT_REFRESH, true.*']],
            'GreaterThan' => $sameInstant,
            'GreaterThanOrEqualTo' => $sameInstant,
            'LessThanOrEqualTo' => $sameInstant,
            // The spans and the talks are sorted: none of those that follow is another case.
            'Break_' => ['ignore' => [AvailabilityWindows::class.'::without']],
            'Continue_' => ['ignore' => [AvailabilityPlanner::class.'::conflicts']],
            // The lists are read by their values, never by their keys; a key given twice is read once by the database.
            'UnwrapArrayValues' => ['ignore' => [
                AvailabilityPlanner::class.'::common',
                AvailabilityWindows::class.'::atLeast',
                SpeakerPages::class.'::programme',
                SpeakerSpace::class.'::talks',
                SpeakersServices::class.'::references',
                ...$many,
            ], 'ignoreSourceCodeByRegex' => ['.*array_filter\(\$this->talks->ofSpeaker.*', '.*\$this->events->many\(.*']],
            'UnwrapArrayUnique' => ['ignore' => [SpeakerPages::class.'::page', SpeakerPages::class.'::programme', SpeakerSpace::class.'::talks']],
            // Doctrine reads the identifier of an entity given for one.
            'UnwrapArrayMap' => ['ignoreSourceCodeByRegex' => ['.*static fn \(Talk \$talk\): string => \$talk->id, .*', '.*array_column\(\$rows, \'number\', \'talk\'\).*']],
            'UnwrapArrayFilter' => ['ignore' => $many],
            'ArrayAll' => ['ignore' => $noKey],
            'ReturnRemoval' => ['ignore' => [
                ...$noKey,
                // The insert that follows fails on the primary key, and says no as well: the check spares a
                // transaction of PostgreSQL that failure.
                DoctrineMessageRepository::class.'::claim',
            ]],
            'ArrayItemRemoval' => ['ignore' => [
                DoctrineMessageRepository::class.'::claim',
                // SQLite reads the feedback along its key, in this order already: PostgreSQL proves it.
                DoctrineFeedbackRepository::class.'::ofTalks',
            ]],
            'Throw_' => ['ignore' => [LockedRow::class.'::with']],
            // The end of a talk is set with its start.
            'LogicalAnd' => ['ignore' => [
                Talk::class.'::interval',
                // Both packages are installed here.
                SpeakersServices::class.'::application',
                // A directory made is there.
                FilesystemSlideStorage::class.'::write',
            ]],
            'LogicalOr' => ['ignore' => [SpeakersServices::class.'::mails']],
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => [
                // The least is a minute all the same.
                '.*int \$minutes = 1\).*',
                // Any length beyond that of the type tells a longer content apart.
                '.*getFromName\(\'mimetype\', 100\).*',
                // No file is refused as an empty one.
                '.*filesize\(\$path\) : 0.*',
                '.*\\\\is_int\(\$deleted\).*',
            ]],
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => [
                '.*getFromName\(\'mimetype\', 100\).*',
                '.*\\\\is_int\(\$deleted\).*',
                // Before the passes of the application, at 0, and any higher.
                '.*new OptionalServicesPass\(\), priority: 1.*',
            ]],
            // The casts tell PHPStan a type the value has.
            'CastInt' => ['ignoreSourceCodeByRegex' => ['.*filesize\(\$path\).*', '.*Content-Length.*', '.*createQueryBuilder.*']],
            'CastString' => ['ignore' => [SlidesResponse::class.'::of'], 'ignoreSourceCodeByRegex' => ['.*array_last\(\$talks\).*', '.*\[\'links\'\]\[\'page\'\].*']],
            // A speaker found by an account has one.
            'NullSafeMethodCall' => ['ignore' => [DoctrineSpeakerRepository::class.'::byAccount']],
        ],
    ],
    'docs' => ['translations' => 'blocking'],
    'psalm' => [
        'suppress' => [
            // request_host: the only address in a message is `links.page`, read from the configuration.
            'TaintedCustom' => ['src/Infrastructure/Mailer/SpeakerMail.php'],
        ],
    ],
];
