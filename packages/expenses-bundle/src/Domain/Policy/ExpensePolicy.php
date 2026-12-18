<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Tax\MultiRateTaxCalculator;
use Phil\Tax\TaxRate;

/**
 * The organization's expense policy: its text, shown to every requester and fixed by its hash on each claim
 * submitted under it, and the rules checked at submission.
 */
final readonly class ExpensePolicy
{
    /** The SHA-256 of the text: a claim keeps the one its requester saw. */
    public string $hash;

    /** @var array<string, Category> */
    private array $categories;

    /** @var array<string, TaxRate> */
    private array $taxes;

    /**
     * @param list<Category> $categories
     * @param list<TaxRate>  $taxes               the rates of the recoverable taxes the categories name
     * @param Money|null     $receiptAbove        a line above this amount needs a receipt; none does when null
     * @param Money|null     $secondApprovalAbove a claim above this total needs two approvals; one always does
     */
    public function __construct(
        public Currency $currency,
        public string $text,
        array $categories,
        array $taxes = [],
        public ?Money $receiptAbove = null,
        public ?Money $secondApprovalAbove = null,
        public ?MileageRate $mileage = null,
    ) {
        if ('' === trim($text)) {
            throw ExpenseRefused::invalidPolicy('its text, shown to every requester, is not empty');
        }

        if ([] === $categories) {
            throw ExpenseRefused::invalidPolicy('it names at least one category');
        }

        $byCode = [];

        foreach ($taxes as $tax) {
            $byCode[$tax->code] = $tax;
        }

        $this->taxes = $byCode;
        $byCode = [];

        foreach ($categories as $category) {
            if (isset($byCode[$category->code])) {
                throw ExpenseRefused::invalidPolicy(\sprintf('two categories have the code "%s"', $category->code));
            }

            if (!$this->inCurrency($category->limit)) {
                throw ExpenseRefused::invalidPolicy(\sprintf('the limit of the category "%s" is in %s', $category->code, $currency->code));
            }

            foreach ($category->taxes as $tax) {
                if (!isset($this->taxes[$tax])) {
                    throw ExpenseRefused::invalidPolicy(\sprintf('the category "%s" recovers the tax %s, which has no rate', $category->code, $tax));
                }
            }

            $byCode[$category->code] = $category;
        }

        $this->categories = $byCode;

        if (!$this->inCurrency($receiptAbove) || !$this->inCurrency($secondApprovalAbove) || ($mileage instanceof MileageRate && !$mileage->currency->equals($currency))) {
            throw ExpenseRefused::invalidPolicy(\sprintf('its amounts are in %s', $currency->code));
        }

        $this->hash = hash('sha256', $text);
    }

    public function category(string $code): Category
    {
        return $this->categories[$code] ?? throw ExpenseRefused::unknownCategory($code);
    }

    public function hasCategory(string $code): bool
    {
        return isset($this->categories[$code]);
    }

    /**
     * @return list<Category>
     */
    public function categories(): array
    {
        return array_values($this->categories);
    }

    public function needsReceipt(Money $amount): bool
    {
        return $this->receiptAbove instanceof Money && $amount->isGreaterThan($this->receiptAbove);
    }

    public function isAboveLimit(Category $category, Money $amount): bool
    {
        return $category->limit instanceof Money && $amount->isGreaterThan($category->limit);
    }

    public function requiredApprovals(Money $total): int
    {
        return $this->secondApprovalAbove instanceof Money && $total->isGreaterThan($this->secondApprovalAbove) ? 2 : 1;
    }

    /**
     * The taxes included in an amount of the category that the organization recovers, taken out of it as a receipt
     * itemises them.
     */
    public function recoverableTax(Category $category, Money $amount): Money
    {
        $rates = array_map(fn (string $code): TaxRate => $this->taxes[$code], $category->taxes);

        return new MultiRateTaxCalculator()->extract($amount, $rates)->totalTax();
    }

    private function inCurrency(?Money $amount): bool
    {
        return !$amount instanceof Money || $amount->currency->equals($this->currency);
    }
}
