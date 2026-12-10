<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\NotificationsBundle\Application\RenderedNotification;
use Phil\NotificationsBundle\Domain\Exception\InvalidNotification;
use Phil\NotificationsBundle\Domain\Model\Notification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RenderedNotification::class)]
final class RenderedNotificationTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function unsubscribeLinks(): iterable
    {
        yield 'a path and a token' => ['https://shop.example/cart/unsubscribe/Ab-9_xYz'];
        yield 'a query' => ['https://shop.example/u?token=a%2Cb&list=7'];
        yield 'a port' => ['https://shop.example:8443/u/1'];
        yield 'an IPv6 host' => ['https://[2001:db8::1]/u/1'];
        yield 'a host alone' => ['https://shop.example'];
        yield 'a fragment' => ["https://shop.example/u/1#!@\$&'()*+;=~"];
    }

    #[DataProvider('unsubscribeLinks')]
    public function testAnHttpsUnsubscribeLinkIsKept(string $link): void
    {
        self::assertSame($link, $this->rendered($link)->unsubscribeUrl);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLinks(): iterable
    {
        yield 'plain HTTP' => ['http://shop.example/u/1'];
        yield 'a mailto' => ['mailto:unsubscribe@shop.example'];
        yield 'a relative path' => ['/u/1'];
        yield 'a comma' => ['https://shop.example/u/1,2'];
        yield 'a space' => ['https://shop.example/u/1 2'];
        yield 'a line break' => ["https://shop.example/u/1\r\nBcc: eve@example.test"];
        yield 'a trailing line break' => ["https://shop.example/u/1\n"];
        yield 'an angle bracket' => ['https://shop.example/u/1>'];
        yield 'no host' => ['https:///u/1'];
        yield 'a prefix' => [' https://shop.example/u/1'];
        yield 'uppercase scheme' => ['HTTPS://shop.example/u/1'];
    }

    #[DataProvider('refusedLinks')]
    public function testAnUnsubscribeLinkThatIsNotOneHttpsUriIsRefused(string $link): void
    {
        $this->expectException(InvalidNotification::class);
        $this->expectExceptionMessageIs('The unsubscribe link of a notification is an HTTPS URI without a comma, a space or a control character.');

        $this->rendered($link);
    }

    public function testTheToastNeverCarriesTheUnsubscribeLink(): void
    {
        $toast = $this->rendered('https://shop.example/u/secret')->toArray();

        self::assertSame(['id' => 'n1', 'type' => 'cart.reminder', 'title' => 'Your cart', 'body' => 'Still there', 'url' => null, 'count' => 1], $toast);
    }

    public function testWithoutAnUnsubscribeLinkThereIsNone(): void
    {
        self::assertNull(new RenderedNotification($this->notification(), 'Your cart', 'Still there')->unsubscribeUrl);
    }

    private function rendered(string $link): RenderedNotification
    {
        return new RenderedNotification($this->notification(), 'Your cart', 'Still there', unsubscribeUrl: $link);
    }

    private function notification(): Notification
    {
        return new Notification('n1', 'cart.reminder', '42', null, new DateTimeImmutable('2026-12-10 10:00 UTC'));
    }
}
