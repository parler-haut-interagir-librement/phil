<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Override;
use Phil\Url\Url;
use Phil\WebmentionBundle\Application\Contract\TargetPolicy;

/**
 * Accepts every page of the hosts given, compared exactly: `example.com` is not `www.example.com`. None accepts nothing.
 */
final readonly class HostTargetPolicy implements TargetPolicy
{
    /** @var list<string> */
    private array $hosts;

    /**
     * @param list<string> $hosts
     */
    public function __construct(array $hosts)
    {
        $this->hosts = array_map(strtolower(...), $hosts);
    }

    #[Override]
    public function accepts(Url $target): bool
    {
        return \in_array($target->host, $this->hosts, true);
    }
}
