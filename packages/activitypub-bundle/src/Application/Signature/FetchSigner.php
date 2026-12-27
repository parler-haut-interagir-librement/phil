<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Signature;

use Closure;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use RuntimeException;

/**
 * Signs the reading of other servers' documents in the name of one actor of the site, for the servers that answer
 * nobody else: Mastodon in secure mode and GoToSocial ("authorized fetch"). The actor is best one of the site itself,
 * of the type Application, so that no member is seen reading.
 */
final readonly class FetchSigner
{
    public function __construct(
        private LocalActors $actors,
        private DoubleKnock $knock,
        private string $username,
    ) {
    }

    /**
     * @param Closure(array<string, string>): int $send sends the request with the headers given, and returns the status
     *
     * @return int the status of the last answer
     */
    public function get(Address $url, Closure $send): int
    {
        $actor = $this->actors->byUsername($this->username);

        if (!$actor instanceof LocalActor) {
            throw new RuntimeException(\sprintf('"phil_activitypub.fetch_actor" names "%s", an actor LocalActors does not return.', $this->username));
        }

        return $this->knock->send($actor, 'GET', $url, null, $send);
    }
}
