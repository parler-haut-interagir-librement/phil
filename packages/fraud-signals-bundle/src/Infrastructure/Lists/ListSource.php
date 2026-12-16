<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Lists;

use Phil\FraudSignals\DomainList;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\IpRangeList;

/**
 * One list of the configuration: the signal that reads it, its file, and where the command downloads it.
 */
final readonly class ListSource
{
    /**
     * @param string      $signal     the name of the signal that reads the list, such as `ip.tor`
     * @param ?string     $url        an https:// address, or null when the application writes the file itself
     * @param int<1, max> $maxEntries the entries the list may hold
     */
    public function __construct(
        public string $signal,
        public bool $ipAddresses,
        public string $file,
        public ?string $url,
        public int $maxEntries,
    ) {
    }

    /**
     * The number of entries of the text, once read as the library reads it.
     *
     * @throws InvalidList when the text is not such a list, or exceeds its bounds
     */
    public function entries(string $text): int
    {
        return $this->ipAddresses
            ? IpRangeList::fromText($text, $this->maxEntries)->count()
            : DomainList::fromText($text, $this->maxEntries)->count();
    }
}
