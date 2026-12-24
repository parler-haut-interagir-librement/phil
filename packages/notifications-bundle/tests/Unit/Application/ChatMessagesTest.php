<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Application;

use Phil\NotificationsBundle\Application\ChatMessages;
use Phil\NotificationsBundle\Application\OutgoingNotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;

#[CoversClass(ChatMessages::class)]
final class ChatMessagesTest extends TestCase
{
    private const string ZERO_WIDTH = "\u{200B}";

    public function testDiscordIsToldToCallNoOneAndTheTextIsKept(): void
    {
        $message = new ChatMessages()->of($this->notification('@everyone', 'See <@17>'), 'discord');

        self::assertSame("@everyone\n\nSee <@17>", $message->getSubject());
        self::assertSame(['allowed_mentions' => ['parse' => []]], $message->getOptions()?->toArray());
    }

    public function testSlackGetsPlainTextBlocksAndAnEscapedFallback(): void
    {
        $message = new ChatMessages()->of($this->notification('Q&A *now*', 'See <!channel>'), 'slack');

        self::assertSame("Q&amp;A *now*\n\nSee &lt;!channel&gt;", $message->getSubject());
        self::assertSame(['blocks' => [
            ['type' => 'section', 'text' => ['type' => 'plain_text', 'text' => 'Q&A *now*', 'emoji' => true]],
            ['type' => 'section', 'text' => ['type' => 'plain_text', 'text' => 'See <!channel>', 'emoji' => true]],
        ]], $message->getOptions()?->toArray());
    }

    public function testATitleWithoutBodyIsASingleBlock(): void
    {
        $options = new ChatMessages()->of($this->notification('A release', ''), 'slack')->getOptions();

        self::assertInstanceOf(SlackOptions::class, $options);
        $blocks = $options->toArray()['blocks'] ?? null;
        self::assertIsArray($blocks);
        self::assertCount(1, $blocks);
    }

    public function testTheServiceOfATransportIsConfigured(): void
    {
        $chats = new ChatMessages(['team' => 'slack', 'slack' => 'other']);

        self::assertInstanceOf(SlackOptions::class, $chats->of($this->notification('A', 'B'), 'team')->getOptions());
        self::assertNull($chats->of($this->notification('A', 'B'), 'slack')->getOptions());
        self::assertNull($chats->of($this->notification('A', 'B'), 'mattermost')->getOptions());
        self::assertNull($chats->of($this->notification('A', 'B'), null)->getOptions());
    }

    #[DataProvider('provideMentions')]
    public function testElsewhereAMentionIsBrokenUp(string $text, string $expected): void
    {
        $notification = $this->notification($text, $text);
        $message = new ChatMessages()->of($notification, 'mattermost');

        self::assertSame($expected."\n\n".$expected, $message->getSubject());
        // A bridge that writes blocks of its own reads them there.
        self::assertSame($expected, $message->getNotification()?->getSubject());
        self::assertSame($expected, $message->getNotification()->getContent());
        self::assertSame($text, $notification->getSubject());
        self::assertSame($text, $notification->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMentions(): iterable
    {
        $z = self::ZERO_WIDTH;

        yield 'everyone' => ['@everyone', '@'.$z.'everyone'];
        yield 'within a word' => ['a@Here', 'a@'.$z.'Here'];
        yield 'a member' => ['hello @ada', 'hello @'.$z.'ada'];
        yield 'after an accent, an address' => ['zoé@b.ca', 'zoé@b.ca'];
        yield 'an address' => ['a@b.ca', 'a@b.ca'];
        yield 'all, not a word that starts with it' => ['x@all x@allo.ca', 'x@'.$z.'all x@allo.ca'];
        yield 'a tag of Slack or Google Chat' => ['<!channel> <users/all>', '<'.$z.'!channel> <'.$z.'users/all>'];
        yield 'a text that is no UTF-8' => ["\xff a@b <c", "\xff a@".$z.'b <'.$z.'c'];
    }

    private function notification(string $title, string $body): OutgoingNotification
    {
        return new OutgoingNotification($title, ['chat'])->content($body);
    }
}
