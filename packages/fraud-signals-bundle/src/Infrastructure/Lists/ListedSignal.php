<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Lists;

use Override;
use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Exception\InvalidList;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\Signal\ListedEmailDomain;
use Phil\FraudSignals\Signal\ListedIp;
use Phil\FraudSignals\Submission;

/**
 * The signal of a list, `ip.<list>` or `email.<list>`, over the version of its file current at each submission, so
 * that a list the command replaces counts without restarting the workers.
 */
final readonly class ListedSignal implements SignalInterface
{
    /**
     * @param string $list   the name of the list, without the prefix of its signal
     * @param int    $weight the weight of the signal, 1 to 100
     */
    public function __construct(
        private ListFiles $files,
        private ListSource $source,
        private string $list,
        private int $weight,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->source->signal;
    }

    /**
     * @throws InvalidList when the file is not such a list, or exceeds its bounds
     */
    #[Override]
    public function inspect(Submission $submission): ?Finding
    {
        return $this->current()->inspect($submission);
    }

    private function current(): ListedIp|ListedEmailDomain
    {
        $source = $this->source;

        // Built at each submission, which costs a pattern and a bound: the list itself is read once per version.
        return $source->ipAddresses
            ? new ListedIp($this->list, $this->files->ipRanges($source->signal, $source->file, $source->maxEntries), $this->weight)
            : new ListedEmailDomain($this->list, $this->files->domains($source->signal, $source->file, $source->maxEntries), $this->weight);
    }
}
