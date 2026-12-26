<?php

declare(strict_types=1);

use Phil\PodcastBundle\Application\EpisodeAudio;
use Phil\PodcastBundle\Application\Import\FeedReader;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Application\Podcasts;
use Phil\PodcastBundle\Infrastructure\Doctrine\DbalDownloadLog;
use Phil\PodcastBundle\Infrastructure\Doctrine\DoctrineEpisodeRepository;
use Phil\PodcastBundle\Infrastructure\Doctrine\LockedRow;
use Phil\PodcastBundle\Infrastructure\Http\EpisodeFileController;
use Phil\PodcastBundle\Infrastructure\Http\FeedController;
use Phil\PodcastBundle\Infrastructure\Http\SafeRemoteFiles;

/*
 * What the shared development tooling reads of this package: its paths and its exceptions to the shared
 * configurations, nothing else.
 */
return [
    'paths' => ['src', 'tests'],
    'twig' => ['paths' => ['templates']],
    'docs' => ['public' => true, 'translations' => 'blocking'],
    'infection' => [
        'mutators' => [
            // Each spares a query whose result is the same: a listener already counted, a day already open, which the
            // database refuses again, or nothing to look for.
            'ReturnRemoval' => ['ignore' => [DbalDownloadLog::class.'::count', DbalDownloadLog::class.'::openDay', DbalDownloadLog::class.'::totals', DoctrineEpisodeRepository::class.'::transcriptLanguages', DoctrineEpisodeRepository::class.'::withChapters']],
            // The body left unread when a size is asked for is not seen here: the client of the tests holds it already.
            'ArrayItemRemoval' => ['ignore' => [DbalDownloadLog::class.'::openDay', SafeRemoteFiles::class.'::peek']],
            // MySQL and PostgreSQL give a sum or a maximum as a string, SQLite as an integer; the integration suite reads
            // them all. An episode given to a query is read by its identifier.
            'UnwrapArrayMap' => ['ignore' => [DbalDownloadLog::class.'::totals', DbalDownloadLog::class.'::daily', PodcastFeed::class.'::write']],
            // `preg_replace()` gives null and finfo gives false only on a failure; PHP counts digits as the integer they
            // are; an audio that has no address has a key.
            'CastInt' => ['ignore' => [DoctrineEpisodeRepository::class.'::lastNumber', FeedReader::class.'::duration', EpisodeFileController::class.'::requestedBytes']],
            'CastString' => ['ignore' => [EpisodeAudio::class.'::format', EpisodeFileController::class.'::kept', FeedReader::class.'::date', FeedReader::class.'::plain']],
            // How many episodes are read at a time while a podcast is removed; an age under 0 is no age either.
            'DecrementInteger' => ['ignore' => [Podcasts::class.'::remove', EpisodeFileController::class.'::audio']],
            'IncrementInteger' => ['ignore' => [Podcasts::class.'::remove']],
            // Doctrine refreshes as soon as the hint is set, whatever its value.
            'TrueValue' => ['ignore' => [LockedRow::class.'::with']],
            // What is public is open to every origin, token or not.
            'FalseValue' => ['ignore' => [FeedController::class.'::__invoke']],
            // PHP closes the file at the end of the method too.
            'UnwrapFinally' => ['ignore' => [SafeRemoteFiles::class.'::download']],
        ],
    ],
];
