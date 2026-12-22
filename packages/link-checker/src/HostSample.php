<?php

declare(strict_types=1);

namespace Phil\LinkChecker;

/**
 * The addresses of each host a batch requests, `$size` at most: the first ones met, in document order. An address
 * admitted once is admitted again; past its sample, a host is not asked anymore. The hosts remembered are bounded, the
 * oldest forgotten first, as `Memo` bounds its results.
 *
 * @internal
 */
final class HostSample
{
    /** @var array<string, array<string, string>> */
    private array $hosts = [];

    public function __construct(
        private readonly int $size,
        private readonly int $maxHosts,
    ) {
    }

    public function admits(string $host, string $key): bool
    {
        $keys = $this->hosts[$host] ?? [];

        if (isset($keys[$key])) {
            return true;
        }

        if (\count($keys) >= $this->size) {
            return false;
        }

        if (!isset($this->hosts[$host]) && \count($this->hosts) >= $this->maxHosts) {
            foreach (array_keys($this->hosts) as $oldest) {
                unset($this->hosts[$oldest]);

                break;
            }
        }

        $keys[$key] = $key;
        $this->hosts[$host] = $keys;

        return true;
    }
}
