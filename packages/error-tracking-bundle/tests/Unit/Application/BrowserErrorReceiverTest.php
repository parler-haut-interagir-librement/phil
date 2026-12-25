<?php

declare(strict_types=1);

namespace Phil\ErrorTrackingBundle\Tests\Unit\Application;

use Phil\ErrorTracking\CaptureContext;
use Phil\ErrorTracking\Contract\CaptureThrottle;
use Phil\ErrorTracking\ErrorGroup;
use Phil\ErrorTracking\ErrorTracker;
use Phil\ErrorTracking\Occurrence;
use Phil\ErrorTracking\Scrubber;
use Phil\ErrorTracking\Severity;
use Phil\ErrorTracking\Source;
use Phil\ErrorTrackingBundle\Application\BrowserAlerts;
use Phil\ErrorTrackingBundle\Application\BrowserErrorParser;
use Phil\ErrorTrackingBundle\Application\BrowserErrorReceiver;
use Phil\ErrorTrackingBundle\Application\Receipt;
use Phil\ErrorTrackingBundle\Application\SafeCapture;
use Phil\ErrorTrackingBundle\Infrastructure\Notifier\ChatterAlerter;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\CountingThrottle;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\ListedThrottle;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\MemoryStore;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\RecordingAlerter;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\RecordingChatter;
use Phil\ErrorTrackingBundle\Tests\Unit\Fixture\Tracking;
use Phil\IpAnonymizer\Truncation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(BrowserErrorReceiver::class)]
#[CoversClass(BrowserAlerts::class)]
#[CoversClass(Receipt::class)]
final class BrowserErrorReceiverTest extends TestCase
{
    private const string BODY = '{"type":"TypeError","message":"x of jane@example.com is undefined","url":"https://example.com/cart?coupon=SECRET","stack":"    at f (https://example.com/a.js:1:2)"}';

    private Tracking $tracking;

    protected function setUp(): void
    {
        $this->tracking = new Tracking();
    }

    public function testAReportBecomesAScrubbedEvent(): void
    {
        self::assertSame(Receipt::Accepted, $this->receiver()->receive('application/json; charset=utf-8', self::BODY, 'https://example.com', 'https://example.com', null, '192.0.2.123', 'Firefox/140'));

        $event = $this->tracking->store->onlyEvent();
        self::assertSame(Source::Browser, $event->source);
        self::assertSame(Severity::Error, $event->severity);
        self::assertSame('TypeError: x of [email] is undefined', $event->title());
        self::assertSame('https://example.com/a.js', $event->exceptions[0]->frames[0]->file);
        self::assertSame('GET', $event->request?->method);
        self::assertSame('https://example.com/cart', $event->request->url, 'the query of the page is never kept');
        self::assertNull($event->request->route);
        self::assertSame(['user-agent' => 'Firefox/140'], $event->request->headers);
        self::assertSame('192.0.2.0', $event->request->clientAddress);
        self::assertSame('1.0.0', $event->release);
    }

