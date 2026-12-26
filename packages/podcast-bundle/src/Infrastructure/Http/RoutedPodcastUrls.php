<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use LogicException;
use Override;
use Phil\PodcastBundle\Application\Contract\PodcastUrls;
use Phil\PodcastBundle\Domain\Model\Episode;
use Phil\PodcastBundle\Domain\Model\Podcast;
use Phil\TimedText\TranscriptFormat;
use SensitiveParameter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The addresses of the routes of the bundle, on the host of the request, or on `framework.router.default_uri` out of one.
 */
final readonly class RoutedPodcastUrls implements PodcastUrls
{
    public function __construct(
        private UrlGeneratorInterface $router,
    ) {
    }

    #[Override]
    public function show(string $podcastSlug): string
    {
        return $this->url('phil_podcast_show', ['podcast' => $podcastSlug]);
    }

    #[Override]
    public function feed(string $podcastSlug, #[SensitiveParameter] ?string $token = null): string
    {
        return $this->file('feed', ['podcast' => $podcastSlug], $token);
    }

    #[Override]
    public function episode(Podcast $podcast, Episode $episode): string
    {
        return $this->url('phil_podcast_episode', ['podcast' => $podcast->slug, 'episode' => $episode->slug]);
    }

    #[Override]
    public function audio(Podcast $podcast, Episode $episode, #[SensitiveParameter] ?string $token = null): string
    {
        $audio = $episode->audio() ?? throw new LogicException('The episode has no audio.');

        return $this->file('audio', ['podcast' => $podcast->slug, 'episode' => $episode->slug, 'extension' => $audio->format->extension()], $token);
    }

    #[Override]
    public function chapters(Podcast $podcast, Episode $episode, #[SensitiveParameter] ?string $token = null): string
    {
        return $this->file('chapters', ['podcast' => $podcast->slug, 'episode' => $episode->slug], $token);
    }

    #[Override]
    public function transcript(Podcast $podcast, Episode $episode, string $language, TranscriptFormat $format, #[SensitiveParameter] ?string $token = null): string
    {
        return $this->file('transcript', ['podcast' => $podcast->slug, 'episode' => $episode->slug, 'language' => $language, 'extension' => $format->extension()], $token);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function file(string $file, array $parameters, #[SensitiveParameter] ?string $token): string
    {
        return null === $token
            ? $this->url('phil_podcast_'.$file, $parameters)
            : $this->url('phil_podcast_private_'.$file, [...$parameters, 'token' => $token]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters): string
    {
        return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
