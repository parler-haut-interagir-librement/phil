<?php

declare(strict_types=1);

use Phil\PodcastBundle\Infrastructure\Http\EpisodeFileController;
use Phil\PodcastBundle\Infrastructure\Http\FeedController;
use Phil\PodcastBundle\Infrastructure\Http\PodcastPageController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The pages, the feeds and the files of the bundle, imported under a prefix of the application's choice:
 *
 *     phil_podcast:
 *         resource: '@PhilPodcastBundle/config/routes.php'
 *         prefix: /podcasts
 *
 * The prefix is part of the address of the feeds, which the directories and the applications keep: choose it once.
 */
return static function (RoutingConfigurator $routes): void {
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
    $files = [
        'feed' => ['/feed.xml', FeedController::class, []],
        'audio' => ['/episodes/{episode}/audio.{extension}', [EpisodeFileController::class, 'audio'], ['episode' => $slug, 'extension' => 'mp3|m4a']],
        'chapters' => ['/episodes/{episode}/chapters.json', [EpisodeFileController::class, 'chapters'], ['episode' => $slug]],
        'transcript' => ['/episodes/{episode}/transcript.{language}.{extension}', [EpisodeFileController::class, 'transcript'], ['episode' => $slug, 'language' => '[A-Za-z0-9-]{2,35}', 'extension' => 'vtt|srt|json']],
    ];

    foreach (['phil_podcast_' => ['/{podcast}', []], 'phil_podcast_private_' => ['/{podcast}/private/{token}', ['token' => '[A-Za-z0-9_-]{43}']]] as $name => [$prefix, $requirements]) {
        foreach ($files as $file => [$path, $controller, $own]) {
            $routes->add($name.$file, $prefix.$path)
                ->controller($controller)
                ->requirements(['podcast' => $slug, ...$requirements, ...$own])
                ->methods(['GET']);
        }
    }

    $routes->add('phil_podcast_episode', '/{podcast}/episodes/{episode}')
        ->controller([PodcastPageController::class, 'episode'])
        ->requirements(['podcast' => $slug, 'episode' => $slug])
        ->methods(['GET']);
    $routes->add('phil_podcast_show', '/{podcast}')
        ->controller([PodcastPageController::class, 'show'])
        ->requirements(['podcast' => $slug])
        ->methods(['GET']);
};
