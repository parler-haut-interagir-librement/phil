<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;

/**
 * A `LineShipping` that refuses the lines of some sellable types, and remembers the lines it was asked about.
 */
final class TypedLineShipping implements LineShipping
{
    /** @var list<string> the lines asked, by their reference */
    public array $asked = [];

    /**
     * @param list<string> $notShipping the sellable types whose lines do not ship
     */
    public function __construct(
        private readonly array $notShipping,
    ) {
    }

    #[Override]
    public function ships(OrderLine $line): bool
    {
        $this->asked[] = $line->reference->value();

        return !\in_array($line->reference->type, $this->notShipping, true);
    }
}
