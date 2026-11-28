<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application;

use InvalidArgumentException;
use Override;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Entitlement\Grant;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The grants of the sources, read once per person for the length of a request: a page that lists twenty contents for
 * one viewer reads that viewer's subscriptions, memberships and purchases once, not twenty times.
 *
 * Holds the grants of at most `$capacity` people, the oldest read forgotten first, so that a command that decides for
 * every member keeps a bounded memory. The bundle tags the service `kernel.reset`: a worker forgets every grant between
 * two requests or two messages, and never serves a grant ended or revoked since.
 */
final class RequestEntitlements implements Entitlements, ResetInterface
{
    /** @var array<string, list<Grant>> */
    private array $known = [];

    public function __construct(
        private readonly Entitlements $source,
        private readonly int $capacity = 256,
    ) {
        if ($capacity < 1) {
            throw new InvalidArgumentException('The grants of at least one person are kept.');
        }
    }

    #[Override]
    public function grantsOf(string $subject): array
    {
        if (\array_key_exists($subject, $this->known)) {
            return $this->known[$subject];
        }

        if (\count($this->known) >= $this->capacity) {
            $this->known = \array_slice($this->known, 1, preserve_keys: true);
        }

        return $this->known[$subject] = $this->source->grantsOf($subject);
    }

    /**
     * Reads the person's grants again on the next decision, after the application changed them within the request.
     */
    public function forget(string $subject): void
    {
        unset($this->known[$subject]);
    }

    #[Override]
    public function reset(): void
    {
        $this->known = [];
    }
}
