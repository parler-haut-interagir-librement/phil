<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use Closure;
use LogicException;
use Override;
use Phil\BounceParser\BounceKind;
use Phil\BounceParser\BounceParser;
use Phil\BounceParser\Verp;
use Phil\EmailAddress\Contract\MailDomainResolver;
use Phil\EmailAddress\Dns\StaticResolver;
use Phil\EmailAddress\MailDomain;
use Phil\MailAuthCheck\Contract\TxtResolver;
use Phil\MailAuthCheck\MailAuthCheck;
use Phil\NewsletterBundle\Application\ApprovalPolicy;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Application\Content\RenderedMessage;
use Phil\NewsletterBundle\Application\Exception\MailNotSent;
use Phil\NewsletterBundle\Application\Exception\NotFound;
use Phil\NewsletterBundle\Application\Exception\SenderNotIdentified;
use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Application\Handler\DispatchDueCampaignsHandler;
use Phil\NewsletterBundle\Application\Handler\SendCampaignHandler;
use Phil\NewsletterBundle\Application\Handler\SendConfirmationHandler;
use Phil\NewsletterBundle\Application\Handler\SendDeliveryHandler;
use Phil\NewsletterBundle\Application\ListRecipients;
use Phil\NewsletterBundle\Application\Message\DispatchDueCampaigns;
use Phil\NewsletterBundle\Application\Message\SendCampaign;
use Phil\NewsletterBundle\Application\Message\SendConfirmation;
use Phil\NewsletterBundle\Application\Message\SendDelivery;
use Phil\NewsletterBundle\Application\NewsletterUrls;
use Phil\NewsletterBundle\Application\Sending\AuthenticationWarning;
use Phil\NewsletterBundle\Application\Sending\MessageComposer;
use Phil\NewsletterBundle\Application\Sending\SenderProfile;
use Phil\NewsletterBundle\Application\Sending\SenderProfiles;
use Phil\NewsletterBundle\Application\SubscribeOutcome;
use Phil\NewsletterBundle\Application\Tracking\ClickTracker;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Enum\CampaignStatus;
use Phil\NewsletterBundle\Domain\Enum\ClickTracking;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\LinkPurpose;
use Phil\NewsletterBundle\Domain\Enum\MembershipStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Enum\SuppressionReason;
use Phil\NewsletterBundle\Domain\Exception\InvalidNewsletterValue;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\MailingList;
use Phil\NewsletterBundle\Domain\Model\Membership;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\Model\Template;
use Phil\NewsletterBundle\Domain\ValueObject\SendWindow;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Site\ConfiguredSite;
use Phil\NewsletterBundle\Tests\Unit\Fixture\CountingTxtResolver;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\RecordingLockStore;
use Phil\NewsletterBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\NewsletterBundle\Tests\Unit\Fixture\RivalClaims;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ScriptedThrottle;
use Phil\NewsletterBundle\Tests\Unit\Fixture\SenderDns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TrackingHeader;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Throwable;

#[CoversClass(SendCampaignHandler::class)]
#[CoversClass(AuthenticationWarning::class)]
#[CoversClass(SendDeliveryHandler::class)]
#[CoversClass(SendConfirmationHandler::class)]
#[CoversClass(DispatchDueCampaignsHandler::class)]
#[CoversClass(Campaigns::class)]
#[CoversClass(ListRecipients::class)]
#[CoversClass(MessageComposer::class)]
#[CoversClass(SenderProfile::class)]
#[CoversClass(SiteWithoutBaseUrl::class)]
#[CoversClass(SenderProfiles::class)]
#[CoversClass(NewsletterUrls::class)]
final class SendingTest extends TestCase
{
    private Newsletter $newsletter;

