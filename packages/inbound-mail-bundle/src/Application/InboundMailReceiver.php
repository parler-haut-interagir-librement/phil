<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application;

use LogicException;
use Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface;
use Phil\InboundMailBundle\Domain\Address;
use Phil\InboundMailBundle\Domain\Attachment;
use Phil\InboundMailBundle\Domain\Authentication\Authentication;
use Phil\InboundMailBundle\Domain\Authentication\AuthenticationResults;
use Phil\InboundMailBundle\Domain\Authentication\Verdict;
use Phil\InboundMailBundle\Domain\Contract\RawMessageStoreInterface;
use Phil\InboundMailBundle\Domain\Contract\SenderDirectoryInterface;
use Phil\InboundMailBundle\Domain\Event\InboundMailScreened;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Phil\InboundMailBundle\Domain\ForwardedMessage;
use Phil\InboundMailBundle\Domain\InboundMessage;
use Phil\InboundMailBundle\Domain\Kept;
use Phil\InboundMailBundle\Domain\Outcome;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Domain\Reason;
use Phil\InboundMailBundle\Domain\Receipt;
use Phil\InboundMailBundle\Domain\ReplyAddresses;
use Phil\InboundMailBundle\Domain\ReplyExtractor;
use Phil\InboundMailBundle\Domain\Routing\RouteMatch;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\MimeReader\Mailbox;
use Phil\MimeReader\MimeReader;
use Phil\MimeReader\Part;
use Phil\UploadScan\Contract\Scanner;
use Phil\UploadScan\Decision;
use Phil\UploadScan\ScanResult;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;

/**
 * The port every input goes through: a raw message is kept under its key, then read, routed, screened and handed to its
 * route's handler.
 *
 * The screening, in order: a message sent by a program is ignored; a message no route takes is unrouted; a DMARC
 * failure is rejected; a message no trusted result authenticates, an author the sender directory does not know, a
 * reply address whose signature is wrong, a message cut by a limit, a message nested deeper than the reader reads and
 * an attachment that could not be scanned make the message held, or rejected as the policy says; an infected
 * attachment rejects it. A rejected message never reaches its handler. The attachments of the messages a message holds
 * — a forward — are scanned too, each with where it comes from.
 *
 * A message is noted processed once its outcome is known: one kept but never processed, because its handler failed or
 * its worker stopped, is processed when it is received again, instead of being found a duplicate.
 */
