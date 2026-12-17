<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Tests\Unit\Infrastructure\Subscription;

use Override;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Phil\ShareLinks\IssuedLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinksBundle\Application\Subscription\Subscription;
use Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus;
use Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer;
use Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions;
use Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal;
use Phil\ShareLinksBundle\Tests\Unit\Fixture\Web;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;

#[CoversClass(Subscriptions::class)]
#[CoversClass(Subscription::class)]
#[CoversClass(SubscriptionMailer::class)]
#[CoversClass(SubscriptionSeal::class)]
#[CoversClass(InMemorySubscriptionStore::class)]
final class SubscriptionsTest extends TestCase
{
    private Web $web;

    #[Override]
    protected function setUp(): void
    {
        $this->web = new Web();
    }

    public function testASubscriptionWaitsForTheLinkOfItsConfirmation(): void
    {
        $issued = $this->issue();

        $this->web->subscriptions->subscribe($issued->link, 'press-kit.'.$issued->token, 'Reader@Example.com', 'en');

        $subscription = $this->only();
        self::assertSame(SubscriptionStatus::Pending, $subscription->status);
        self::assertSame('Reader@example.com', $subscription->email);
        self::assertSame($this->web->tokens->hash('email reader@example.com'), $subscription->emailKey);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $subscription->id);
        self::assertSame([], $this->web->subscriptionStore->confirmedFor('l-1'));
        self::assertStringNotContainsString($issued->token, $subscription->sealed);

        self::assertCount(1, $this->web->mailer->sent);
        $email = $this->web->mailer->sent[0];
        self::assertSame('pages@docs.example', $email->getFrom()[0]->getAddress());
        self::assertSame('Reader@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('Confirm your subscription to “Beta testers”', $email->getSubject());
        $token = $this->web->mailer->lastToken();
        self::assertStringContainsString('https://docs.example/s/subscription/'.$token."\n", (string) $email->getTextBody());
        self::assertStringNotContainsString($issued->token, (string) $email->getTextBody());
        self::assertSame($this->web->tokens->hash($token), $subscription->tokenHash);
        self::assertFalse($email->getHeaders()->has('List-Unsubscribe'));
    }

    public function testAnAddressIsKnownWhateverItsCaseAndSpaces(): void
    {
        self::assertSame($this->web->subscriptions->emailKey('élodie@example.com'), $this->web->subscriptions->emailKey(' ÉLODIE@Example.com '));
        self::assertSame($this->web->tokens->hash('email élodie@example.com'), $this->web->subscriptions->emailKey('Élodie@example.com'));
    }

    public function testTheEmailsSpeakTheLanguageOfThePage(): void
    {
        $issued = $this->issue();

        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'fr');

