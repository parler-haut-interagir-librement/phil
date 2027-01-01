<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Handler;

use DateTimeImmutable;
use Phil\EmailAddress\Contract\MailDomainResolver;
use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\EmailAddress\MailDomain;
use Phil\NewsletterBundle\Application\Content\ContentRenderer;
use Phil\NewsletterBundle\Application\Exception\MailNotSent;
use Phil\NewsletterBundle\Application\Message\SendConfirmation;
use Phil\NewsletterBundle\Application\NewsletterUrls;
use Phil\NewsletterBundle\Application\Sending\AuthenticationWarning;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\SignedLinks;
use Phil\NewsletterBundle\Domain\Contract\MailingListRepository;
use Phil\NewsletterBundle\Domain\Contract\SubscriberRepository;
use Phil\NewsletterBundle\Domain\Contract\TemplateRepository;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Twig\Environment;

/**
 * Sends the confirmation of a double opt-in, with its signed link, valid seven days by default. The site's template
 * `confirmation`, or the shared one, is rendered in the sandbox; without one, the bundle's own template. A
 * subscription confirmed or left meanwhile gets nothing.
 *
 * Asking for a consent is itself a commercial message under CASL (s. 1(3)): a sender profile that does not say who sends
 * stops it with `SenderNotIdentified`, the subscription left pending.
 *
 * With a resolver of mail domains, the domain of the address is asked first, here in the worker rather than during the
 * request that subscribed: a domain that receives no mail — no MX, A nor AAAA record, or a null MX — gets no
 * confirmation, its subscription is marked refused, and a notice is logged with the identifiers of the subscriber and
 * the list, never the address. A lookup that fails says nothing, and the confirmation goes out.
 *
 * The email goes through Symfony Mailer's transports, never `MailerInterface`: with `SendEmailMessage` routed to a
 * Messenger transport, the address and the signed link would wait in a second queue. A refusal of the transport is
 * thrown as `MailNotSent`, which does not name the address, and Messenger retries the `SendConfirmation` message, which carries identifiers only. A transport past the
 * limit of its own rate limiter throws a `RecoverableMessageHandlingException` instead, whose delay is the limiter's:
 * Messenger tries the message again once the limiter allows it, whatever its retry strategy.
 *
 * The membership keeps when its confirmation left: a message delivered again afterwards sends nothing, until the
 * subscriber subscribes again. With a `LockFactory`, the confirmation of one subscription is sent under a lock: of two
 * workers handed the same message at once, by a redelivery or a duplicate, the one that finds it held sends nothing. A
 * worker stopped between the send and the mark leaves a message that sends it a second time, with the same
 * `Message-ID`.
 */
#[AsMessageHandler]
final readonly class SendConfirmationHandler
{
    public const string TEMPLATE = 'confirmation';

    public const string BUILT_IN = '@PhilNewsletter/email/confirmation.html.twig';

    /** How long the link works by default, in seconds: seven days. */
    public const int LIFETIME = 604_800;

    public const string LOCK = 'phil_newsletter.confirmation.';

    private const float LOCK_TTL = 60.0;

    private LoggerInterface $logger;

    public function __construct(
        private SubscriberRepository $subscribers,
        private MailingListRepository $lists,
        private TemplateRepository $templates,
        private SenderProfiles $profiles,
        private SignedLinks $links,
        private NewsletterUrls $urls,
        private ContentRenderer $renderer,
        private MessageComposer $composer,
        private Environment $twig,
        private TransportInterface $transport,
        private ClockInterface $clock,
        private ?MailDomainResolver $mailDomains = null,
        ?LoggerInterface $logger = null,
        private ?LockFactory $locks = null,
        private ?AuthenticationWarning $authentication = null,
        private int $linkLifetime = self::LIFETIME,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function __invoke(SendConfirmation $message): void
    {
        $lock = $this->locks?->createLock(self::LOCK.hash('sha256', $message->subscriberId.'|'.$message->listId), self::LOCK_TTL);

        if ($lock instanceof LockInterface && !$lock->acquire()) {
            return;
        }

        try {
            $this->confirm($message);
        } finally {
            $lock?->release();
        }
    }

    private function confirm(SendConfirmation $message): void
    {
        $subscriber = $this->subscribers->get($message->subscriberId);
        $list = $this->lists->get($message->listId);
        $membership = $this->subscribers->membership($message->subscriberId, $message->listId);

        if (!$subscriber instanceof Subscriber || !$list instanceof MailingList || !$membership instanceof Membership || MembershipStatus::Pending !== $membership->status || $membership->confirmationSentAt instanceof DateTimeImmutable || $subscriber->isSuppressed()) {
            return;
        }

        $profile = $this->profiles->get($list->senderProfile);
        $sender = $profile->identified();
        $mailDomain = $this->mailDomain($subscriber);

        if (false === $mailDomain?->acceptsMail()) {
            $membership->refuse($this->clock->now());
            $this->subscribers->saveRefused($membership);
            $this->logger->notice('The confirmation of subscriber {subscriber} to list {list} was not sent: the domain of the address receives no mail ({mail_domain}).', [
                'subscriber' => $subscriber->id,
                'list' => $list->id,
                'mail_domain' => $mailDomain->value,
            ]);

            return;
        }

        $context = [
            'list_name' => $list->name,
            'site' => $list->site->key,
            'confirm_url' => $this->urls->to(NewsletterUrls::CONFIRM, $this->links->sign(LinkPurpose::Confirm, $subscriber->id, $list->id, $this->linkLifetime), $list->site),
        ];
        $template = $this->templates->find($list->site, self::TEMPLATE);

        if ($template instanceof Template) {
            $rendered = $this->renderer->template($template, $context, $sender);
        } else {
            $context['sender'] = $sender->toArray();
            $page = $this->twig->load(self::BUILT_IN);
            $rendered = $this->renderer->message(trim($page->renderBlock('subject', $context)), $page->renderBlock('html', $context), $sender);
        }

        $this->authentication?->warn($profile);

        $id = 'confirm-'.substr(hash('sha256', $subscriber->id.$list->id), 0, 24);

        try {
            // The moment of the request tells a copy of this confirmation from the one of a later request.
            $this->transport->send($this->composer->compose($id, $subscriber, $profile, $rendered, '', $list, false, $id.'.'.$membership->changedAt->getTimestamp()));
        } catch (RateLimitExceededException $rateLimitExceededException) {
            $delay = (int) ceil(((float) $rateLimitExceededException->getRetryAfter()->format('U.u') - (float) $this->clock->now()->format('U.u')) * 1000);

            throw new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $rateLimitExceededException, max(0, $delay));
        } catch (TransportExceptionInterface|MimeException $failure) {
            throw MailNotSent::because($id, $failure);
        }

        $this->subscribers->markConfirmationSent($subscriber->id, $list->id, $this->clock->now());
    }

    /**
     * What the DNS says of the domain of the address; nothing without a resolver, or for an address at an IP literal.
     */
    private function mailDomain(Subscriber $subscriber): ?MailDomain
    {
        if (!$this->mailDomains instanceof MailDomainResolver) {
            return null;
        }

        try {
            $address = EmailAddress::parse($subscriber->email);
        } catch (InvalidEmailAddress) {
            return null;
        }

        return $address->isIpLiteral() ? null : $this->mailDomains->resolve($address->asciiDomain);
    }
}
