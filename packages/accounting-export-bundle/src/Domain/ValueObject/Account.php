<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use Override;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Stringable;

/**
 * An account of the ledger the entries are posted to: `4000`, `Income:Sales`, `Liabilities:Taxes:QST`.
 *
 * Segments separated by `:`, each a capital letter or a digit followed by letters, digits and `-`: the names Beancount
 * and Ledger accept, and a number of a chart of accounts. No space, no quote, nothing a CSV cell or a ledger line would
 * have to escape.
 */
final readonly class Account implements Stringable
{
    private function __construct(
        public string $name,
    ) {
    }

    public static function of(string $name): self
    {
        if (\strlen($name) > 200 || 1 !== preg_match('/^[A-Z0-9][A-Za-z0-9-]*(?::[A-Z0-9][A-Za-z0-9-]*)*$/D', $name)) {
            throw InvalidEntry::because(\sprintf('"%s" is not an account: segments separated by ":", each a capital letter or a digit followed by letters, digits or "-", 200 characters at most.', $name));
        }

        return new self($name);
    }

    /**
     * The first segment: `Income` of `Income:Sales`.
     */
    public function root(): string
    {
        return explode(':', $this->name)[0];
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    #[Override]
    public function __toString(): string
    {
        return $this->name;
    }
}
