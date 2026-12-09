<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use Phil\CommerceStoredValueBundle\Application\Contract\GiftCardCodeSender;

/**
 * Sends the codes of the gift cards just issued, the one moment they are known, to the buyer or to the person the
 * cards are for.
 */
final readonly class GiftCardCodes
{
    public function __construct(
        private GiftCardCodeSender $sender,
    ) {
    }

    /**
     * Sends each card issued now, one email per card; an issuance that issued none sends nothing.
     *
     * @return int how many codes were sent
     */
    public function send(GiftCardIssuance|IssuedGiftCard $cards, GiftCardRecipient $recipient, string $locale = 'en'): int
    {
        $issued = $cards instanceof IssuedGiftCard ? [$cards] : $cards->issued;

        foreach ($issued as $card) {
            $this->sender->send($card, $recipient, $locale);
        }

        return \count($issued);
    }
}
