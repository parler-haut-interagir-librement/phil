<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Webhook;

use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use SensitiveParameter;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Keeps a message a webhook received, before its answer, and gives the remote event that carries its key alone, so
 * that a message bus never holds an address or a line of the message: `received` for `InboundMailConsumer` to
 * process, or `duplicate` when the same message was processed already.
 */
final class KeptEvent
{
    public const string RECEIVED = 'received';

    public const string DUPLICATE = 'duplicate';

    /**
     * @param list<string> $recipients
     *
     * @throws RejectWebhookException 400, when the message is too large or a recipient is not an address
     */
    public static function of(InboundMailReceiver $receiver, #[SensitiveParameter] string $raw, array $recipients): RemoteEvent
    {
        try {
            $kept = $receiver->keep($raw, $recipients);
        } catch (InvalidStoredMessage $invalidStoredMessage) {
            throw new RejectWebhookException(400, $invalidStoredMessage->getMessage(), $invalidStoredMessage);
        }

        return new RemoteEvent($kept->processed ? self::DUPLICATE : self::RECEIVED, $kept->key, ['key' => $kept->key]);
    }
}
