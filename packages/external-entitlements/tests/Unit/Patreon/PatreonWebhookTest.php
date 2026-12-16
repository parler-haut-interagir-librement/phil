<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Patreon;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\MembershipStatus;
use Phil\ExternalEntitlements\Patreon\PatreonWebhook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PatreonWebhook::class)]
#[CoversClass(RejectedWebhook::class)]
final class PatreonWebhookTest extends TestCase
{
    private const string SECRET = 'webhook-secret-for-tests';

    public function testASignedMemberEventIsRead(): void
    {
        $body = Members::document();
        $membership = new PatreonWebhook(self::SECRET)->receive($body, 'members:pledge:create', $this->sign($body));

        self::assertSame('patreon', $membership?->source);
        self::assertSame(MembershipStatus::Active, $membership->status);
        self::assertSame(['101'], $membership->levels);
    }

    public function testTheSignatureIsReadInEitherCase(): void
    {
        $body = Members::document();

        self::assertNotNull(new PatreonWebhook(self::SECRET, 'patreon-fr')->receive($body, 'members:update', strtoupper($this->sign($body))));
        self::assertSame('patreon-fr', new PatreonWebhook(self::SECRET, 'patreon-fr')->receive($body, 'members:update', $this->sign($body))?->source);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deletions(): iterable
    {
        yield 'membership deleted' => ['members:delete'];
        yield 'pledge deleted' => ['members:pledge:delete'];
    }

    #[DataProvider('deletions')]
    public function testADeletionOfAnActiveMemberIsACancellationThatKeepsThePaidPeriod(string $event): void
    {
        $body = Members::document(tiers: ['101', '202']);
        $membership = new PatreonWebhook(self::SECRET)->receive($body, $event, $this->sign($body));

        self::assertSame(MembershipStatus::Cancelled, $membership?->status);
        self::assertSame('0f1e2d3c-aaaa-bbbb-cccc-000000000001', $membership->memberId);
        self::assertSame(['101', '202'], $membership->levels);
        self::assertSame('2027-01-01T08:00:00+00:00', $membership->paidThrough?->format(\DATE_ATOM));
    }

    public function testADeletionKeepsAStatusOtherThanActive(): void
    {
        $body = Members::document(['last_charge_status' => 'Refunded']);

        self::assertSame(MembershipStatus::Revoked, new PatreonWebhook(self::SECRET)->receive($body, 'members:delete', $this->sign($body))?->status);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function updates(): iterable
    {
        yield 'created' => ['members:create'];
        yield 'updated' => ['members:update'];
        yield 'pledge created' => ['members:pledge:create'];
        yield 'pledge updated' => ['members:pledge:update'];
    }

    #[DataProvider('updates')]
    public function testAnUpdateKeepsTheStatus(string $event): void
    {
        $body = Members::document();

        self::assertSame(MembershipStatus::Active, new PatreonWebhook(self::SECRET)->receive($body, $event, $this->sign($body))?->status);
    }

    public function testAnEventAboutSomethingElseIsIgnoredOnceSigned(): void
    {
        $body = '{"data":{"type":"post","id":"1"}}';

        self::assertNull(new PatreonWebhook(self::SECRET)->receive($body, 'posts:publish', $this->sign($body)));
    }

    public function testABodyChangedAfterSigningIsRejected(): void
    {
        $this->expectExceptionObject(RejectedWebhook::because('the signature does not match the body'));

        new PatreonWebhook(self::SECRET)->receive(Members::document(['patron_status' => 'former_patron']), 'members:update', $this->sign(Members::document()));
    }

    public function testAnotherSecretIsRejected(): void
    {
        $body = Members::document();

        $this->expectException(RejectedWebhook::class);

        new PatreonWebhook('another-secret')->receive($body, 'members:update', $this->sign($body));
    }

    public function testAMissingSignatureIsRejected(): void
    {
        $this->expectExceptionObject(RejectedWebhook::because('the signature does not match the body'));

        new PatreonWebhook(self::SECRET)->receive(Members::document(), 'members:update', null);
    }

    public function testAMissingEventIsRejected(): void
    {
        $body = Members::document();

        $this->expectExceptionObject(RejectedWebhook::because('the event is missing'));

        new PatreonWebhook(self::SECRET)->receive($body, null, $this->sign($body));
    }

    public function testASignedMemberEventWithoutAMemberIsInvalid(): void
    {
        $body = '{"data":{"type":"post","id":"1"}}';

        $this->expectException(InvalidPayload::class);

        new PatreonWebhook(self::SECRET)->receive($body, 'members:update', $this->sign($body));
    }

    public function testAnEmptySecretIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('the webhook secret is empty'));

        new PatreonWebhook('');
    }

    public function testTheSourceIsAKey(): void
    {
        $this->expectExceptionMessageIsOrContains('the source is not a key');

        new PatreonWebhook(self::SECRET, 'Patreon');
    }

    public function testTheHeadersArePatreons(): void
    {
        self::assertSame('X-Patreon-Signature', PatreonWebhook::SIGNATURE_HEADER);
        self::assertSame('X-Patreon-Event', PatreonWebhook::EVENT_HEADER);
    }

    private function sign(string $body): string
    {
        return hash_hmac('md5', $body, self::SECRET);
    }
}
