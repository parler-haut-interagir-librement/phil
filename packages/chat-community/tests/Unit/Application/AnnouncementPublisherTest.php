<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Tests\Unit\Application;

use Phil\ChatCommunity\Application\AnnouncementPublisher;
use Phil\ChatCommunity\Domain\Announcement\AllowedMentions;
use Phil\ChatCommunity\Domain\Announcement\Announcement;
use Phil\ChatCommunity\Infrastructure\Discord\DiscordAnnouncementOptions;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Notifier\Bridge\Discord\DiscordTransport;
use Symfony\Component\Notifier\Chatter;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Message\MessageInterface;
use Symfony\Component\Notifier\Message\SentMessage;
use Symfony\Component\Notifier\Transport\Transports;

/**
 * Through the real Discord transport of symfony/notifier: what Discord receives is what decides who is notified.
 */
#[CoversClass(AnnouncementPublisher::class)]
final class AnnouncementPublisherTest extends TestCase
{
    public function testAQuotedEveryoneReachesDiscordWithoutNotifyingTheServer(): void
    {
        $response = $this->publish(new Announcement('Quote: "@everyone come"'));

        self::assertSame(['allowed_mentions' => ['parse' => []], 'content' => 'Quote: "@everyone come"'], $this->body($response));
    }

    public function testOnlyTheRoleTheOrganiserChoseIsNotified(): void
    {
        $response = $this->publish(new Announcement('<@&123> tables are open', AllowedMentions::only(['123']), true));

        self::assertSame(['allowed_mentions' => ['parse' => [], 'roles' => ['123']], 'flags' => 4096, 'content' => '<@&123> tables are open'], $this->body($response));
    }

    public function testTheTransportIsChosenByName(): void
    {
        $response = new MockResponse('', ['http_code' => 204]);
        $transport = new DiscordTransport('token', '999', new MockHttpClient($response));
        $unused = new DiscordTransport('other', '888', new MockHttpClient(static fn (): never => self::fail('The other transport is not used.')));

        new AnnouncementPublisher(new Chatter(new Transports(['other' => $unused, 'community' => $transport])), new DiscordAnnouncementOptions(), 'community')
            ->publish(new Announcement('Hello'));

        self::assertStringContainsString('/webhooks/999/token', $response->getRequestUrl());
    }

    public function testTheMessageCarriesTheDefaultTransportWhenNoneIsNamed(): void
    {
        $chatter = new class implements ChatterInterface {
            public ?ChatMessage $sent = null;

            public function __toString(): string
            {
                return 'recording';
            }

            public function supports(MessageInterface $message): bool
            {
                return true;
            }

            public function send(MessageInterface $message): ?SentMessage
            {
                Assert::assertInstanceOf(ChatMessage::class, $message);
                $this->sent = $message;

                return null;
            }
        };

        new AnnouncementPublisher($chatter, new DiscordAnnouncementOptions())->publish(new Announcement('Hello'));

        self::assertNull($chatter->sent?->getTransport());
        self::assertSame('Hello', $chatter->sent?->getSubject());
    }

    /**
     * @return array<mixed>
     */
    private function body(MockResponse $response): array
    {
        $json = $response->getRequestOptions()['body'];
        self::assertIsString($json);
        $body = json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }

    private function publish(Announcement $announcement): MockResponse
    {
        $response = new MockResponse('', ['http_code' => 204]);
        $chatter = new Chatter(new DiscordTransport('token', '999', new MockHttpClient($response)));

        new AnnouncementPublisher($chatter, new DiscordAnnouncementOptions())->publish($announcement);

        return $response;
    }
}
