<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Phil\Url\Exception\UrlException;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\TargetPolicy;
use Phil\WebmentionBundle\Application\Source\Addresses;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Exception\MentionRefused;
use Phil\WebmentionBundle\Domain\Mention;
use Psr\Clock\ClockInterface;

/**
 * The first step of the reception: the request is checked and the mention kept, due for verification, without reading
 * the source — the verification reads it later, from a queue, so that a request never makes the site fetch a page
 * while the sender waits.
 *
 * The source is a public http or https address; the target an address of this site that the target policy accepts,
 * which may be `localhost` in development. Both differ, fragments left out. A pair already received is made due again,
 * so that its verification updates it, as the recommendation asks. When the mentions due reach the ceiling, a new one is
 * refused until the queue drains.
 */
final readonly class Receiver
{
    /**
     * @param positive-int $maxDue
     */
    public function __construct(
        private MentionStore $store,
        private TargetPolicy $targets,
        private ClockInterface $clock,
        private int $maxDue,
    ) {
    }

    /**
     * @throws MentionRefused when the request is wrong, the target unknown, or the queue full
     */
    public function receive(?string $source, ?string $target): Mention
    {
        $sourceUrl = $this->url($source, 'source', false);
        $targetUrl = $this->url($target, 'target', true);

        if (Addresses::withoutFragment($sourceUrl) === Addresses::withoutFragment($targetUrl)) {
            throw MentionRefused::sameAddress();
        }

        if (!$this->targets->accepts($targetUrl)) {
            throw MentionRefused::unknownTarget();
        }

        $known = $this->store->findPair($sourceUrl, $targetUrl);

        if ($known instanceof Mention && $known->due) {
            return $known;
        }

        if ($this->store->countDue() >= $this->maxDue) {
            throw MentionRefused::queueFull();
        }

        $mention = $known?->resent() ?? Mention::received(sodium_bin2hex(random_bytes(16)), $sourceUrl, $targetUrl, $this->clock->now());
        $this->store->save($mention);

        return $mention;
    }

    private function url(?string $text, string $parameter, bool $allowLocalhost): Url
    {
        if (null === $text || '' === $text) {
            throw MentionRefused::missing($parameter);
        }

        try {
            return Url::fromString($text, $allowLocalhost);
        } catch (UrlException) {
            throw MentionRefused::invalidUrl($parameter);
        }
    }
}
