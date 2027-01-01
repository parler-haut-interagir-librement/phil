<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\ValueObject;

use Phil\Contact\ContactCard;
use Phil\Contact\ContactCardArray;
use Phil\Contact\Exception\ContactException;
use Phil\DirectoryBundle\Domain\Exception\ListingRefused;
use Phil\DirectoryBundle\Domain\Model\Listing;

/**
 * A person or a role to reach about a listing: their contact card, whether the page of the listing shows it, and the
 * account of the person on the site when they have one, which their erasure and their export find the card by.
 *
 * A card is reserved unless said otherwise: only those who write the listing read it.
 */
final readonly class ListingContact
{
    public const int MAX = 50;

    private function __construct(
        public ContactCard $card,
        public bool $public,
        public ?string $account,
    ) {
    }

    /**
     * @throws ListingRefused
     */
    public static function of(ContactCard $card, bool $public = false, ?string $account = null): self
    {
        if ($card->isEmpty()) {
            throw ListingRefused::because('A contact card names a person or a role, or says how to reach them.');
        }

        if (null !== $account) {
            Listing::checkUser($account);
        }

        return new self($card, $public, $account);
    }

    /**
     * The cards of a listing, in their order, from the arrays `toArray()` gives; `public` and `account` may be left out.
     *
     * @param array<array-key, mixed> $contacts
     *
     * @return list<self>
     *
     * @throws ListingRefused
     */
    public static function list(array $contacts): array
    {
        if (\count($contacts) > self::MAX) {
            throw ListingRefused::because(\sprintf('A listing has %d contact cards at most.', self::MAX));
        }

        return array_values(array_map(self::from(...), $contacts));
    }

    /**
     * The stored cards anyone may read, without the accounts of the people.
     *
     * @param array<array-key, mixed> $contacts
     *
     * @return list<array<array-key, mixed>>
     */
    public static function shown(array $contacts): array
    {
        $shown = [];

        foreach ($contacts as $contact) {
            if (\is_array($contact) && true === ($contact['public'] ?? null)) {
                $shown[] = ['account' => null] + $contact;
            }
        }

        return $shown;
    }

    /**
     * The data of a listing without the contact cards reserved to those who write it.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function withoutReserved(array $data): array
    {
        return ['contacts' => self::shown(\is_array($data['contacts'] ?? null) ? $data['contacts'] : [])] + $data;
    }

    /**
     * Whether a stored card is that of a user: by their account or, when users are known by their email address, by an
     * address of the card. Read without the objects, so that a card that can no longer be read is still erased.
     *
     * @param array<array-key, mixed> $contact
     */
    public static function isOf(array $contact, string $user): bool
    {
        $emails = \is_array($contact['card'] ?? null) ? $contact['card']['emails'] ?? [] : [];

        return $user === ($contact['account'] ?? null)
            || array_any(\is_array($emails) ? $emails : [], static fn (mixed $email): bool => \is_string($email) && mb_strtolower($email, 'UTF-8') === mb_strtolower($user, 'UTF-8'));
    }

    /**
     * @return array{card: array<string, mixed>, public: bool, account: string|null}
     */
    public function toArray(): array
    {
        return ['card' => ContactCardArray::from($this->card), 'public' => $this->public, 'account' => $this->account];
    }

    private static function from(mixed $contact): self
    {
        $public = \is_array($contact) ? $contact['public'] ?? false : null;
        $account = \is_array($contact) ? $contact['account'] ?? null : null;

        if (!\is_array($contact) || !\is_bool($public) || (null !== $account && !\is_string($account))) {
            throw ListingRefused::because('A contact is a card, whether it is public, and maybe an account.');
        }

        try {
            return self::of(ContactCardArray::to($contact['card'] ?? null), $public, $account);
        } catch (ContactException $contactException) {
            throw ListingRefused::because($contactException->getMessage());
        }
    }
}