    public function testWithoutUserAgent(): void
    {
        self::assertSame(Receipt::Accepted, $this->receiver()->receive(' TEXT/PLAIN ; charset=utf-8', self::BODY, 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame([], $this->tracking->store->onlyEvent()->request?->headers);
        self::assertNull($this->tracking->store->onlyEvent()->request->clientAddress);
    }

    #[TestWith(['application/xml'])]
    #[TestWith([''])]
    #[TestWith(['application/jsonx'])]
    public function testAnotherMediaTypeIsRefused(string $type): void
    {
        self::assertSame(Receipt::UnsupportedType, $this->receiver()->receive($type, self::BODY, 'https://example.com', 'https://example.com', null, null, null));
    }

    public function testATooLargeBodyIsRefused(): void
    {
        $receiver = $this->receiver(maxBytes: \strlen(self::BODY));

        self::assertSame(\strlen(self::BODY), $receiver->maxBytes());
        self::assertSame(Receipt::Accepted, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame(Receipt::TooLarge, $receiver->receive('application/json', self::BODY.' ', 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame(16_384, BrowserErrorReceiver::DEFAULT_MAX_BYTES);
        self::assertSame(16_384, $this->receiver()->maxBytes());
    }

    public function testTheOriginIsChecked(): void
    {
        self::assertSame(Receipt::Forbidden, $this->receiver()->receive('application/json', self::BODY, null, 'https://example.com', null, null, null));
        self::assertSame(Receipt::Forbidden, $this->receiver()->receive('application/json', self::BODY, 'https://evil.example', 'https://example.com', null, null, null));
        self::assertSame(Receipt::Accepted, $this->receiver()->receive('application/json', self::BODY, 'HTTPS://EXAMPLE.COM', 'https://Example.com', null, null, null));

        $receiver = $this->receiver(origins: ['https://www.example.com']);
        self::assertSame(Receipt::Forbidden, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame(Receipt::Accepted, $receiver->receive('application/json', self::BODY, 'https://www.example.com', 'https://example.com', null, null, null));
    }

    public function testTheTokenIsChecked(): void
    {
        $receiver = $this->receiver(token: 's3cret');

        self::assertSame(Receipt::Forbidden, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame(Receipt::Forbidden, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', 'wrong', null, null));
        self::assertSame(Receipt::Accepted, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', 's3cret', null, null));
        self::assertSame(Receipt::Accepted, $this->receiver()->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', 'anything', null, null));
    }

    public function testTheClientIsThrottledByADigest(): void
    {
        $throttle = new ListedThrottle([hash_hmac('sha256', '192.0.2.9', hash_hkdf('sha256', 'secret', 32, 'phil_error_tracking.browser_throttle')), hash_hmac('sha256', '', hash_hkdf('sha256', 'secret', 32, 'phil_error_tracking.browser_throttle'))]);
        $receiver = $this->receiver(throttle: $throttle);

        self::assertSame(Receipt::TooManyRequests, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, '192.0.2.9', null));
        self::assertSame(Receipt::TooManyRequests, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame(Receipt::Accepted, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, '192.0.2.10', null));
    }

    #[TestWith(['2001:db8:0:1:2:3:4:5', '2001:db8:0:1:ffff::9', true])]
    #[TestWith(['2001:db8:0:2::1', '2001:db8:0:3::1', false])]
    #[TestWith(['192.0.2.9', '192.0.2.10', false])]
    #[TestWith(['unix:a', 'unix:b', false])]
    public function testTheAddressesOfOneMachineShareACount(string $first, string $second, bool $shared): void
    {
        $throttle = new CountingThrottle();
        $receiver = $this->receiver(throttle: $throttle);

        foreach ([$first, $second] as $address) {
            self::assertSame(Receipt::Accepted, $receiver->receive('application/json', self::BODY, 'https://example.com', 'https://example.com', null, $address, null));
        }

        self::assertCount($shared ? 1 : 2, $throttle->asked);
    }

    public function testTheNewGroupsOfTheBrowsersAlertUpToABound(): void
    {
        $alerter = new RecordingAlerter();
        $throttle = new CountingThrottle(2);
        $alerts = new BrowserAlerts($alerter, $throttle);
        $this->tracking = new Tracking(alerter: $alerts);
        $receiver = $this->receiver(alerts: $alerts);

        foreach (['one', 'two', 'three'] as $message) {
            self::assertSame(Receipt::Accepted, $receiver->receive('application/json', (string) json_encode(['message' => $message, 'url' => 'https://example.com/']), 'https://example.com', 'https://example.com', null, null, null));
        }

        self::assertCount(3, $this->tracking->store->groups, 'every report is kept');
        self::assertSame([Occurrence::First, Occurrence::First], array_column($alerter->alerts, 1));
        self::assertSame(['new_groups' => 3], $throttle->asked);
    }

    public function testTheOtherAlertsAreNotBounded(): void
    {
        $alerter = new RecordingAlerter();
        $alerts = new BrowserAlerts($alerter, new CountingThrottle(0));
        $group = ErrorGroup::first(str_repeat('a', 64), $this->tracking->factory->fromMessage('E', 'm', [], new CaptureContext()));

        $alerts->alert($group, Occurrence::First);
        $alerts->bounded(static fn () => $alerts->alert($group, Occurrence::Regression));
        $alerts->bounded(static fn () => $alerts->alert($group, Occurrence::First));

        self::assertSame([[$group, Occurrence::First], [$group, Occurrence::Regression]], $alerter->alerts);
    }

    public function testTheBoundIsLiftedAfterAFailedCapture(): void
    {
        $alerter = new RecordingAlerter();
        $alerts = new BrowserAlerts($alerter, new CountingThrottle(0));

        try {
            $alerts->bounded(static fn (): never => throw new RuntimeException('Down'));
            self::fail('The failure was swallowed.');
        } catch (RuntimeException) {
            $alerts->alert(ErrorGroup::first(str_repeat('a', 64), $this->tracking->factory->fromMessage('E', 'm', [], new CaptureContext())), Occurrence::First);
        }

        self::assertCount(1, $alerter->alerts);
    }

    public function testATokenOfThePageNeverReachesTheChat(): void
    {
        $chatter = new RecordingChatter();
        $store = new MemoryStore();
        $factory = $this->tracking->factory;
        $capture = new SafeCapture(new ErrorTracker($factory, $store, new Scrubber([], ['/invitation/']), alerter: new ChatterAlerter($chatter)));
        $receiver = new BrowserErrorReceiver(new BrowserErrorParser(), $factory, $capture, new Truncation(), 'secret');

        foreach (['SECRET1', 'SECRET2'] as $token) {
            $page = 'https://example.com/invitation/'.$token;
            $receiver->receive('application/json', (string) json_encode(['message' => 'x', 'url' => $page, 'stack' => \sprintf('    at f (%s:12:3)', $page)]), 'https://example.com', 'https://example.com', null, null, null);
        }

        self::assertCount(1, $store->groups);
        self::assertCount(1, $chatter->messages);
        self::assertStringContainsString('In f (https://example.com/invitation/[Filtered]:12)', $chatter->messages[0]->getSubject());
    }

    public function testAMalformedReportIsRefused(): void
    {
        self::assertSame(Receipt::Malformed, $this->receiver()->receive('application/json', '{"message":"m"}', 'https://example.com', 'https://example.com', null, null, null));
        self::assertSame([], $this->tracking->store->groups);
    }

    public function testTheStatuses(): void
    {
        self::assertSame([204, 400, 403, 413, 415, 429], array_map(static fn (Receipt $receipt): int => $receipt->value, Receipt::cases()));
    }

    /**
     * @param list<string> $origins
     */
    private function receiver(int $maxBytes = BrowserErrorReceiver::DEFAULT_MAX_BYTES, array $origins = [], ?string $token = null, ?CaptureThrottle $throttle = null, ?BrowserAlerts $alerts = null): BrowserErrorReceiver
    {
        return new BrowserErrorReceiver(new BrowserErrorParser(), $this->tracking->factory, $this->tracking->capture, new Truncation(), 'secret', $maxBytes, $origins, $token, $throttle, $alerts);
    }
}