        self::assertSame('Confirmez votre abonnement à « Beta testers »', $this->web->mailer->sent[0]->getSubject());
    }

    public function testAnAddressThatIsNotOneIsRefusedAndKeptNowhere(): void
    {
        $issued = $this->issue();

        try {
            $this->web->subscriptions->subscribe($issued->link, $issued->token, 'not an address', 'en');
            self::fail('The address was accepted.');
        } catch (InvalidEmailAddress) {
        }

        self::assertNull($this->web->subscriptionStore->findByEmail('l-1', $this->web->subscriptions->emailKey('not an address')));
        self::assertSame([], $this->web->mailer->sent);
    }

    public function testTheLinkOfTheConfirmationConfirmsOnceWithinTwoDays(): void
    {
        $issued = $this->issue();
        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');
        $subscription = $this->web->subscriptions->find($this->web->mailer->lastToken());
        self::assertInstanceOf(Subscription::class, $subscription);
        $this->web->clock->modify('+47 hours 59 minutes');

        self::assertTrue($this->web->subscriptions->confirm($subscription));

        $confirmed = $this->only();
        self::assertSame(SubscriptionStatus::Confirmed, $confirmed->status);
        self::assertEquals($this->web->clock->now(), $confirmed->confirmedAt);
        self::assertFalse($this->web->subscriptions->confirm($confirmed));
    }

    public function testTheLinkOfTheConfirmationExpiresAfterTwoDays(): void
    {
        $issued = $this->issue();
        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');
        $subscription = $this->only();
        $this->web->clock->modify('+2 days');

        self::assertFalse($this->web->subscriptions->confirm($subscription));
        self::assertSame(SubscriptionStatus::Pending, $this->only()->status);
    }

    public function testAskingAgainSendsANewLinkAndRetiresTheFirst(): void
    {
        $issued = $this->issue();
        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');
        $first = $this->web->mailer->lastToken();
        $this->web->clock->modify('+3 days');

        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'READER@example.com', 'fr');

        self::assertCount(2, $this->web->mailer->sent);
        self::assertNull($this->web->subscriptions->find($first));
        $again = $this->web->subscriptions->find($this->web->mailer->lastToken());
        self::assertInstanceOf(Subscription::class, $again);
        self::assertSame('fr', $again->locale);
        self::assertEquals($this->web->clock->now(), $again->requestedAt);
        self::assertTrue($this->web->subscriptions->confirm($again));
    }

    public function testAConfirmedAddressAskingAgainChangesNothingAndReceivesNothing(): void
    {
        $issued = $this->issue();
        $this->subscribe($issued);
        $before = $this->only();

        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'fr');

        self::assertCount(1, $this->web->mailer->sent);
        self::assertEquals($before, $this->only());
    }

    public function testAStoppedSubscriptionCanBeAskedForAgain(): void
    {
        $issued = $this->issue();
        $this->subscribe($issued);
        $this->web->subscriptions->stop($this->only());
        self::assertSame(SubscriptionStatus::Stopped, $this->only()->status);

        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'reader@example.com', 'en');

        self::assertSame(SubscriptionStatus::Pending, $this->only()->status);
        self::assertNull($this->only()->confirmedAt);
        self::assertCount(2, $this->web->mailer->sent);
    }

    public function testAMalformedTokenFindsNothing(): void
    {
        self::assertNull($this->web->subscriptions->find('short'));
    }

    public function testAChangeIsSentToTheConfirmedReadersOnly(): void
    {
        $issued = $this->issue();
        $this->subscribe($issued, 'press-kit.'.$issued->token);
        $this->web->subscriptions->subscribe($issued->link, $issued->token, 'pending@example.com', 'en');
        $this->web->mailer->forget();

        $sent = $this->web->subscriptions->changed(Web::handbook(), 'Chapter 2 rewritten.');

        self::assertSame(1, $sent);
        self::assertCount(1, $this->web->mailer->sent);
        $email = $this->web->mailer->sent[0];
        $text = (string) $email->getTextBody();
        self::assertSame('reader@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('“Beta testers” changed', $email->getSubject());
        self::assertStringContainsString("Chapter 2 rewritten.\n", $text);
        self::assertStringContainsString('https://docs.example/s/press-kit.'.$issued->token."\n", $text);
        $stop = 'https://docs.example/s/subscription/'.$this->web->mailer->lastToken().'/stop';
        self::assertStringContainsString($stop, $text);
        self::assertSame('<'.$stop.'>', $email->getHeaders()->get('List-Unsubscribe')?->getBodyAsString());
        self::assertSame('List-Unsubscribe=One-Click', $email->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString());
        self::assertInstanceOf(Subscription::class, $this->web->subscriptions->find($this->web->mailer->lastToken()));
    }

    public function testASummaryIsNotEscapedInPlainText(): void
    {
        $issued = $this->issue();
        $this->subscribe($issued);

        $this->web->subscriptions->changed(Web::handbook(), 'Tips & <tricks>');

        self::assertStringContainsString('Tips & <tricks>', (string) $this->web->mailer->sent[1]->getTextBody());
    }

    public function testAChangeBelowIsSentThroughTheLinksThatCoverIt(): void
    {
        $covering = $this->issue('l-1', includeDescendants: true);
        $alone = $this->issue('l-2');
        $chapter = $this->web->links->create('l-3', 'Chapter', new SharedResource('document', 'chapter-1'), 'owner', $this->web->clock->now());
        $this->subscribe($covering, email: 'covering@example.com');
        $this->subscribe($alone, email: 'alone@example.com');
        $this->subscribe($chapter, email: 'chapter@example.com');
        $this->web->mailer->forget();

        self::assertSame(2, $this->web->subscriptions->changed(new SharedResource('document', 'chapter-1'), 'Typo fixed.'));

        $recipients = array_map(static fn (Email $email): string => $email->getTo()[0]->getAddress(), $this->web->mailer->sent);
        self::assertSame(['chapter@example.com', 'covering@example.com'], $recipients);
    }

    public function testEveryLinkOfTheResourceAndEveryLinkThatCoversItIsTold(): void
    {
        $first = $this->issue('l-1', includeDescendants: true);
        $second = $this->issue('l-2', includeDescendants: true);
        $third = $this->web->links->create('l-3', 'Chapter', new SharedResource('document', 'chapter-1'), 'owner', $this->web->clock->now());
        $fourth = $this->web->links->create('l-4', 'Chapter again', new SharedResource('document', 'chapter-1'), 'owner', $this->web->clock->now());
        foreach ([$first, $second, $third, $fourth] as $issued) {
            $this->subscribe($issued, email: $issued->link->id.'@example.com');
        }

        $this->web->mailer->forget();

        self::assertSame(4, $this->web->subscriptions->changed(new SharedResource('document', 'chapter-1'), 'Typo fixed.'));
    }

    public function testALinkThatNoLongerOpensDoesNotSilenceTheNext(): void
    {
        $revoked = $this->issue('l-1');
        $open = $this->issue('l-2');
        $this->subscribe($revoked, email: 'one@example.com');
        $this->subscribe($open, email: 'two@example.com');
        $this->web->links->revoke('l-1', 'owner', $this->web->clock->now());
        $this->web->mailer->forget();

        self::assertSame(1, $this->web->subscriptions->changed(Web::handbook(), 'Changed.'));
        self::assertSame('two@example.com', $this->web->mailer->sent[0]->getTo()[0]->getAddress());
    }

    public function testRevokedAndExpiredLinksAreNotTold(): void
    {
        $revoked = $this->issue('l-1');
        $expiring = $this->web->links->create('l-2', 'Soon gone', Web::handbook(), 'owner', $this->web->clock->now(), expiresAt: $this->web->clock->now()->modify('+1 hour'));
        $this->subscribe($revoked, email: 'one@example.com');
        $this->subscribe($expiring, email: 'two@example.com');
        $this->web->links->revoke('l-1', 'owner', $this->web->clock->now());
        $this->web->clock->modify('+1 hour');

        self::assertSame(0, $this->web->subscriptions->changed(Web::handbook(), 'Changed.'));
    }

    public function testNothingIsToldWhileSharingIsTurnedOffAboveTheResource(): void
    {
        $issued = $this->issue(includeDescendants: true);
        $this->subscribe($issued);
        $this->web->policy->off = ['document/handbook'];

        self::assertSame(0, $this->web->subscriptions->changed(new SharedResource('document', 'chapter-1'), 'Changed.'));
        self::assertSame(0, $this->web->subscriptions->changed(Web::handbook(), 'Changed.'));
    }

    public function testNothingIsToldWhileSharingIsTurnedOffForTheResourceItself(): void
    {
        $issued = $this->issue(includeDescendants: true);
        $this->subscribe($issued);
        $this->web->policy->off = ['document/chapter-1'];

        self::assertSame(0, $this->web->subscriptions->changed(new SharedResource('document', 'chapter-1'), 'Changed.'));
        self::assertSame(1, $this->web->subscriptions->changed(Web::handbook(), 'Changed.'));
    }

    public function testASubscriptionWhoseSealWasAlteredIsSkipped(): void
    {
        $issued = $this->issue();
        $this->subscribe($issued, email: 'one@example.com');
        $this->subscribe($issued, email: 'two@example.com');
        $first = $this->web->subscriptionStore->confirmedFor('l-1')[0];
        $this->web->subscriptionStore->save(new Subscription($first->id, $first->linkId, $first->email, $first->emailKey, $first->tokenHash, 'altered', $first->locale, $first->status, $first->requestedAt, $first->confirmedAt));
        $this->web->mailer->forget();

        self::assertSame(1, $this->web->subscriptions->changed(Web::handbook(), 'Changed.'));
        self::assertSame('two@example.com', $this->web->mailer->sent[0]->getTo()[0]->getAddress());
    }

    private function issue(string $id = 'l-1', bool $includeDescendants = false): IssuedLink
    {
        return $this->web->links->create($id, 'Beta testers', Web::handbook(), 'owner', $this->web->clock->now(), includeDescendants: $includeDescendants);
    }

    private function subscribe(IssuedLink $issued, ?string $address = null, string $email = 'reader@example.com'): void
    {
        $this->web->subscriptions->subscribe($issued->link, $address ?? $issued->token, $email, 'en');
        $subscription = $this->web->subscriptions->find($this->web->mailer->lastToken());
        self::assertInstanceOf(Subscription::class, $subscription);
        self::assertTrue($this->web->subscriptions->confirm($subscription));
    }

    private function only(): Subscription
    {
        $subscription = $this->web->subscriptionStore->findByEmail('l-1', $this->web->subscriptions->emailKey('reader@example.com'));
        self::assertInstanceOf(Subscription::class, $subscription);

        return $subscription;
    }
}
