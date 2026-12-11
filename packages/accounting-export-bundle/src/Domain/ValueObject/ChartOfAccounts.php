<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Domain\ValueObject;

use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;

/**
 * Where each part of a payout is posted: the account the processor deposits into, sales, refunds, the processor's fees,
 * the gift cards sold — a liability until they are spent —, the tax collected by rate code, and the account that takes
 * the difference between what was deposited and what the activity adds up to.
 *
 * A tax without its account is refused when its entry is written, never posted elsewhere.
 */
final readonly class ChartOfAccounts
{
    /**
     * @param array<string, Account> $taxes rate code → account
     */
    private function __construct(
        public Account $bank,
        public Account $sales,
        public Account $refunds,
        public Account $fees,
        public Account $giftCards,
        public Account $difference,
        public array $taxes,
    ) {
    }

    /**
     * @param array<array-key, string> $taxes   rate code → account: `['GST' => 'Liabilities:Taxes:GST']`
     * @param string|null              $refunds the refunds' own account; the sales account when null
     */
    public static function of(string $bank, string $sales, string $fees, string $giftCards, string $difference, array $taxes = [], ?string $refunds = null): self
    {
        $accounts = [];

        foreach ($taxes as $code => $account) {
            if (1 !== preg_match('/^[A-Z][A-Z0-9_-]{0,31}$/D', (string) $code)) {
                throw InvalidEntry::because(\sprintf('"%s" is not a tax rate code.', $code));
            }

            $accounts[(string) $code] = Account::of($account);
        }

        return new self(Account::of($bank), Account::of($sales), Account::of($refunds ?? $sales), Account::of($fees), Account::of($giftCards), Account::of($difference), $accounts);
    }

    public function tax(string $code): Account
    {
        return $this->taxes[$code] ?? throw InvalidEntry::because(\sprintf('No account receives the tax "%s": add it to the chart of accounts.', $code));
    }
}