final readonly class InboundMailReceiver
{
    public const string NO_SCANNER = 'No scanner is configured.';

    public const int MAX_REFERENCES = 100;

    private const array MESSAGE_TYPES = ['message/rfc822', 'message/global'];

    /**
     * @param ContainerInterface $handlers the handlers of the routes, by the service names the routes give
     * @param int                $maxDepth the nesting the reader reads, its `Limits::$maxDepth`
     */
    public function __construct(
        private MimeReader $reader,
        private RawMessageStoreInterface $store,
        private Router $router,
        private ScreeningPolicy $policy,
        private ContainerInterface $handlers,
        private ClockInterface $clock,
        private int $maxBytes,
        private ?Scanner $scanner = null,
        private ?SenderDirectoryInterface $senders = null,
        private ?ReplyAddresses $replyAddresses = null,
        private ?EventDispatcherInterface $dispatcher = null,
        private int $maxDepth = 12,
    ) {
    }

    /**
     * Keeps a message and processes it at once.
     *
     * @param list<string> $recipients the envelope recipients the input gave; empty to read the addressees of the message
     *
     * @throws InvalidStoredMessage when the message is too large or a recipient is not an address
     */
    public function receive(#[SensitiveParameter] string $raw, array $recipients = []): Receipt
    {
        $kept = $this->keep($raw, $recipients);

        return $kept->processed ? $this->screened(new Receipt(Outcome::Duplicate, $kept->key)) : $this->process($kept->key);
    }

    /**
     * Keeps a message for a later `process()`: an input that answers its sender at once keeps first, and processes in
     * a worker — unless `Kept::$processed` says it was processed already.
     *
     * @param list<string> $recipients the envelope recipients the input gave; empty to read the addressees of the message
     *
     * @throws InvalidStoredMessage when the message is too large or a recipient is not an address
     */
    public function keep(#[SensitiveParameter] string $raw, array $recipients = []): Kept
    {
        if (\strlen($raw) > $this->maxBytes) {
            throw InvalidStoredMessage::because(\sprintf('A message is kept up to %d bytes.', $this->maxBytes));
        }

        $messageId = $this->reader->read($raw)->headers->get('Message-ID');
        $message = new RawMessage(RawMessage::keyOf($messageId, $recipients, $raw), $raw, $recipients, $this->clock->now());

        $new = $this->store->add($message);

        return new Kept($message->key, $new, !$new && $this->store->isProcessed($message->key));
    }

    /**
     * Reads, routes, screens and hands to its handler the message kept under a key, then notes it processed. A message
     * processed already is processed again: a replay after a handler is fixed.
     */
    public function process(string $key): Receipt
    {
        $stored = $this->store->get($key);

        if (!$stored instanceof RawMessage) {
            return $this->screened(new Receipt(Outcome::Ignored, $key, null, [Reason::Incinerated]));
        }

        $receipt = $this->outcome($stored);
        $this->store->markProcessed($key);

        return $this->screened($receipt);
    }

    private function outcome(RawMessage $stored): Receipt
    {
        $key = $stored->key;
        $part = $this->reader->read($stored->raw);
        $autoSubmitted = strtolower(trim(explode(';', $part->headers->get('Auto-Submitted') ?? 'no')[0]));

        if ('no' !== $autoSubmitted) {
            return new Receipt(Outcome::Ignored, $key, null, [Reason::AutoSubmitted]);
        }

        $recipients = [] !== $stored->recipients ? $stored->recipients : $this->addressees($part);
        $match = $this->router->match($recipients);

        if (!$match instanceof RouteMatch) {
            return new Receipt(Outcome::Unrouted, $key);
        }

        $froms = $part->headers->mailboxes('From', 2);
        $author = 1 === \count($froms) ? Address::normalize($froms[0]->address) : null;
        $authentication = AuthenticationResults::read($part->headers->all('Authentication-Results'), $this->policy->trustedServers);
        $verdict = $authentication->verdict(null === $author ? null : Address::domain($author), $this->policy->publicSuffixes);

        $screening = new Screening();
        $screening->add(Verdict::Fail === $verdict ? Action::Reject : Action::Accept, Reason::AuthenticationFailed);
        $screening->add(Verdict::None === $verdict ? $this->policy->unauthenticated : Action::Accept, Reason::Unauthenticated);

        if (Verdict::Pass === $verdict && null !== $author && $this->senders instanceof SenderDirectoryInterface && !$this->senders->knows($author, $match)) {
            $screening->add($this->policy->unknownSender, Reason::UnknownSender);
        }

        $thread = null;

        if ($this->replyAddresses instanceof ReplyAddresses && $this->replyAddresses->isToken($match->subaddress)) {
            $thread = $this->replyAddresses->thread($match->recipient);
            $screening->add(null === $thread ? Action::Hold : Action::Accept, Reason::ForgedReplyAddress);
        }

        [$truncated, $tooDeep] = $this->cuts($part);
        $screening->add($truncated ? Action::Hold : Action::Accept, Reason::Truncated);
        $screening->add($tooDeep ? Action::Hold : Action::Accept, Reason::TooDeeplyNested);

        $attachments = $screening->rejected() ? [] : $this->attachments($part, $screening);

        if ($screening->rejected()) {
            return new Receipt(Outcome::Rejected, $key, $match->route->name, $screening->reasons());
        }

        $message = $this->message($stored, $part, $recipients, $froms[0] ?? null, $attachments, $authentication, $verdict, $thread);
        $held = [] !== $screening->reasons();
        $handler = $this->handlers->get($match->route->handler);

        if (!$handler instanceof InboundMailHandlerInterface) {
            throw new LogicException(\sprintf('The handler "%s" of the route "%s" does not implement %s.', $match->route->handler, $match->route->name, InboundMailHandlerInterface::class));
        }

        $handler->handle(new Delivery($message, $match, $held, $screening->reasons()));

        return new Receipt($held ? Outcome::Held : Outcome::Delivered, $key, $match->route->name, $screening->reasons());
    }

    /**
     * @return list<string>
     */
    private function addressees(Part $part): array
    {
        return array_map(
            static fn (Mailbox $mailbox): string => $mailbox->address,
            [...$part->headers->mailboxes('To', 100), ...$part->headers->mailboxes('Cc', 100)],
        );
    }

    /**
     * Whether a limit cut the message: its octets or its parts; and whether its nesting did, a container at the depth
     * the reader stops at read without its parts.
     *
     * @return array{bool, bool}
     */
    private function cuts(Part $part, int $depth = 0): array
    {
        $container = $part->isMultipart() || \in_array($part->type, self::MESSAGE_TYPES, true);
        $tooDeep = $part->incomplete && $container && [] === $part->parts && !$part->message instanceof Part && $depth + 1 >= $this->maxDepth;
        $truncated = $part->incomplete && !$tooDeep;

        foreach ([...$part->parts, ...($part->message instanceof Part ? [$part->message] : [])] as $child) {
            [$childTruncated, $childTooDeep] = $this->cuts($child, $depth + 1);
            $truncated = $truncated || $childTruncated;
            $tooDeep = $tooDeep || $childTooDeep;
        }

        return [$truncated, $tooDeep];
    }

    /**
     * @return list<Attachment>
     */
    private function attachments(Part $part, Screening $screening): array
    {
        $attachments = [];

        foreach ($this->attachmentParts($part) as [$child, $provenance]) {
            $scan = $this->scan($child);
            $decision = $this->policy->scanPolicy->decide($scan);
            $attachments[] = new Attachment($child, $child->filename() ?? '', $child->type, $scan, $decision, $provenance);

            $screening->add($scan->isInfected() ? Action::Reject : Action::Accept, Reason::InfectedAttachment);
            $screening->add(!$scan->isInfected() && Decision::Reject === $decision ? Action::Hold : Action::Accept, Reason::UnscannedAttachment);
            $screening->add(Decision::Flag === $decision ? Action::Hold : Action::Accept, Reason::FlaggedAttachment);
        }

        return $attachments;
    }

    /**
     * The attachments of a message and those of the messages it holds, in their order, each with the forwarded
     * messages it came through, the outermost first.
     *
     * @param list<ForwardedMessage> $provenance
     *
     * @return list<array{Part, list<ForwardedMessage>}>
     */
    private function attachmentParts(Part $message, array $provenance = []): array
    {
        $found = [];

        foreach ($message->walk() as $part) {
            if ($part->isAttachment()) {
                $found[] = [$part, $provenance];
            }

            if ($part->message instanceof Part) {
                array_push($found, ...$this->attachmentParts($part->message, [...$provenance, ForwardedMessage::of($part->message)]));
            }
        }

        return $found;
    }

    private function scan(Part $part): ScanResult
    {
        if (!$this->scanner instanceof Scanner) {
            return ScanResult::error(self::NO_SCANNER);
        }

        $stream = $part->stream();

        try {
            return $this->scanner->scanStream($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param list<string>     $recipients
     * @param list<Attachment> $attachments
     */
    private function message(RawMessage $stored, Part $part, array $recipients, ?Mailbox $from, array $attachments, Authentication $authentication, Verdict $verdict, ?string $thread): InboundMessage
    {
        $messageId = trim($part->headers->get('Message-ID') ?? '', " \t<>");
        $inReplyTo = $this->identifiers($part->headers->get('In-Reply-To') ?? '');
        $text = $part->textBody();

        return new InboundMessage(
            key: $stored->key,
            part: $part,
            receivedAt: $stored->receivedAt,
            recipients: $recipients,
            from: $from,
            subject: $part->headers->decoded('Subject') ?? '',
            messageId: '' === $messageId ? null : $messageId,
            inReplyTo: $inReplyTo[0] ?? null,
            references: \array_slice($this->identifiers($part->headers->get('References') ?? ''), -self::MAX_REFERENCES),
            text: $text,
            html: $part->htmlBody(),
            reply: ReplyExtractor::extract($text ?? ''),
            attachments: $attachments,
            authentication: $authentication,
            verdict: $verdict,
            thread: $thread,
        );
    }

    /**
     * The message identifiers of a field, without their angle brackets.
     *
     * @return list<string>
     */
    private function identifiers(string $field): array
    {
        preg_match_all('/<([^<>\s]{1,998})>/', $field, $matches);

        return $matches[1];
    }

    private function screened(Receipt $receipt): Receipt
    {
        $this->dispatcher?->dispatch(new InboundMailScreened($receipt->key, $receipt->outcome, $receipt->route, $receipt->reasons));

        return $receipt;
    }
}
