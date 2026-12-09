<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application\Contract;

use Phil\CommerceStoredValueBundle\Application\GiftCardRecipient;
use Phil\CommerceStoredValueBundle\Application\IssuedGiftCard;

/**
 * Sends the code of a gift card just issued to whoever receives it. `Infrastructure\Mailer\MailerGiftCardCodeSender`
 * sends it through Symfony Mailer; an application with templates of its own implements this port instead.
 *
 * The code is in clear only here: an implementation never logs it, and never queues it where it is kept unprotected.
 */
interface GiftCardCodeSender
{
    /**
     * @param string $locale the language of the email, as `fr` or `fr_CA`
     */
    public function send(IssuedGiftCard $card, GiftCardRecipient $recipient, string $locale): void;
}
