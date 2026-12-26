<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

use Override;
use Phil\PodcastBundle\Application\Contract\RemoteFiles;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Exception\InputRefused;

/**
 * The files of another host, by their address. One that is not there is refused, as over the network.
 */
final class Files implements RemoteFiles
{
    /** @var array<string, string> */
    public array $contents = [];

    /** @var list<string> what was asked for, in order */
    public array $asked = [];

    /** @var list<string> where the audio was written for a while */
    public array $paths = [];

    #[Override]
    public function read(string $address, int $maxBytes): string
    {
        $this->asked[] = $address;
        $content = $this->contents[$address] ?? throw InputRefused::because(Refusal::Remote);

        return \strlen($content) <= $maxBytes ? $content : throw InputRefused::because(Refusal::Remote);
    }

    #[Override]
    public function size(string $address): ?int
    {
        $size = \strlen($this->read($address, \PHP_INT_MAX));

        return 0 === $size ? null : $size;
    }

    #[Override]
    public function download(string $address, string $path, int $maxBytes): void
    {
        $this->paths[] = $path;
        file_put_contents($path, $this->read($address, $maxBytes));
    }
}
