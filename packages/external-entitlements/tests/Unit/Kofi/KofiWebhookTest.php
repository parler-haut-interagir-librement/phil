<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\Kofi;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Kofi\KofiPayment;
use Phil\ExternalEntitlements\Kofi\KofiWebhook;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KofiWebhook::class)]
#[CoversClass(RejectedWebhook::class)]
final class KofiWebhookTest extends TestCase
{
    public function testAPaymentWithTheTokenIsRead(): void
    {
        $membership = new KofiWebhook(Payments::TOKEN)->receive(Payments::json());

        self::assertSame('ko-fi', $membership?->source);
        self::assertSame(MembershipStatus::Cancelled, $membership->status);
        self::assertSame(KofiPayment::memberId('fan@example.com'), $membership->memberId);
    }

    public function testTheSourceIsTheApplicationsChoice(): void
    {
        self::assertSame('ko-fi-fr', new KofiWebhook(Payments::TOKEN, 'ko-fi-fr')->receive(Payments::json())?->source);
    }

    public function testTheApplicationNamesTheMember(): void
    {
        $webhook = new KofiWebhook(Payments::TOKEN, members: new AccountsByEmail(['fan@example.com' => 'user-42']));

        self::assertSame('user-42', $webhook->receive(Payments::json())?->memberId);
    }

    public function testADonationWithTheTokenIsNoMembership(): void
    {
        self::assertNull(new KofiWebhook(Payments::TOKEN)->receive(Payments::json(['type' => 'Donation'])));
    }

    public function testThePaymentIsReadOnlyOnceTheTokenMatches(): void
    {
        $this->expectExceptionObject(InvalidPayload::at('email', 'not a string'));

        new KofiWebhook(Payments::TOKEN)->receive(Payments::json(['email' => 7]));
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function rejected(): iterable
    {
        yield 'no field' => [null, 'The webhook is rejected: the data field is missing.'];
        yield 'not JSON' => ['type=Subscription', 'The webhook is rejected: the data field is not a JSON object.'];
        yield 'a list' => ['[]', 'The webhook is rejected: the data field is not a JSON object.'];
        yield 'no token' => [Payments::json(['verification_token' => null, 'email' => 7]), 'The webhook is rejected: the verification token does not match.'];
        yield 'another token' => [Payments::json(['verification_token' => 'kofi-token-for-test', 'email' => 7]), 'The webhook is rejected: the verification token does not match.'];
        yield 'a token in another case' => [Payments::json(['verification_token' => strtoupper(Payments::TOKEN)]), 'The webhook is rejected: the verification token does not match.'];
        yield 'a token that is a number' => [Payments::json(['verification_token' => 1]), 'The webhook is rejected: the verification token does not match.'];
    }

    #[DataProvider('rejected')]
    public function testAWebhookWithoutTheTokenIsRejected(?string $data, string $message): void
    {
        $this->expectException(RejectedWebhook::class);
        $this->expectExceptionMessageIsOrContains($message);

        new KofiWebhook(Payments::TOKEN)->receive($data);
    }

    public function testAnEmptyTokenIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('the verification token is empty'));

        new KofiWebhook('');
    }

    public function testASourceThatIsNotAKeyIsRefused(): void
    {
        $this->expectException(InvalidEntitlement::class);

        new KofiWebhook(Payments::TOKEN, 'Ko-fi');
    }
}
