<?php

declare(strict_types=1);

namespace Phil\FraudSignals\Signal;

use Phil\FraudSignals\Contract\SignalInterface;
use Phil\FraudSignals\Exception\InvalidConfiguration;
use Phil\FraudSignals\Finding;
use Phil\FraudSignals\IpRangeList;
use Phil\FraudSignals\Submission;
use Phil\FraudSignals\Weight;

/**
 * An IP address on a list the application downloads: the exit nodes of Tor, the networks of hosting providers or VPNs.
 * Named `ip.<list>`, such as `ip.tor`. Optional: an address on such a list is often a person protecting their privacy,
 * which is why this signal weighs little on its own.
 */
final readonly class ListedIp implements SignalInterface
{
    /**
     * @param string $list the name of the list, lowercase letters, digits and hyphens, 32 characters at most
     */
    public function __construct(private string $list, private IpRangeList $ranges, private int $weight)
    {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9-]{0,31}$/D', $list)) {
            throw new InvalidConfiguration('The name of a list is 1 to 32 lowercase letters, digits and hyphens.');
        }

        Weight::check($weight, 1, 100, 'weight of a signal');
    }

    public function name(): string
    {
        return 'ip.'.$this->list;
    }

    public function inspect(Submission $submission): ?Finding
    {
        if (null === $submission->ip || !$this->ranges->contains($submission->ip)) {
            return null;
        }

        return new Finding(
            $this->name(),
            'ip.listed',
            \sprintf('The IP address is on the list %s.', $this->list),
            ['list' => $this->list],
            $this->weight,
        );
    }
}