    private ScriptedThrottle $throttle;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->throttle = new ScriptedThrottle();
    }

    public function testACampaignIsQueuedOncePerRecipientThenEachMessageIsSent(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $bob = $this->subscribe($list, 'bob@example.org');
        $this->subscribe($this->newsletter->list('other', false), 'carl@example.com');
        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', "# News\n\n[Read it](https://example.com/news) or [mail](mailto:a@example.com)", 'A preheader');
        $this->newsletter->campaigns->save($campaign);

        $this->campaigns()->sendNow($campaign);
        self::assertEquals([new SendCampaign('c1', SendRun::idFor('c1', 1))], $this->newsletter->bus->messages(SendCampaign::class));
        $this->campaignHandler()(new SendCampaign('c1'));
        $this->campaignHandler()(new SendCampaign('c1'));

        $queued = $this->newsletter->bus->messages(SendDelivery::class);
        self::assertCount(2, $queued);
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame(['queued' => 2], $this->campaigns()->results('c1')['deliveries']);

        foreach ($queued as $message) {
            $this->deliveryHandler()($message);
        }

        self::assertCount(2, $this->newsletter->mailer->sent);
        self::assertSame(['sent' => 2], $this->campaigns()->results('c1')['deliveries']);
        $email = $this->newsletter->mailer->sent[0];
        $recipient = $email->getTo()[0]->getAddress();
        $subscriber = 'ada@example.com' === $recipient ? $ada : $bob;
        self::assertSame('Hello', $email->getSubject());
        self::assertSame('news@example.com', $email->getFrom()[0]->getAddress());
        self::assertSame('Example', $email->getFrom()[0]->getName());
        $headers = $email->getHeaders();
        self::assertMatchesRegularExpression('#^<https://example\.com/newsletter/unsubscribe/[A-Za-z0-9_.-]+>$#', (string) $headers->get('List-Unsubscribe')?->getBodyAsString());
        self::assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')?->getBodyAsString());
        self::assertSame('The news <news.default.example.com>', $headers->get('List-Id')?->getBodyAsString());
        self::assertSame('bulk', $headers->get('Precedence')?->getBodyAsString());
        self::assertFalse($headers->has('X-Transport'));
        $metadata = $headers->get('X-Metadata-'.MessageComposer::METADATA);
        self::assertInstanceOf(MetadataHeader::class, $metadata);
        self::assertSame(Delivery::idFor('c1', $subscriber->id), $metadata->getValue());
        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('A preheader', $html);
        self::assertStringContainsString('<h1', $html);
        self::assertStringContainsString('https://example.com/newsletter/c/', $html);
        self::assertStringNotContainsString('href="https://example.com/news"', $html);
        self::assertStringContainsString('mailto:a@example.com', $html);
        self::assertStringContainsString('https://example.com/newsletter/preferences/', $html);
        $text = (string) $email->getTextBody();
        self::assertStringContainsString('News', $text);
        self::assertStringContainsString('<'.substr((string) $headers->get('List-Unsubscribe')?->getBodyAsString(), 1, -1).'>', $text);
        self::assertMatchesRegularExpression('#Your preferences <https://example\.com/newsletter/preferences/[A-Za-z0-9_.-]+>#', $text);
        $tracking = $headers->get(TrackingHeader::NAME);
        self::assertInstanceOf(TrackingHeader::class, $tracking);
        self::assertSame([false, false], [$tracking->getOpens(), $tracking->getClicks()]);

        $link = $this->newsletter->links->verify($this->token('#/unsubscribe/([A-Za-z0-9_.-]+)>#', (string) $headers->get('List-Unsubscribe')?->getBodyAsString()), LinkPurpose::Unsubscribe);
        self::assertSame([$subscriber->id, $list->id, null], [$link->subject, $link->extra, $link->expiresAt]);
        self::assertSame($this->newsletter->clock->now()->getTimestamp() + 31_536_000, $this->newsletter->links->verify($this->token('#/preferences/([A-Za-z0-9_.-]+)"#', $html), LinkPurpose::Preferences)->expiresAt);
        self::assertSame(['default|example.com', 'default|example.org'], array_values(array_unique([...$this->throttle->domains])));
    }

    public function testACampaignWithoutTrackingKeepsItsLinks(): void
    {
        $list = $this->newsletter->list('news', false);
        $this->subscribe($list, 'ada@example.com');
        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', '[Read](https://example.com/news)', clickTracking: ClickTracking::Off);
        $this->newsletter->campaigns->save($campaign);

        $this->campaignHandler()(new SendCampaign('c1'));
        $this->deliveryHandler()($this->newsletter->bus->messages(SendDelivery::class)[0]);

        self::assertStringContainsString('href="https://example.com/news"', (string) $this->newsletter->mailer->sent[0]->getHtmlBody());
        self::assertSame(CampaignStatus::Sent, $this->newsletter->campaigns->get('c1')?->status);
    }

    public function testACampaignOfAStoredLayoutAndAProfile(): void
    {
        $list = $this->newsletter->list('news', false, profile: 'promo');
        $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('house', null, '', '<main>{{ content }}</main><a href="{{ unsubscribe_url }}">{{ list_name|upper }}</a>', $this->newsletter->clock->now()));
        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', '**Bold**', template: 'house');
        $this->newsletter->campaigns->save($campaign);

        $this->campaignHandler()(new SendCampaign('c1'));
        $this->deliveryHandler()($this->newsletter->bus->messages(SendDelivery::class)[0]);

        $email = $this->newsletter->mailer->sent[0];
        self::assertStringContainsString('<main><p><strong>Bold</strong></p></main>', (string) $email->getHtmlBody());
        self::assertStringContainsString('THE NEWS', (string) $email->getHtmlBody());
        self::assertSame('promo@example.com', $email->getFrom()[0]->getAddress());
        self::assertSame('promotions', $email->getHeaders()->get('X-Transport')?->getBodyAsString());
        self::assertSame('<https://example.com/u>, <mailto:leave@example.com?subject=unsubscribe>', preg_replace('#<https://[^>]+>#', '<https://example.com/u>', (string) $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString()));
        self::assertSame('reply@example.com', $email->getReplyTo()[0]->getAddress());
        self::assertStringStartsWith('bounces+', (string) $email->getReturnPath()?->getAddress());
    }

    public function testAMessageIsSkippedForWhoeverMayNotReceiveIt(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $bob = $this->subscribe($list, 'bob@example.com');
        $carl = $this->subscribe($list, 'carl@example.com');
        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi');
        $this->newsletter->campaigns->save($campaign);
        $this->campaignHandler()(new SendCampaign('c1'));
        $this->newsletter->subscriptions->leave($ada->id, $list->id);
        $this->newsletter->subscriptions->pause($bob->id, $this->newsletter->clock->now()->modify('+1 week'));
        $this->newsletter->suppressions->suppress(Site::default(), 'carl@example.com', SuppressionReason::Bounced);
        $this->newsletter->deliveries->create(new Delivery('gone', 'nobody', null, 'x', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('no-template', $carl->id, null, null, $this->newsletter->clock->now()));

        foreach ([...$this->newsletter->bus->messages(SendDelivery::class), new SendDelivery('gone'), new SendDelivery('missing')] as $message) {
            $this->deliveryHandler()($message);
        }

        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame(['skipped' => 3], $this->campaigns()->results('c1')['deliveries']);
        self::assertSame(DeliveryStatus::Skipped, $this->newsletter->deliveries->get('gone')?->status);
    }

    public function testATemplateSentOnItsOwn(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Welcome to {{ site }} & co', '<p>Hello from {{ site }}</p>', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d2', $ada->id, null, 'missing', $this->newsletter->clock->now()));

        $this->deliveryHandler()(new SendDelivery('d1'));
        $this->deliveryHandler()(new SendDelivery('d2'));

        $email = $this->newsletter->mailer->sent[0];
        self::assertCount(1, $this->newsletter->mailer->sent);
        self::assertSame('Welcome to default & co', $email->getSubject());
        self::assertSame('<p>Hello from default</p><p style="margin: 16px; font-size: 13px; text-align: center;">Example Inc.<br>1 Main Street, Montréal QC H2X 1Y4<br>https://example.com/contact</p>', $email->getHtmlBody());
        self::assertFalse($email->getHeaders()->has('Precedence'));
        self::assertFalse($email->getHeaders()->has('List-Id'));
        self::assertTrue($email->getHeaders()->has('List-Unsubscribe'));
        self::assertSame(DeliveryStatus::Skipped, $this->newsletter->deliveries->get('d2')?->status);
    }

    public function testOutsideTheWindowOrPastThePaceTheMessageWaits(): void
    {
        $list = $this->newsletter->list('news', false, profile: 'office');
        $this->subscribe($list, 'ada@example.com');
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi'));
        $this->campaignHandler()(new SendCampaign('c1'));
        [$message] = $this->newsletter->bus->messages(SendDelivery::class);
        $this->newsletter->clock->modify('2026-11-14 10:00:00 UTC');

        $this->deliveryHandler()($message);
        self::assertSame(169_200_000, $this->lastDelay());
        self::assertSame([], $this->throttle->domains);

        $this->newsletter->clock->modify('2026-11-16 09:00:00 UTC');
        $this->throttle->waits = [42];
        $this->deliveryHandler()($message);
        self::assertSame(42_000, $this->lastDelay());
        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame(['queued' => 1], $this->campaigns()->results('c1')['deliveries']);

        $this->deliveryHandler()($message);
        $mailer = $this->newsletter->mailer;
        self::assertSame(['office@example.com'], array_map(static fn (Email $email): string => $email->getFrom()[0]->getAddress(), $mailer->sent));
    }

    public function testATransportFailureIsRetried(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->mailer->failures = 1;

        try {
            $this->deliveryHandler()(new SendDelivery('d1'));
            self::fail('Expected a transport failure.');
        } catch (MailNotSent) {
            self::assertSame([DeliveryStatus::Failed, 1], [$this->newsletter->deliveries->get('d1')?->status, $this->newsletter->deliveries->get('d1')?->attempts]);
        }

        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertSame([DeliveryStatus::Sent, 2], [$this->newsletter->deliveries->get('d1')?->status, $this->newsletter->deliveries->get('d1')?->attempts]);
        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertCount(1, $this->newsletter->mailer->sent);
    }

    /**
     * Messenger logs the exception of each attempt, and those before it.
     */
    #[DataProvider('refusals')]
    public function testARefusalThatQuotesTheAddressIsThrownWithoutIt(Throwable $failure, int $code): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $thrown = [];
        $this->newsletter->mailer->failure = $failure;

        try {
            $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        } catch (MailNotSent $mailNotSent) {
            $thrown[] = $mailNotSent;
        }

        $this->newsletter->subscriptions->confirm($ada->id, $list->id);
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->mailer->failure = $failure;

        try {
            $this->deliveryHandler()(new SendDelivery('d1'));
        } catch (MailNotSent $mailNotSent) {
            $thrown[] = $mailNotSent;
            self::assertSame(\sprintf('The message "d1" was not sent: %s, code %d.', $failure::class, $code), $mailNotSent->getMessage());
        }

        self::assertCount(2, $thrown);

        foreach ($thrown as $mailNotSent) {
            self::assertSame($code, $mailNotSent->getCode());
            self::assertStringNotContainsString('ada@example.com', (string) $mailNotSent);
            self::assertNull($mailNotSent->getPrevious());
        }

        self::assertTrue($this->newsletter->deliveries->get('d1')?->isPending());
        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertSame(1, $this->sentCount());
    }

    /**
     * @return iterable<string, array{Throwable, int}>
     */
    public static function refusals(): iterable
    {
        yield 'the reply of a server' => [new TransportException('Expected response code "250" but got code "550", with message "550 <ada@example.com> unknown".', 550), 550];
        yield 'an address Symfony refuses' => [new RfcComplianceException('Email "ada@example.com" does not comply with addr-spec of RFC 2822.'), 0];
    }

    /**
     * A worker waits for the mail server while the person clicks, or asks to be forgotten.
     */
    #[TestWith(['forget'])]
    #[TestWith(['leave'])]
    #[TestWith(['pause'])]
    #[TestWith(['bounce'])]
    public function testWhatChangesWhileTheTransportIsAskedStays(string $change): void
    {
        $n = $this->newsletter;
        $ada = $this->subscribe($n->list('news', false), 'ada@example.com');
        $n->templates->save(new Template('welcome', null, 'Hi', 'Hi', $n->clock->now()));
        $n->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $n->clock->now()));

        $until = $n->clock->now()->modify('+1 week');
        $n->mailer->meanwhile = static fn (): mixed => match ($change) {
            'forget' => $n->subscriptions->forget($ada),
            'leave' => $n->subscriptions->leave($ada->id),
            'pause' => $n->subscriptions->pause($ada->id, $until),
            default => new BounceHandler(new BounceParser(), $n->subscribers, $n->deliveries, $n->suppressions, $n->subscriptions, new ConfiguredSite(), $n->clock)->handleEvent(BounceKind::Hard, 'ada@example.com', 'd1'),
        };

        $this->deliveryHandler()(new SendDelivery('d1'));

        self::assertSame(1, $this->sentCount());
        $stored = $n->subscribers->get($ada->id);
        self::assertSame(match ($change) {
            'forget' => [null, null, null],
            'leave' => [SubscriberStatus::Unsubscribed, null, DeliveryStatus::Sent],
            'pause' => [SubscriberStatus::Paused, $until->getTimestamp(), DeliveryStatus::Sent],
            default => [SubscriberStatus::Bounced, null, DeliveryStatus::Bounced],
        }, [$stored?->status, $stored?->pausedUntil?->getTimestamp(), $n->deliveries->get('d1')?->status]);
    }

    /**
     * The DNS may answer long after it was asked.
     */
    public function testASubscriptionConfirmedWhileItsDomainIsLookedUpStays(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $n->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $resolver = new readonly class(static fn (): bool => $n->subscriptions->confirm($ada->id, $list->id)) implements MailDomainResolver {
            public function __construct(
                private Closure $meanwhile,
            ) {
            }

            #[Override]
            public function resolve(string $domain): MailDomain
            {
                ($this->meanwhile)();

                return MailDomain::NoRecord;
            }
        };

        $this->confirmationHandler($resolver)(new SendConfirmation($ada->id, $list->id));

        self::assertSame(MembershipStatus::Active, $n->subscribers->membership($ada->id, $list->id)?->status);
    }

    public function testAMessageAnotherWorkerClaimedIsNotSentTwice(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));

        $this->deliveryHandler(new RivalClaims($this->newsletter->deliveries))(new SendDelivery('d1'));

        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame([], $this->throttle->domains);
        self::assertSame(DeliveryStatus::Sending, $this->newsletter->deliveries->get('d1')?->status);

        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertSame([], $this->newsletter->mailer->sent, 'A delivery being sent is left to its worker.');
    }

    public function testAnUnexpectedFailureGivesTheClaimBack(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));

        $this->throttle->failure = new RuntimeException('The throttle is down.');

        try {
            $this->deliveryHandler()(new SendDelivery('d1'));
            self::fail('Expected the failure of the throttle.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The throttle is down.', $runtimeException->getMessage());
        }

        self::assertSame([DeliveryStatus::Queued, 0], [$this->newsletter->deliveries->get('d1')?->status, $this->newsletter->deliveries->get('d1')?->attempts]);

        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertCount(1, $this->newsletter->mailer->sent);
    }

    public function testATransportPastItsRateLimitSendsTheMessageAgainOnceTheLimiterAllowsItWithoutAFailure(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->mailer->limitedUntil = $this->newsletter->clock->now()->modify('+90 seconds 250 milliseconds');

        $this->deliveryHandler()(new SendDelivery('d1'));

        self::assertSame(91_000, $this->lastDelay());
        self::assertSame(['d1'], array_map(static fn (SendDelivery $message): string => $message->deliveryId, $this->newsletter->bus->messages(SendDelivery::class)));
        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame([DeliveryStatus::Queued, 0], [$this->newsletter->deliveries->get('d1')?->status, $this->newsletter->deliveries->get('d1')?->attempts]);

        $this->deliveryHandler()(new SendDelivery('d1'));
        self::assertSame(['ada@example.com'], $this->recipients());
        self::assertSame([DeliveryStatus::Sent, 1], [$this->newsletter->deliveries->get('d1')?->status, $this->newsletter->deliveries->get('d1')?->attempts]);
    }

    public function testATransportPastItsRateLimitAMomentAgoWaitsOneSecond(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->mailer->limitedUntil = $this->newsletter->clock->now()->modify('-5 seconds');

        $this->deliveryHandler()(new SendDelivery('d1'));

        self::assertSame(1_000, $this->lastDelay());
        self::assertSame(DeliveryStatus::Queued, $this->newsletter->deliveries->get('d1')?->status);
    }

    public function testAPauseOverResumesAndADeliveryResetsSoftBounces(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->subscriptions->pause($ada->id, $this->newsletter->clock->now()->modify('+1 day'));
        self::assertSame(1, $this->newsletter->subscribers->countSoftBounce($ada->id, null));
        $this->newsletter->templates->save(new Template('welcome', null, 'Hi', 'Hi', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->newsletter->clock->modify('+1 day');

        $this->deliveryHandler()(new SendDelivery('d1'));

        $stored = $this->newsletter->subscribers->get($ada->id);
        self::assertSame([SubscriberStatus::Active, 0], [$stored?->status, $stored?->softBounces]);
    }

    public function testACancelledCampaignSendsNothing(): void
    {
        $list = $this->newsletter->list('news', false);
        $this->subscribe($list, 'ada@example.com');
        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi');
        $this->newsletter->campaigns->save($campaign);
        $this->campaignHandler()(new SendCampaign('c1'));
        $sending = $this->newsletter->campaigns->get('c1');
        self::assertInstanceOf(Campaign::class, $sending);
        $this->newsletter->campaigns->save(Campaign::restore($sending, CampaignStatus::Cancelled, null, null));

        $this->deliveryHandler()($this->newsletter->bus->messages(SendDelivery::class)[0]);
        self::assertSame([], $this->newsletter->mailer->sent);

        $cancelled = new Campaign('c2', Site::default(), $list->id, 'Hello', 'Hi');
        $this->campaigns()->cancel($cancelled);
        $this->campaignHandler()(new SendCampaign('c2'));
        $this->campaignHandler()(new SendCampaign('none'));
        self::assertSame(CampaignStatus::Cancelled, $this->newsletter->campaigns->get('c2')?->status);
        self::assertCount(1, $this->newsletter->bus->messages(SendDelivery::class));
    }

    public function testScheduledCampaignsStartAtTheirTime(): void
    {
        $list = $this->newsletter->list('news', false);
        $early = new Campaign('early', Site::default(), $list->id, 'A', 'A');
        $late = new Campaign('late', Site::default(), $list->id, 'B', 'B');
        $this->campaigns()->schedule($early, $this->newsletter->clock->now()->modify('+1 hour'));
        $this->campaigns()->schedule($late, $this->newsletter->clock->now()->modify('+2 hours'));
        $handler = new DispatchDueCampaignsHandler($this->campaigns());

        $handler(new DispatchDueCampaigns());
        self::assertSame([], $this->newsletter->bus->messages(SendCampaign::class));
        $this->newsletter->clock->modify('+1 hour');
        $handler(new DispatchDueCampaigns());
        self::assertEquals([new SendCampaign('early', SendRun::idFor('early', 1))], $this->newsletter->bus->messages(SendCampaign::class));
        self::assertSame(CampaignStatus::Sending, $this->newsletter->campaigns->get('early')?->status);
        self::assertSame(0, $this->campaigns()->startDue());
        self::assertSame(CampaignStatus::Scheduled, $this->campaigns()->get('late')->status);

        $this->expectException(NotFound::class);
        $this->campaigns()->get('none');
    }

    public function testRecipientsAreReadInPagesAndASegmentNeedsAResolver(): void
    {
        $list = $this->newsletter->list('news', false);

        for ($i = 0; $i < 502; ++$i) {
            $this->newsletter->subscriptions->subscribe($list, \sprintf('reader%03d@example.com', $i), Newsletter::consent());
        }

        $campaign = new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi');
        $ids = iterator_to_array(new ListRecipients($this->newsletter->subscribers)->recipients($campaign, $this->newsletter->clock->now()), false);
        self::assertCount(502, $ids);
        self::assertCount(502, array_unique($ids));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('The campaign names the segment "vip", and no segment resolver is configured.');
        iterator_to_array(new ListRecipients($this->newsletter->subscribers)->recipients(new Campaign('c2', Site::default(), $list->id, 'Hello', 'Hi', segment: 'vip'), $this->newsletter->clock->now()));
    }

    public function testATransportFailureFailsTheConfirmationForMessengerToRetry(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $mailer = $this->newsletter->mailer;
        $mailer->failures = 1;

        try {
            $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
            self::fail('Expected a transport failure.');
        } catch (MailNotSent $mailNotSent) {
            self::assertSame(\sprintf('The message "confirm-%s" was not sent: %s, code 0.', substr(hash('sha256', $ada->id.$list->id), 0, 24), TransportException::class), $mailNotSent->getMessage());
        }

        self::assertCount(0, $this->newsletter->mailer->sent);
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        self::assertSame(['ada@example.com'], array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $mailer->sent));
    }

    public function testTheConfirmationOfASubscriptionIsSentUnderItsOwnLock(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $store = new RecordingLockStore();
        $locks = new LockFactory($store);
        $resource = SendConfirmationHandler::LOCK.hash('sha256', $ada->id.'|'.$list->id);
        $held = $locks->createLock($resource);
        self::assertTrue($held->acquire());

        $this->confirmationHandler(locks: $locks)(new SendConfirmation($ada->id, $list->id));
        self::assertCount(0, $this->newsletter->mailer->sent);

        $held->release();
        $this->confirmationHandler(locks: $locks)(new SendConfirmation($ada->id, $list->id));
        self::assertCount(1, $this->newsletter->mailer->sent);
        self::assertSame([$resource, $resource], $store->resources);
        self::assertSame([300.0, 60.0], $store->ttls);
        self::assertSame(2, $store->deleted);
    }

    public function testTheLockOfAConfirmationIsReleasedWhenTheTransportFails(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $this->newsletter->mailer->failures = 1;
        $locks = new LockFactory(new RecordingLockStore());

        try {
            $this->confirmationHandler(locks: $locks)(new SendConfirmation($ada->id, $list->id));
            self::fail('Expected a transport failure.');
        } catch (MailNotSent) {
        }

        self::assertTrue($locks->createLock(SendConfirmationHandler::LOCK.hash('sha256', $ada->id.'|'.$list->id))->acquire());
    }

    public function testAConfirmationDeliveredAgainAfterItLeftSendsNothingUntilTheSubscriberSubscribesAgain(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        self::assertNull($this->newsletter->subscribers->membership($ada->id, $list->id)?->confirmationSentAt);

        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        $membership = $this->newsletter->subscribers->membership($ada->id, $list->id);
        self::assertInstanceOf(Membership::class, $membership);
        self::assertEquals($this->newsletter->clock->now(), $membership->confirmationSentAt);
        self::assertSame(MembershipStatus::Pending, $membership->status);

        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        self::assertSame(1, $this->sentCount(), 'A redelivery sends the confirmation once.');

        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        self::assertSame(2, $this->sentCount(), 'Subscribing again asks for a new confirmation.');
    }

    /**
     * A mailbox hides a message whose `Message-ID` it already holds: the copy keeps it, another request does not.
     */
    public function testAConfirmationSentTwiceForOneRequestCarriesTheSameMessageId(): void
    {
        $n = $this->newsletter;
        $list = $n->list();
        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $n->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);

        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        // The worker stopped before it noted that the confirmation left.
        $n->connection->executeStatement('UPDATE phil_newsletter_membership SET confirmation_sent_at = NULL');
        $n->clock->sleep(60);
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));

        $n->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));

        [$first, $copy, $another] = $this->messageIds();
        self::assertMatchesRegularExpression('/^<confirm-[0-9a-f]{24}\.1794564000@example\.com>$/D', $first);
        self::assertSame($first, $copy);
        self::assertSame(str_replace('1794564000', '1794564060', $first), $another);
    }

    public function testTheMessageIdOfADeliveryIsDrawnFromItAndItsDomainIsWrittenInAscii(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $message = new RenderedMessage('Hi', '<p>Hi</p>', 'Hi');

        foreach (['news@example.com', 'news@bücher.example'] as $from) {
            $this->newsletter->mailer->send($this->composer()->compose('d1', $ada, new SenderProfile('default', $from), $message, ''));
        }

        self::assertSame(['<d1@example.com>', '<d1@xn--bcher-kva.example>'], $this->messageIds());
    }

    public function testMarkingTheConfirmationKeepsAConfirmationThatLandedMeanwhile(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $membership = $this->newsletter->subscribers->membership($ada->id, $list->id);
        self::assertInstanceOf(Membership::class, $membership);
        $membership->activate($this->newsletter->clock->now());
        $this->newsletter->subscribers->saveMembership($membership);

        $this->newsletter->subscribers->markConfirmationSent($ada->id, $list->id, $this->newsletter->clock->now());

        $marked = $this->newsletter->subscribers->memberships($ada->id)[0];
        self::assertSame(MembershipStatus::Active, $marked->status);
        self::assertEquals($this->newsletter->clock->now(), $marked->confirmationSentAt);
    }

    public function testATransportPastItsRateLimitHasMessengerRetryTheConfirmationWithTheLimitersDelay(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);
        $this->newsletter->mailer->limitedUntil = $this->newsletter->clock->now()->modify('+12 seconds 500300 microseconds');

        try {
            $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
            self::fail('Expected a recoverable failure.');
        } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
            self::assertSame(12_501, $recoverableMessageHandlingException->getRetryDelay(), 'Rounded up, never before the limiter allows another message.');
            self::assertSame(0, $recoverableMessageHandlingException->getCode());
            self::assertTrue($recoverableMessageHandlingException->forceRetry());
            self::assertInstanceOf(RateLimitExceededException::class, $recoverableMessageHandlingException->getPrevious());
            self::assertSame('The rate limit of the mail transport is exceeded.', $recoverableMessageHandlingException->getMessage());
        }

        self::assertSame([], $this->newsletter->mailer->sent);
        $this->newsletter->mailer->limitedUntil = $this->newsletter->clock->now()->modify('-1 second');

        try {
            $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
            self::fail('Expected a recoverable failure.');
        } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
            self::assertSame(0, $recoverableMessageHandlingException->getRetryDelay());
        }
    }

    public function testTheLinkOfAConfirmationWorksForTheTimeGiven(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);

        $this->confirmationHandler(linkLifetime: 259_200)(new SendConfirmation($ada->id, $list->id));
        $token = $this->token('#/confirm/([A-Za-z0-9_.-]+)"#', (string) $this->newsletter->mailer->sent[0]->getHtmlBody());

        self::assertSame($this->newsletter->clock->now()->getTimestamp() + 259_200, $this->newsletter->links->verify($token, LinkPurpose::Confirm)->expiresAt);
    }

    public function testTheConfirmationOfADoubleOptIn(): void
    {
        $list = $this->newsletter->list();
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);

        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        $email = $this->newsletter->mailer->sent[0];
        self::assertSame('Confirm your subscription to The news', $email->getSubject());
        self::assertFalse($email->getHeaders()->has('List-Unsubscribe'));
        self::assertFalse($email->getHeaders()->has('Precedence'));
        $link = $this->newsletter->links->verify($this->token('#/confirm/([A-Za-z0-9_.-]+)"#', (string) $email->getHtmlBody()), LinkPurpose::Confirm);
        self::assertSame([$ada->id, $list->id, $this->newsletter->clock->now()->getTimestamp() + 604_800], [$link->subject, $link->extra, $link->expiresAt]);
        self::assertMatchesRegularExpression('#<https://example\.com/newsletter/confirm/[A-Za-z0-9_.-]+>#', (string) $email->getTextBody());
        self::assertSame(1, substr_count((string) $email->getTextBody(), 'Example Inc.'), 'The built-in confirmation names the sender itself.');
        self::assertTrue(Newsletter::identity()->isIn((string) $email->getTextBody()));
        self::assertSame('opens=false; clicks=false', $email->getHeaders()->get(TrackingHeader::NAME)?->getBodyAsString());

        $this->newsletter->templates->save(new Template('confirmation', Site::default(), 'Please confirm {{ list_name }}', '<a href="{{ confirm_url }}">Yes</a>', $this->newsletter->clock->now()));
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        self::assertSame('Please confirm The news', $this->newsletter->mailer->sent[1]->getSubject());
        self::assertMatchesRegularExpression('#^Yes <https://example\.com/newsletter/confirm/[A-Za-z0-9_.-]+>\s+Example Inc\.\s+1 Main Street, Montréal QC H2X 1Y4\s+https://example\.com/contact$#', (string) $this->newsletter->mailer->sent[1]->getTextBody());

        $this->newsletter->subscriptions->confirm($ada->id, $list->id);
        $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
        $this->confirmationHandler()(new SendConfirmation('nobody', $list->id));
        self::assertCount(2, $this->newsletter->mailer->sent);
    }

    public function testAConfirmationAndATemplateLeaveWithOneWarningADayWhenTheirProfileFailsTheDns(): void
    {
        $logger = new RecordingLogger();
        $dns = new CountingTxtResolver([]);
        $warning = $this->authenticationWarning($dns, $logger);
        $handler = $this->confirmationHandler(authentication: $warning);
        $list = $this->newsletter->list();

        foreach (['ada@example.com', 'bob@example.com'] as $email) {
            $handler(new SendConfirmation($this->subscribe($list, $email)->id, $list->id));
        }

        $read = $dns->read;
        self::assertGreaterThan(0, $read);
        self::assertSame(['ada@example.com', 'bob@example.com'], $this->recipients());
        self::assertSame(1, $logger->count());
        [$level, $message, $context] = $logger->records[0];
        self::assertSame(['warning', 'The sender profile {profile} sends messages receivers may refuse: {failures}'], [$level, $message]);
        self::assertSame('default', $context['profile']);
        self::assertContains('dmarc.missing', (array) $context['codes']);
        self::assertStringContainsString('example.com publishes no SPF record', (string) json_encode($context['failures']));
        self::assertStringContainsString(' No DMARC record applies to example.com', (string) json_encode($context['failures']));
        self::assertStringNotContainsString('ada@', (string) json_encode($context));

        $carl = $this->subscribe($this->newsletter->list('open', false), 'carl@example.com');
        $this->newsletter->templates->save(new Template('welcome', null, 'Welcome', 'Hello', $this->newsletter->clock->now()));
        $this->newsletter->deliveries->create(new Delivery('d1', $carl->id, null, 'welcome', $this->newsletter->clock->now()));
        $this->deliveryHandler(authentication: $this->authenticationWarning($dns, $logger))(new SendDelivery('d1'));

        self::assertSame('carl@example.com', $this->recipients()[2]);
        self::assertSame(2, $logger->count(), 'A template sent on its own is warned of too.');
    }

    public function testTheWarningIsSilentWhenTheDnsPassesAndNeverHoldsTheMessage(): void
    {
        $list = $this->newsletter->list();
        $signed = $this->newsletter->list('signed', profile: 'signed');
        $logger = new RecordingLogger();
        $this->confirmationHandler(authentication: $this->authenticationWarning(new CountingTxtResolver(SenderDns::records()), $logger))(new SendConfirmation($this->subscribe($signed, 'ada@example.com')->id, $signed->id));
        self::assertSame([['ada@example.com'], []], [$this->recipients(), $logger->records]);

        $this->confirmationHandler(authentication: $this->authenticationWarning(new CountingTxtResolver(null), $logger))(new SendConfirmation($this->subscribe($list, 'bob@example.com')->id, $list->id));
        self::assertSame(['ada@example.com', 'bob@example.com'], $this->recipients());
        self::assertSame(1, $logger->count());
        [$level, $message, $context] = $logger->records[0];
        self::assertSame(['warning', 'The SPF, DKIM and DMARC of the sender profile {profile} could not be checked; the message is sent.', 'default'], [$level, $message, $context['profile']]);
        self::assertInstanceOf(RuntimeException::class, $context['exception']);
    }

    public function testACampaignAlreadyCheckedIsNotWarnedOf(): void
    {
        $list = $this->newsletter->list('news', false);
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi'));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));

        $dns = new CountingTxtResolver([]);

        $this->deliveryHandler(authentication: $this->authenticationWarning($dns, new RecordingLogger()))(new SendDelivery('d1'));

        self::assertSame([1, 0], [$this->sentCount(), $dns->read]);
    }

    public function testADomainThatReceivesNoMailRefusesTheSubscriptionInTheWorker(): void
    {
        $list = $this->newsletter->list();
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<array-key, mixed>}> */
            public array $records = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
        $resolver = new StaticResolver(['dead-domain.com' => MailDomain::NoRecord, 'null-mx.org' => MailDomain::NullMx, 'xn--bcher-kva.ca' => MailDomain::NoRecord, 'live.net' => MailDomain::Mx]);
        $handler = $this->confirmationHandler($resolver, $logger);

        foreach (['ada@dead-domain.com', 'bob@null-mx.org', 'cy@bücher.ca'] as $address) {
            self::assertSame(SubscribeOutcome::ConfirmationSent, $this->newsletter->subscriptions->subscribe($list, $address, Newsletter::consent()));
            $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), $address);
            self::assertInstanceOf(Subscriber::class, $subscriber);
            $this->newsletter->clock->modify('+1 minute');
            $handler(new SendConfirmation($subscriber->id, $list->id));
            $membership = $this->newsletter->subscribers->membership($subscriber->id, $list->id);
            self::assertInstanceOf(Membership::class, $membership);
            self::assertSame(MembershipStatus::Refused, $membership->status);
            self::assertSame($this->newsletter->clock->now()->getTimestamp(), $membership->changedAt->getTimestamp());
        }

        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertCount(3, $logger->records);
        [$level, $message, $context] = $logger->records[1];
        self::assertSame('notice', $level);
        self::assertStringNotContainsString('@', $message.json_encode($context, \JSON_THROW_ON_ERROR));
        self::assertSame(['subscriber', 'list', 'mail_domain'], array_keys($context));
        self::assertSame([$list->id, 'null_mx'], [$context['list'], $context['mail_domain']]);
        self::assertSame('The confirmation of subscriber {subscriber} to list {list} was not sent: the domain of the address receives no mail ({mail_domain}).', $message);

        foreach (['dee@live.net', 'eve@unknown.org', 'fay@[192.0.2.1]'] as $address) {
            $subscriber = new Subscriber('s-'.substr($address, 0, 3), Site::default(), $address, null, SubscriberStatus::Pending, $this->newsletter->clock->now());
            $this->newsletter->subscribers->save($subscriber);
            $this->newsletter->subscribers->saveMembership(new Membership($subscriber->id, $list->id, MembershipStatus::Pending, $this->newsletter->clock->now()));
            $handler(new SendConfirmation($subscriber->id, $list->id));
        }

        self::assertSame(['dee@live.net', 'eve@unknown.org', 'fay@[192.0.2.1]'], $this->recipients());
        self::assertCount(3, $logger->records);
    }

    public function testAnAddressTheDefaultPolicyDoesNotReadIsSentItsConfirmation(): void
    {
        $list = $this->newsletter->list();
        $subscriber = new Subscriber('s-odd', Site::default(), '"a b"@example.com', null, SubscriberStatus::Pending, $this->newsletter->clock->now());
        $this->newsletter->subscribers->save($subscriber);
        $this->newsletter->subscribers->saveMembership(new Membership($subscriber->id, $list->id, MembershipStatus::Pending, $this->newsletter->clock->now()));

        $this->confirmationHandler(new StaticResolver(otherwise: MailDomain::NoRecord))(new SendConfirmation($subscriber->id, $list->id));

        self::assertCount(1, $this->newsletter->mailer->sent);
    }

    public function testProfiles(): void
    {
        $profile = new SenderProfile('promo', 'a@example.com', rate: 30, domainRates: ['gmail.com' => 10]);
        self::assertSame(10, $profile->rateFor('Gmail.com'));
        self::assertSame(30, $profile->rateFor('example.com'));
        self::assertTrue($profile->window->contains($this->newsletter->clock->now()));
        $profiles = new SenderProfiles([$profile, new SenderProfile('default', 'b@example.com')], 'default');
        self::assertSame('b@example.com', $profiles->get(null)->from);
        self::assertSame($profile, $profiles->get('promo'));
        self::assertSame(['promo', 'default'], $profiles->names());

        foreach ([
            '"Promo" is not a sender profile name.' => static fn (): SenderProfile => new SenderProfile('Promo', 'a@example.com'),
            'The rates and the daily ceiling of the sender profile "p" are positive.' => static fn (): SenderProfile => new SenderProfile('p', 'a@example.com', rate: 0),
            'The default sender profile "x" is not configured.' => static fn (): SenderProfiles => new SenderProfiles([$profile], 'x'),
        ] as $message => $build) {
            try {
                $build();
                self::fail('Expected a refusal.');
            } catch (InvalidNewsletterValue $refused) {
                self::assertSame($message, $refused->getMessage());
            }
        }

        $refused = 0;

        foreach ([['daily' => 0], ['domains' => ['a.com' => 0]]] as $bad) {
            try {
                new SenderProfile('p', 'a@example.com', dailyCap: $bad['daily'] ?? null, domainRates: $bad['domains'] ?? []);
            } catch (InvalidNewsletterValue) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused);

        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIsOrContains('No sender profile "none".');
        $profiles->get('none');
    }

    public function testTheAddressesOfAMessageAreUnderTheBaseAddressOfItsSite(): void
    {
        self::assertSame('https://example.com/newsletter/c/tok.en', $this->newsletter->urls()->to(NewsletterUrls::CLICK, 'tok.en', Site::default()));
        self::assertSame('https://example.com', $this->newsletter->urls()->baseUrl(Site::default()));
    }

    #[TestWith(['shop'])]
    #[TestWith(['blank'])]
    public function testASiteWithoutABaseAddressIsRefusedRatherThanGivenTheHostOfTheRouter(string $site): void
    {
        $this->expectException(SiteWithoutBaseUrl::class);
        $this->expectExceptionMessageIs(\sprintf('The site "%1$s" has no base address for the links of its messages: set phil_newsletter.sites.%1$s.base_url.', $site));

        $this->newsletter->urls()->to(NewsletterUrls::CLICK, 'tok.en', Site::of($site));
    }

    public function testAMessageOfASiteWithoutABaseAddressIsNotSentAndStaysQueued(): void
    {
        $list = $this->newsletter->list('news', false, 'shop');
        $this->subscribe($list, 'ada@example.com');
        $campaign = new Campaign('c1', $list->site, $list->id, 'Hello', 'News');
        $this->newsletter->campaigns->save($campaign);
        $this->campaigns()->sendNow($campaign);
        $this->campaignHandler()(new SendCampaign('c1'));
        $message = $this->newsletter->bus->messages(SendDelivery::class)[0];

        try {
            $this->deliveryHandler()($message);
            self::fail('The message should not be sent.');
        } catch (UnrecoverableExceptionInterface $unrecoverableException) {
            self::assertInstanceOf(SiteWithoutBaseUrl::class, $unrecoverableException);
        }

        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame(['queued' => 1], $this->campaigns()->results('c1')['deliveries']);
    }

    public function testACampaignOfASiteWithoutABaseAddressIsNeitherSentNorScheduled(): void
    {
        $campaign = new Campaign('c1', Site::of('shop'), 'list', 'Hello', 'News');
        $this->newsletter->campaigns->save($campaign);
        $campaigns = $this->campaigns($this->newsletter->urls());
        $refused = 0;

        foreach ([static fn () => $campaigns->sendNow($campaign), fn () => $campaigns->schedule($campaign, $this->newsletter->clock->now())] as $send) {
            try {
                $send();
            } catch (SiteWithoutBaseUrl) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused);
        self::assertSame(CampaignStatus::Draft, $campaign->status);
        self::assertSame([], $this->newsletter->bus->envelopes);
    }

    public function testAScheduledCampaignOfASiteWithoutABaseAddressWaitsAndHoldsBackNoOther(): void
    {
        foreach (['c1' => 'shop', 'c2' => 'default'] as $id => $site) {
            $this->campaigns()->schedule(new Campaign($id, Site::of($site), 'list', 'Hello', 'News'), $this->newsletter->clock->now());
        }

        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<array-key, mixed>}> */
            public array $records = [];

            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };

        self::assertSame(1, $this->campaigns($this->newsletter->urls(), $logger)->startDue());
        self::assertSame(CampaignStatus::Scheduled, $this->newsletter->campaigns->get('c1')?->status);
        self::assertSame(CampaignStatus::Sending, $this->newsletter->campaigns->get('c2')?->status);
        self::assertSame([['error', 'The scheduled campaign {campaign} is not started: {reason}', [
            'campaign' => 'c1',
            'reason' => 'The site "shop" has no base address for the links of its messages: set phil_newsletter.sites.shop.base_url.',
        ]]], $logger->records);
        self::assertSame(0, $this->campaigns($this->newsletter->urls())->startDue());
    }

    private function subscribe(MailingList $list, string $email): Subscriber
    {
        $this->newsletter->subscriptions->subscribe($list, $email, Newsletter::consent());
        $subscriber = $this->newsletter->subscribers->byEmail($list->site, $email);
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    private function token(string $pattern, string $subject): string
    {
        self::assertSame(1, preg_match($pattern, $subject, $match));

        return $match[1] ?? '';
    }

    private function lastDelay(): ?int
    {
        $last = end($this->newsletter->bus->envelopes);

        return false === $last ? null : $last->last(DelayStamp::class)?->getDelay();
    }

    private function campaigns(?NewsletterUrls $urls = null, ?LoggerInterface $logger = null): Campaigns
    {
        return new Campaigns($this->newsletter->campaigns, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->bus, $this->newsletter->clock, $this->newsletter->sendRuns(), new ApprovalPolicy(required: false), urls: $urls, logger: $logger);
    }

    public function testAProfileThatDoesNotSayWhoSendsSendsNoCampaignNorTemplate(): void
    {
        $list = $this->newsletter->list('anonymous', false, profile: 'anonymous');
        $ada = $this->subscribe($list, 'ada@example.com');
        $this->newsletter->campaigns->save(new Campaign('c1', Site::default(), $list->id, 'Hello', 'Hi'));
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));

        try {
            $this->deliveryHandler()(new SendDelivery('d1'));
            self::fail('The message was sent.');
        } catch (SenderNotIdentified $senderNotIdentified) {
            self::assertSame('The sender profile "anonymous" does not say who sends: set phil_newsletter.profiles.anonymous.identity, with its name, mailing_address and contact.', $senderNotIdentified->getMessage());
        }

        self::assertSame([], $this->newsletter->mailer->sent);
        self::assertSame(DeliveryStatus::Queued, $this->newsletter->deliveries->get('d1')?->status, 'It leaves once the profile is identified.');
    }

    public function testAProfileThatDoesNotSayWhoSendsAsksForNoConfirmation(): void
    {
        $list = $this->newsletter->list('anonymous', profile: 'anonymous');
        $this->newsletter->subscriptions->subscribe($list, 'ada@example.com', Newsletter::consent());
        $ada = $this->newsletter->subscribers->byEmail(Site::default(), 'ada@example.com');
        self::assertInstanceOf(Subscriber::class, $ada);

        try {
            $this->confirmationHandler()(new SendConfirmation($ada->id, $list->id));
            self::fail('The confirmation was sent.');
        } catch (SenderNotIdentified) {
            self::assertSame([], $this->newsletter->mailer->sent);
        }

        $membership = $this->newsletter->subscribers->membership($ada->id, $list->id);
        self::assertSame(MembershipStatus::Pending, $membership?->status);
        self::assertNull($membership->confirmationSentAt);
    }

    private function campaignHandler(): SendCampaignHandler
    {
        return new SendCampaignHandler($this->newsletter->campaigns, $this->newsletter->deliveries, new ListRecipients($this->newsletter->subscribers), $this->newsletter->bus, $this->newsletter->clock, $this->newsletter->sendRuns(), false);
    }

    private function profiles(): SenderProfiles
    {
        return new SenderProfiles([
            new SenderProfile('default', 'news@example.com', 'Example', identity: Newsletter::identity()),
            new SenderProfile('promo', 'promo@example.com', '', 'reply@example.com', 'promotions', unsubscribeMailbox: 'leave@example.com', identity: Newsletter::identity()),
            new SenderProfile('office', 'office@example.com', window: SendWindow::of([1, 2, 3, 4, 5], '09:00', '17:00'), identity: Newsletter::identity()),
            new SenderProfile('anonymous', 'anonymous@example.com'),
            new SenderProfile('signed', 'news@example.com', dkimSelectors: ['s1'], identity: Newsletter::identity()),
        ], 'default');
    }

    private function composer(): MessageComposer
    {
        return new MessageComposer(new Verp('bounces', 'example.com'), 'a-verp-key-of-sixteen-bytes');
    }

    private function authenticationWarning(TxtResolver $dns, LoggerInterface $logger): AuthenticationWarning
    {
        return new AuthenticationWarning(new MailAuthCheck($dns), new RateLimiterFactory(['id' => 'authentication', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 day'], new InMemoryStorage()), $logger);
    }

    private function deliveryHandler(?DeliveryRepository $deliveries = null, ?AuthenticationWarning $authentication = null): SendDeliveryHandler
    {
        return new SendDeliveryHandler(
            $deliveries ?? $this->newsletter->deliveries,
            $this->newsletter->subscribers,
            $this->newsletter->campaigns,
            $this->newsletter->lists,
            $this->newsletter->templates,
            $this->newsletter->suppressions,
            $this->profiles(),
            $this->throttle,
            $this->newsletter->renderer(),
            $this->composer(),
            new ClickTracker($this->newsletter->links, $this->newsletter->campaigns, $this->newsletter->deliveries, $this->newsletter->engagement, $this->newsletter->events, $this->newsletter->clock),
            $this->newsletter->links,
            $this->newsletter->urls(),
            $this->newsletter->mailer,
            $this->newsletter->bus,
            $this->newsletter->clock,
            authentication: $authentication,
        );
    }

    /**
     * @return list<string> the first recipient of each message sent, in order
     */
    private function recipients(): array
    {
        $recipients = [];

        foreach ($this->newsletter->mailer->sent as $email) {
            $recipients[] = $email->getTo()[0]->getAddress();
        }

        return $recipients;
    }

    private function confirmationHandler(?MailDomainResolver $resolver = null, ?AbstractLogger $logger = null, ?LockFactory $locks = null, ?AuthenticationWarning $authentication = null, int $linkLifetime = SendConfirmationHandler::LIFETIME): SendConfirmationHandler
    {
        return new SendConfirmationHandler(
            $this->newsletter->subscribers,
            $this->newsletter->lists,
            $this->newsletter->templates,
            $this->profiles(),
            $this->newsletter->links,
            $this->newsletter->urls(),
            $this->newsletter->renderer(),
            $this->composer(),
            $this->newsletter->twig(),
            $this->newsletter->mailer,
            $this->newsletter->clock,
            $resolver,
            $logger,
            $locks,
            $authentication,
            $linkLifetime,
        );
    }

    /**
     * @phpstan-impure
     */
    /**
     * @return list<string>
     */
    private function messageIds(): array
    {
        return array_map(static fn (Email $email): string => $email->getHeaders()->get('Message-ID')?->getBodyAsString() ?? '', $this->newsletter->mailer->sent);
    }

    private function sentCount(): int
    {
        return \count($this->newsletter->mailer->sent);
    }
}
