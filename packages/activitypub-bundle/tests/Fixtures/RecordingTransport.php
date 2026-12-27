<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Phil\ActivitypubBundle\Application\Contract\Transport;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Keeps the posts and answers with one status, or as a server that does not answer when it has none.
 */
final class RecordingTransport implements Transport
{
    /** @var list<array{string, array<string, string>, string}> */
    public private(set) array $posts = [];

    public function __construct(
        private readonly ?int $status = 202,
    ) {
    }

    public function post(Address $inbox, array $headers, string $body): int
    {
        $this->posts[] = [$inbox->value, $headers, $body];

        return $this->status ?? throw RemoteUnreachable::at($inbox->value);
    }
}
