<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Http;

use Phil\PodcastBundle\Application\EpisodeGate;
use Phil\PodcastBundle\Application\PodcastFeed;
use Phil\PodcastBundle\Domain\Model\Podcast;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The public feed of a podcast, or the way to it once it moved elsewhere, and the private one of a subscriber.
 */
final readonly class FeedController
{
    /**
     * @param int $maxAge how long the caches keep the public feed, in seconds
     */
    public function __construct(
        private EpisodeGate $gate,
        private PodcastFeed $feed,
        private int $maxAge,
    ) {
    }

    public function __invoke(Request $request, string $podcast, #[SensitiveParameter] ?string $token = null): Response
    {
        $show = null === $token ? $this->gate->podcast($podcast) : $this->gate->podcastOf($podcast, $token);

        if (!$show instanceof Podcast) {
            throw new NotFoundHttpException();
        }

        $moved = null === $token ? $show->movedTo() : null;

        if (null !== $moved) {
            $response = new RedirectResponse($moved, Response::HTTP_MOVED_PERMANENTLY);
            FileHeaders::apply($response, false, false, $this->maxAge);

            return $response;
        }

        $response = new Response($this->feed->write($show, $token), Response::HTTP_OK, ['Content-Type' => PodcastFeed::MEDIA_TYPE.'; charset=UTF-8']);
        FileHeaders::apply($response, null !== $token, null !== $token, $this->maxAge);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
