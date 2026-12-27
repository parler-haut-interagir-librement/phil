<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

/**
 * The customer groups of who looks at the shop, for the sales reserved to a group. `Application\NoCustomerGroups`, the
 * default, gives none; the application implements it to read them from the account, or from an invitation link
 * accepted during the visit.
 */
interface CustomerGroups
{
    /**
     * @param string|null $customer the customer, as `CustomerAccounts` names them; `null` for a guest
     *
     * @return list<string> the groups, as the audiences name them: 50 at most, each 1 to 64 visible ASCII characters
     */
    public function groupsOf(?string $customer): array;
}
