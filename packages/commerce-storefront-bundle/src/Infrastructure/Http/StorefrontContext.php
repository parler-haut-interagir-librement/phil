<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceBundle\Application\Channels;
use Phil\CommerceBundle\Domain\Exception\UnknownChannel;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerAccounts;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;
use Phil\CommerceStorefrontBundle\Application\NoCustomerGroups;
use Phil\Ddd\Exception\InvalidValue;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * What a request is in the storefront: the channel — the configured one, else the one answering on the request's host
 * —, the customer of the signed-in user, if Symfony Security is there and the user is one, and the shopper the reserved
 * sales ask about: that customer in their groups.
 */
final readonly class StorefrontContext
{
    public function __construct(
        private Channels $channels,
        private CustomerAccounts $accounts,
        private ?TokenStorageInterface $tokens = null,
        private ?string $channel = null,
        private CustomerGroups $groups = new NoCustomerGroups(),
    ) {
    }

    /**
     * @throws NotFoundHttpException when no open channel answers
     */
    public function channel(Request $request): string
    {
        try {
            return null === $this->channel ? $this->channels->forHost($request->getHost())->code : $this->channels->open($this->channel)->code;
        } catch (UnknownChannel $unknownChannel) {
            throw new NotFoundHttpException('No channel sells here.', $unknownChannel);
        }
    }

    public function customer(): ?string
    {
        $identifier = $this->tokens?->getToken()?->getUserIdentifier();

        return null === $identifier || '' === $identifier ? null : $this->accounts->customerOf($identifier);
    }

    public function shopper(): Shopper
    {
        $customer = $this->customer();
        $shopper = Shopper::guest()->joining($this->groups->groupsOf($customer));

        try {
            return Shopper::of($customer, $shopper->groups);
        } catch (InvalidValue) {
            // No audience can name a customer whose identifier is an email address.
            return $shopper;
        }
    }
}
