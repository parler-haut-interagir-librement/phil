<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Security;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\CustomerOrderList;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants `phil_commerce_storefront.view_order` on an order to the customer it was placed for, or who claimed it, and
 * to nobody else.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const string VIEW = 'phil_commerce_storefront.view_order';

    public function __construct(
        private readonly CustomerAccounts $accounts,
        private readonly CustomerOrderList $orders,
    ) {
    }

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Order;
    }

    #[Override]
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $identifier = $token->getUserIdentifier();
        $customer = '' === $identifier ? null : $this->accounts->customerOf($identifier);

        return null !== $customer && $this->orders->owns($customer, $subject);
    }
}
