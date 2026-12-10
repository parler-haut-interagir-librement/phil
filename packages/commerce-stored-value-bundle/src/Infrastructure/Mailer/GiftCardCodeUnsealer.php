<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Mailer;

use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\HeaderInterface;
use UnexpectedValueException;

/**
 * Puts the code of a gift card back in clear in its email, in the transport that sends it: queued in Messenger, the
 * email holds the code sealed only.
 *
 * Listens to the Mailer's `MessageEvent` before the listeners that sign or encrypt the email, which then cover the
 * code in clear. The transport works on a copy of the queued email: a send that fails is retried from the sealed one.
 */
final readonly class GiftCardCodeUnsealer
{
    public const string HEADER = 'X-Phil-Gift-Card-Code';

    /**
     * Above the Mailer's signing and encrypting listeners, which run at -128 and lower.
     */
    public const int PRIORITY = 128;

    public function __construct(
        private GiftCardCodeSeal $seal,
    ) {
    }

    /**
     * @throws UnexpectedValueException when the code does not open: Messenger retries the email, then keeps it sealed
     *                                  in its failure transport
     */
    public function __invoke(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if ($event->isQueued() || !$email instanceof Email) {
            return;
        }

        $header = $email->getHeaders()->get(self::HEADER);
        if (!$header instanceof HeaderInterface) {
            return;
        }

        $sealed = $header->getBodyAsString();
        $email->getHeaders()->remove(self::HEADER);
        $code = $this->seal->open($sealed, ($email->getTo()[0] ?? null)?->getAddress() ?? '')->toString();

        $email->text(str_replace($sealed, $code, (string) $email->getTextBody()));
        $email->html(str_replace($sealed, $code, (string) $email->getHtmlBody()));
    }
}
