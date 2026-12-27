<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Domain\Exception\InvalidHandle;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;

/**
 * The WebFinger answer (RFC 7033) by which another server finds an actor of the site from `name@host`.
 */
final readonly class WebFinger
{
    public const string MEDIA_TYPE = 'application/activity+json';

    /** @var list<string> */
    private array $hosts;

    /**
     * @param list<string> $hosts the hosts of the site's handles
     */
    public function __construct(
        private LocalActors $actors,
        array $hosts,
    ) {
        $this->hosts = array_map(strtolower(...), $hosts);
    }

    /**
     * @param string $resource `acct:name@host`, as servers ask
     *
     * @return ?array{subject: string, aliases: list<string>, links: list<array{rel: string, type: string, href: string}>} null when no actor of the site goes by it
     */
    public function resolve(string $resource): ?array
    {
        try {
            $handle = Handle::fromString($resource);
        } catch (InvalidHandle) {
            return null;
        }

        $local = \in_array($handle->host, $this->hosts, true) ? $this->actors->byUsername($handle->name) : null;

        if (!$local instanceof LocalActor) {
            return null;
        }

        $id = $local->actor->id->value;

        return [
            'subject' => $handle->acct(),
            'aliases' => [$id],
            'links' => [['rel' => 'self', 'type' => self::MEDIA_TYPE, 'href' => $id]],
        ];
    }
}
