<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\RemoteWebFinger;
use Phil\ActivitypubBundle\Application\WebFinger;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;

/**
 * Asks other servers for their actors through phil/safe-http: a member types the host.
 */
final readonly class SafeHttpWebFinger implements RemoteWebFinger
{
    public function __construct(
        private SafeHttpDocuments $documents,
        private bool $localhost = false,
    ) {
    }

    public function resolve(Handle $handle): Address
    {
        $scheme = $this->localhost && 'localhost' === explode(':', $handle->host)[0] ? 'http' : 'https';

        try {
            $document = $this->documents->read(
                Address::of($scheme.'://'.$handle->host.'/.well-known/webfinger?resource='.rawurlencode($handle->acct())),
                'application/jrd+json, application/json',
                ['application/jrd+json', 'application/json'],
                false,
            );
        } catch (InvalidDocument) {
            $document = [];
        } catch (RemoteUnreachable $remoteUnreachable) {
            throw \in_array($remoteUnreachable->status, [404, 410], true) ? ActorNotFound::handle($handle->toString()) : $remoteUnreachable;
        }

        foreach (\is_array($document['links'] ?? null) ? $document['links'] : [] as $link) {
            if (\is_array($link) && 'self' === ($link['rel'] ?? null) && \is_string($link['href'] ?? null) && $this->isActivity($link['type'] ?? null)) {
                return Address::of($link['href'], 'href');
            }
        }

        throw ActorNotFound::handle($handle->toString());
    }

    private function isActivity(mixed $type): bool
    {
        return \is_string($type) && (WebFinger::MEDIA_TYPE === $type || str_starts_with($type, 'application/ld+json'));
    }
}
