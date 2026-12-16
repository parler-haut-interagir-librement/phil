<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Infrastructure;

use Phil\NotificationsBundle\Application\RemoteNotification;
use Phil\NotificationsBundle\Infrastructure\Remote\RemoteNotificationController;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Processed;
use Phil\NotificationsBundle\Tests\Unit\Fixture\RecordingReceiver;
use Phil\StandardWebhooks\Ed25519SecretKey;
use Phil\StandardWebhooks\HmacSecret;
use Phil\StandardWebhooks\Signer;
use Phil\StandardWebhooks\VerifiedWebhook;
use Phil\StandardWebhooks\WebhookId;
use Phil\StandardWebhooks\WebhookTimestamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RemoteNotificationController::class)]
final class RemoteControllerTest extends TestCase
{
    private RecordingReceiver $receiver;

    private Processed $processed;

    private Ed25519SecretKey $events;

    private HmacSecret $shop;

    protected function setUp(): void
    {
        $this->receiver = new RecordingReceiver();
        $this->processed = new Processed();
        $this->events = Ed25519SecretKey::generate();
        $this->shop = HmacSecret::generate();
    }

    public function testANotificationOfATrustedOriginIsReceivedOnce(): void
    {
        $controller = $this->controller(true);
        $response = $controller($this->webhook('msg_1', $this->body()));

        self::assertSame(204, $response->getStatusCode());
        self::assertCount(1, $this->receiver->received);
        self::assertSame(['42'], $this->receiver->received[0]->recipients);
        self::assertSame(['msg_1' => '2026-11-08 12:00:00'], $this->processed->claims);

        self::assertSame(204, $controller($this->webhook('msg_1', $this->body()))->getStatusCode());
        self::assertCount(1, $this->receiver->received);
    }

    public function testWithoutAProcessedRepositoryEveryDeliveryIsReceived(): void
    {
        $controller = $this->controller();
        $controller($this->webhook('msg_1', $this->body()));
        $controller($this->webhook('msg_1', $this->body()));

        self::assertCount(2, $this->receiver->received);
    }

    public function testWhatThisSiteCannotTakeIsRefused(): void
    {
        foreach ([
            'This endpoint takes "notification.created" deliveries only.' => $this->body(type: 'invoice.paid'),
            'A remote notification names from 1 to 1000 recipients in a list.' => $this->body(['recipients' => []]),
            'The origin "news" is not trusted.' => $this->body(['origin' => 'news']),
            'The notification type "unknown" is not declared under "phil_notifications.types".' => $this->body(['notification' => 'unknown']),
        ] as $reason => $body) {
            $response = $this->controller(true)($this->webhook('msg_'.hash('sha256', $reason), $body));

            self::assertSame(422, $response->getStatusCode(), $reason);
            self::assertSame(['error' => $reason], json_decode((string) $response->getContent(), true));
        }

        self::assertSame([], $this->receiver->received);
        self::assertCount(1, $this->processed->claims, 'only the delivery refused for its type was claimed');
    }

    /**
     * Every sender's key verifies with the bundle: the key of `shop` must not speak for `events`, nor a delivery that
     * kept no signature for anyone.
     */
    public function testAnOriginIsTakenOnlyUnderItsOwnKeys(): void
    {
        $controller = $this->controller(true);

        $response = $controller($this->webhook('msg_1', $this->body(), $this->shop));
        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['error' => 'The origin "events" did not sign this delivery.'], json_decode((string) $response->getContent(), true));

        $unsigned = new VerifiedWebhook(WebhookId::fromString('msg_2'), WebhookTimestamp::fromHeader('1762603200'), $this->body());
        self::assertSame(422, $controller($unsigned)->getStatusCode());
        self::assertSame([], $this->receiver->received);
        self::assertSame([], $this->processed->claims);
    }

    public function testEachOriginIsTakenUnderItsOwnKey(): void
    {
        self::assertSame(204, $this->controller()($this->webhook('msg_1', $this->body(['origin' => 'shop']), $this->shop))->getStatusCode());
        self::assertSame(204, $this->controller()($this->webhook('msg_2', $this->body()))->getStatusCode());
        self::assertSame(['shop', 'events'], array_map(static fn (RemoteNotification $notification): string => $notification->origin, $this->receiver->received));
    }

    public function testNoOriginIsTrustedByDefault(): void
    {
        self::assertSame(422, new RemoteNotificationController($this->receiver, new MockClock())($this->webhook('msg_1', $this->body()))->getStatusCode());
    }

    public function testABodyThatIsNoEnvelopeIsABadRequest(): void
    {
        $response = $this->controller()($this->webhook('msg_1', '[1]'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['error' => 'The webhook body is a JSON object.'], json_decode((string) $response->getContent(), true));
    }

    private function controller(bool $claims = false): RemoteNotificationController
    {
        $origins = ['events' => ['whsec_'.base64_encode(random_bytes(32)), $this->events->publicKey()->toString()], 'shop' => [$this->shop->toString()]];

        return new RemoteNotificationController($this->receiver, new MockClock('2026-11-08 12:00:00 UTC'), $origins, $claims ? $this->processed : null);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function body(array $data = [], string $type = 'notification.created'): string
    {
        return json_encode(['type' => $type, 'data' => [...['origin' => 'events', 'notification' => 'comment.replied', 'recipients' => ['42']], ...$data]], \JSON_THROW_ON_ERROR);
    }

    /**
     * A delivery as the bundle hands it over: signed by one of the keys it trusts, the key of `events` by default.
     */
    private function webhook(string $id, string $body, Ed25519SecretKey|HmacSecret|null $key = null): VerifiedWebhook
    {
        $headers = new Signer()->sign(WebhookId::fromString($id), WebhookTimestamp::fromHeader('1762603200'), $body, $key ?? $this->events);

        return new VerifiedWebhook($headers->id, $headers->timestamp, $body, $headers->signatures);
    }
}
