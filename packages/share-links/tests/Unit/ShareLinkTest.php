<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use DateTimeImmutable;
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinks\ShareLinkStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareLink::class)]
#[CoversClass(InvalidShareLink::class)]
final class ShareLinkTest extends TestCase
{
    public function testItKeepsWhatItWasGiven(): void
    {
        $resource = new SharedResource('document', '42');
        $link = new ShareLink('l1', 'Press', $resource, true, 'hash', 'owner', self::at('09:00'), self::at('18:00'), 'password-hash', 3, self::at('10:00'), self::at('11:00'), 'admin');

        self::assertSame('l1', $link->id);
        self::assertSame('Press', $link->label);
        self::assertSame($resource, $link->resource);
        self::assertTrue($link->includesDescendants);
        self::assertSame('hash', $link->tokenHash);
        self::assertSame('owner', $link->createdBy);
        self::assertEquals(self::at('09:00'), $link->createdAt);
        self::assertEquals(self::at('18:00'), $link->expiresAt);
        self::assertSame('password-hash', $link->passwordHash);
        self::assertSame(3, $link->alertThreshold);
        self::assertEquals(self::at('10:00'), $link->alertedAt);
        self::assertEquals(self::at('11:00'), $link->revokedAt);
        self::assertSame('admin', $link->revokedBy);
        self::assertTrue($link->requiresPassword());
    }

    public function testALinkWithoutPasswordAsksForNone(): void
    {
        $link = $this->link(self::at('18:00'));

        self::assertNull($link->passwordHash);
        self::assertFalse($link->requiresPassword());
        self::assertNull($link->alertThreshold);
        self::assertNull($link->alertedAt);
        self::assertNull($link->revokedAt);
        self::assertNull($link->revokedBy);
    }

    public function testItExpiresAtItsExpiry(): void
    {
        $link = $this->link(self::at('18:00'));

        self::assertSame(ShareLinkStatus::Active, $link->status(self::at('17:59')));
        self::assertSame(ShareLinkStatus::Expired, $link->status(self::at('18:00')));
    }

    public function testALinkWithoutExpiryStaysActive(): void
    {
        self::assertSame(ShareLinkStatus::Active, $this->link(null)->status(new DateTimeImmutable('2099-01-01T00:00:00Z')));
    }

    public function testRevokedWinsOverExpiredFromTheMomentOfTheRevocation(): void
    {
        $link = $this->link(self::at('18:00'))->revoked('owner', self::at('12:00'));

        self::assertSame(ShareLinkStatus::Active, $link->status(self::at('11:59')));
        self::assertSame(ShareLinkStatus::Revoked, $link->status(self::at('12:00')));
        self::assertSame(ShareLinkStatus::Revoked, $link->status(self::at('19:00')));
        self::assertSame('owner', $link->revokedBy);
    }

    public function testTheChangedCopiesKeepEveryOtherField(): void
    {
        $original = new ShareLink('l1', 'Press', new SharedResource('document', '42'), true, 'hash', 'owner', self::at('09:00'), self::at('18:00'), 'password-hash', 3);

        $alerted = $original->alerted(self::at('10:00'));
        $revoked = $alerted->revoked('admin', self::at('11:00'));

        self::assertEquals(self::at('10:00'), $alerted->alertedAt);
        self::assertNull($alerted->revokedAt);
        self::assertEquals(
            new ShareLink('l1', 'Press', new SharedResource('document', '42'), true, 'hash', 'owner', self::at('09:00'), self::at('18:00'), 'password-hash', 3, self::at('10:00'), self::at('11:00'), 'admin'),
            $revoked,
        );
        self::assertNull($original->alertedAt);
    }

    public function testARenewedHashChangesNothingElse(): void
    {
        $resource = new SharedResource('document', '42');
        $link = new ShareLink('l1', 'Press', $resource, true, 'hash', 'owner', self::at('09:00'), self::at('18:00'), 'old', 3, self::at('10:00'), self::at('11:00'), 'admin');

        self::assertEquals(
            new ShareLink('l1', 'Press', $resource, true, 'hash', 'owner', self::at('09:00'), self::at('18:00'), 'new', 3, self::at('10:00'), self::at('11:00'), 'admin'),
            $link->withPasswordHash('new'),
        );
    }

    public function testTheLongestIdAndLabelAreAccepted(): void
    {
        $link = new ShareLink(str_repeat('i', 255), str_repeat('é', 200), new SharedResource('document', '42'), false, 'hash', 'owner', self::at('09:00'), null, alertThreshold: 1);

        self::assertSame(255, \strlen($link->id));
        self::assertSame(str_repeat('é', 200), $link->label);
        self::assertSame(1, $link->alertThreshold);
    }

    /**
     * @return iterable<string, array{string, string, ?int, ?DateTimeImmutable, string}>
     */
    public static function invalidLinks(): iterable
    {
        yield 'empty id' => ['', 'Press', null, null, 'a link id holds 1 to 255 printable characters'];
        yield 'id too long' => [str_repeat('i', 256), 'Press', null, null, 'a link id holds 1 to 255 printable characters'];
        yield 'id not UTF-8' => ["l\xC3\x28", 'Press', null, null, 'a link id holds 1 to 255 printable characters'];
        yield 'id with a control character' => ["l\n1", 'Press', null, null, 'a link id holds 1 to 255 printable characters'];
        yield 'empty label' => ['l1', '', null, null, 'a label holds 1 to 200 printable characters, without spaces around them'];
        yield 'blank label' => ['l1', '   ', null, null, 'a label holds 1 to 200 printable characters, without spaces around them'];
        yield 'label with spaces around' => ['l1', ' Press', null, null, 'a label holds 1 to 200 printable characters, without spaces around them'];
        yield 'label too long' => ['l1', str_repeat('a', 201), null, null, 'a label holds 1 to 200 printable characters, without spaces around them'];
        yield 'label with a tab' => ['l1', "Press\tkit", null, null, 'a label holds 1 to 200 printable characters, without spaces around them'];
        yield 'threshold of zero' => ['l1', 'Press', 0, null, 'an alert threshold is at least 1'];
        yield 'expiry at the creation' => ['l1', 'Press', null, self::at('09:00'), 'the expiry does not come after the creation'];
        yield 'expiry before the creation' => ['l1', 'Press', null, self::at('08:00'), 'the expiry does not come after the creation'];
    }

    #[DataProvider('invalidLinks')]
    public function testItRefusesALinkThatBreaksARule(string $id, string $label, ?int $threshold, ?DateTimeImmutable $expiresAt, string $reason): void
    {
        $this->expectException(InvalidShareLink::class);
        $this->expectExceptionMessageIs(\sprintf('The share link is invalid: %s.', $reason));

        new ShareLink($id, $label, new SharedResource('document', '42'), false, 'hash', 'owner', self::at('09:00'), $expiresAt, alertThreshold: $threshold);
    }

    private function link(?DateTimeImmutable $expiresAt): ShareLink
    {
        return new ShareLink('l1', 'Press', new SharedResource('document', '42'), false, 'hash', 'owner', self::at('09:00'), $expiresAt);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-15T'.$time.':00Z');
    }
}
