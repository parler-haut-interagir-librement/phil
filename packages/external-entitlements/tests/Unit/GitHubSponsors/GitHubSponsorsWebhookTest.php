<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements\Tests\Unit\GitHubSponsors;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Exception\InvalidPayload;
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsorsWebhook;
use Phil\ExternalEntitlements\MembershipStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitHubSponsorsWebhook::class)]
#[CoversClass(RejectedWebhook::class)]
final class GitHubSponsorsWebhookTest extends TestCase
{
    private const string SECRET = 'github-secret-for-tests';

    public function testASignedSponsorshipIsRead(): void
    {
        $body = Sponsorships::payload();
        $membership = new GitHubSponsorsWebhook(self::SECRET)->receive($body, 'sponsorship', $this->sign($body));

        self::assertSame('github-sponsors', $membership?->source);
        self::assertSame(MembershipStatus::Active, $membership->status);
        self::assertSame('2', $membership->memberId);
    }

    public function testTheSignatureIsReadInEitherCaseAndTheSourceIsTheApplicationsChoice(): void
    {
        $body = Sponsorships::payload();

        self::assertSame('sponsors', new GitHubSponsorsWebhook(self::SECRET, 'sponsors')->receive($body, 'sponsorship', strtoupper($this->sign($body)))?->source);
    }

    public function testAnotherSignedEventIsIgnored(): void
    {
        $body = '{"zen":"Keep it logically awesome."}';

        self::assertNull(new GitHubSponsorsWebhook(self::SECRET)->receive($body, 'ping', $this->sign($body)));
    }

    public function testASignedSponsorshipThatIsNotOneIsRefused(): void
    {
        $body = '{"zen":"Keep it logically awesome."}';

        $this->expectExceptionObject(InvalidPayload::at('action', 'not a string'));

        new GitHubSponsorsWebhook(self::SECRET)->receive($body, 'sponsorship', $this->sign($body));
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function badSignatures(): iterable
    {
        $body = Sponsorships::payload();
        $signature = hash_hmac('sha256', $body, self::SECRET);

        yield 'missing' => [null, 'sponsorship'];
        yield 'without its prefix' => [$signature, 'sponsorship'];
        yield 'with the prefix of SHA-1' => ['sha1='.$signature, 'sponsorship'];
        yield 'from another secret' => ['sha256='.hash_hmac('sha256', $body, 'another-secret'), 'sponsorship'];
        yield 'missing, for an ignored event' => [null, 'ping'];
    }

    #[DataProvider('badSignatures')]
    public function testABodyWhoseSignatureDoesNotMatchIsRejected(?string $signature, string $event): void
    {
        $this->expectExceptionObject(RejectedWebhook::because('the signature does not match the body'));

        new GitHubSponsorsWebhook(self::SECRET)->receive(Sponsorships::payload(), $event, $signature);
    }

    public function testASignedBodyWithoutAnEventIsRejected(): void
    {
        $body = Sponsorships::payload();

        $this->expectExceptionObject(RejectedWebhook::because('the event is missing'));

        new GitHubSponsorsWebhook(self::SECRET)->receive($body, null, $this->sign($body));
    }

    public function testAnEmptySecretIsRefused(): void
    {
        $this->expectExceptionObject(InvalidEntitlement::because('the webhook secret is empty'));

        new GitHubSponsorsWebhook('');
    }

    public function testASourceThatIsNotAKeyIsRefused(): void
    {
        $this->expectException(InvalidEntitlement::class);

        new GitHubSponsorsWebhook(self::SECRET, 'GitHub');
    }

    private function sign(string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $body, self::SECRET);
    }
}
