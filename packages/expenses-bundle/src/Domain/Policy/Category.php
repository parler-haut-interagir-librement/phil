<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\Money\Money;

/**
 * A kind of expense the policy accepts: its label, the account of the chart of accounts it is booked to, the taxes a
 * claim of it may recover, and the most one line of it may claim.
 */
final readonly class Category
{
    private const string CODE = '/\A[a-z0-9][a-z0-9_.-]{0,63}\z/';

    private const string TAX = '/\A[A-Z][A-Z0-9_-]{0,31}\z/';

    /**
     * @param list<string> $taxes the codes of the taxes included in its amounts that the organization recovers
     */
    public function __construct(
        public string $code,
        public string $label,
        public ?string $account = null,
        public array $taxes = [],
        public ?Money $limit = null,
    ) {
        if (1 !== preg_match(self::CODE, $code)) {
            throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" has a code of 1 to 64 lowercase letters, digits, ".", "_" or "-"', $code));
        }

        if ('' === trim($label) || mb_strlen($label) > 255) {
            throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" has a label of 1 to 255 characters', $code));
        }

        if (null !== $account && 1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,31}\z/', $account)) {
            throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" has an account of 1 to 32 letters, digits, ".", "_" or "-"', $code));
        }

        foreach ($taxes as $tax) {
            if (1 !== preg_match(self::TAX, $tax)) {
                throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" names its taxes by their code, such as GST', $code));
            }
        }

        if ($limit instanceof Money && !$limit->isPositive()) {
            throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" has a limit above zero', $code));
        }
    }
}
