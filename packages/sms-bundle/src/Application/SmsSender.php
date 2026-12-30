<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Application;

use Phil\Phone\PhoneNumber;
use Phil\Phone\PhoneNumberType;
use Phil\SmsBundle\Domain\Event\SmsSent;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\Exception\NumberRefused;
use Phil\SmsBundle\Domain\Exception\RecipientOptedOut;
use Phil\SmsBundle\Domain\SegmentCount;
use Phil\SmsBundle\Domain\Segments;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stringable;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\TexterInterface;

/**
 * Sends a text through the texter of symfony/notifier, after the checks the law and the bill ask for: a number of a
 * numbering plan, a mobile one unless the bundle is told otherwise, a recipient who has not withdrawn their consent, and
 * a text of no more segments than allowed.
 */
final readonly class SmsSender
{
    /**
     * @param int     $maxSegments the most segments a text may take
     * @param ?string $from        the sender's number or name, or `null` for the transport's own
     */
    public function __construct(
        private TexterInterface $texter,
        private Consents $consents,
        private ?EventDispatcherInterface $events = null,
        private bool $requireMobile = true,
        private int $maxSegments = 10,
        private ?string $from = null,
    ) {
    }

    /**
     * The alphabet, units and segments of a text, and the characters that moved it to UCS-2: what to show before sending.
     *
     * @param array<string, string|int|float|Stringable> $parameters what replaces each placeholder of the text, the
     *                                                               placeholder written whole: `{code}`
     */
    public function preview(string $body, array $parameters = []): SegmentCount
    {
        return Segments::count(strtr($body, $parameters));
    }

    /**
     * @param array<string, string|int|float|Stringable> $parameters as for `preview()`: the checks read the text once
     *                                                               they are in it
     */
    public function send(PhoneNumber $to, string $body, array $parameters = []): ?SentMessage
    {
        // In one pass: a value that looks like a placeholder is left as it is.
        $body = strtr($body, $parameters);
        $count = Segments::count($body);

        if ('' === trim($body)) {
            throw InvalidSms::because('A text says something.');
        }

        if ($count->segments > $this->maxSegments) {
            throw InvalidSms::because(\sprintf('The text takes %d segments, more than the %d allowed.', $count->segments, $this->maxSegments));
        }

        $phone = Consents::key($to);

        if (!$to->isValid()) {
            throw NumberRefused::notValid($phone);
        }

        if ($this->requireMobile && !\in_array($to->type(), [PhoneNumberType::Mobile, PhoneNumberType::FixedLineOrMobile], true)) {
            throw NumberRefused::notMobile($phone);
        }

        if ($this->consents->isOptedOut($to)) {
            throw RecipientOptedOut::number($phone);
        }

        $sent = $this->texter->send(new SmsMessage($phone, $body, $this->from ?? ''));
        $this->events?->dispatch(new SmsSent($phone, $count->segments, $sent?->getMessageId()));

        return $sent;
    }
}
