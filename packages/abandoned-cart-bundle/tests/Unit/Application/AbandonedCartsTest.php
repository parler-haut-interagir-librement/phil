<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Override;
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use Phil\AbandonedCartBundle\Domain\Exception\ReminderNotSent;
use Phil\AbandonedCartBundle\Domain\Reminder;
use Phil\AbandonedCartBundle\Domain\ReminderPolicy;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Domain\SweepResult;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\CopyingWatchedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\RecordingLockStore;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\RecordingSender;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;

#[CoversClass(AbandonedCarts::class)]
#[CoversClass(Reminder::class)]
#[CoversClass(SweepResult::class)]
#[CoversClass(ReminderNotSent::class)]
final class AbandonedCartsTest extends TestCase
{
    private CopyingWatchedCarts $carts;

    private InMemoryOrders $orders;

    private ReminderConsents $consents;

    private RecordingSender $sender;

    private SenderIdentity $identity;

    private RecordingLockStore $lockStore;

    private LockFactory $locks;

    private AbandonedCarts $service;

    #[Override]
    protected function setUp(): void
    {
        $this->carts = new CopyingWatchedCarts();
        $this->orders = new InMemoryOrders();
        $this->consents = new ReminderConsents(new InMemoryConsentLedger());
        $this->sender = new RecordingSender();
        $this->lockStore = new RecordingLockStore();
        $this->locks = new LockFactory($this->lockStore);
        $this->identity = new SenderIdentity('Dice Shop', '1 Main St, Montréal QC', 'https://shop.example/contact');
        $this->service = new AbandonedCarts($this->carts, $this->orders, $this->consents, $this->sender, $this->identity, $this->locks, new ReminderPolicy(delayMinutes: 120, windowDays: 2, reopenHours: 24, retentionDays: 60));
        $this->consent('ann@example.org');
    }

    public function testACartOfAnAddressThatConsentedIsWatched(): void
    {
        self::assertTrue($this->service->watch($this->orders->cart('C-1'), 'ann@EXAMPLE.org', $this->at('10:00')));

        $watched = $this->carts->find('C-1');
        self::assertNotNull($watched);
        self::assertSame('ann@example.org', $watched->address->value);
        self::assertEquals($this->at('10:00'), $watched->lastActivityAt);
    }

    public function testNothingIsKeptOfAnAddressThatDidNotConsent(): void
    {
        self::assertFalse($this->service->watch($this->orders->cart('C-1'), 'bob@example.org', $this->at('10:00')));
        self::assertNull($this->carts->find('C-1'));
    }

    public function testAnOrderThatIsNoLongerACartIsNotWatched(): void
    {
        $order = $this->orders->cart('C-1');
        $order->place($this->at('09:00'));

        self::assertFalse($this->service->watch($order, 'ann@example.org', $this->at('10:00')));
        self::assertNull($this->carts->find('C-1'));
    }

    public function testAnAddressThatIsNotOneIsRefused(): void
    {
        $this->expectException(InvalidAbandonedCart::class);

        $this->service->watch($this->orders->cart('C-1'), 'not an address', $this->at('10:00'));
    }

    public function testEachChangeOfTheCartStartsItsDelayAgain(): void
    {
        $cart = $this->orders->cart('C-1');
        $this->service->watch($cart, 'ann@example.org', $this->at('10:00'));
        self::assertTrue($this->service->watch($cart, 'ann@example.org', $this->at('11:00')));

        self::assertSame([], $this->service->sweep($this->at('12:59'))->sent);
        self::assertSame(['C-1'], $this->service->sweep($this->at('13:00'))->sent);
    }

    public function testTheCartIsRemindedOnceWithItsTwoLinksAndItsSender(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));

        $result = $this->service->sweep($this->at('12:00'));

        self::assertSame(['C-1'], $result->sent);
        self::assertSame([], $result->failed);
        self::assertSame([], $result->ended);
        self::assertCount(1, $this->sender->sent);
        $reminder = $this->sender->sent[0];
        self::assertSame('C-1', $reminder->orderNumber);
        self::assertSame('ann@example.org', $reminder->address->value);
        self::assertSame($this->identity, $reminder->sender);
        self::assertEquals($this->at('12:00')->modify('+24 hours'), $reminder->reopenUntil);
        self::assertEquals($this->at('12:00')->modify('+60 days'), $reminder->unsubscribeUntil);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/D', $reminder->reopenToken);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/D', $reminder->unsubscribeToken);
        self::assertNotSame($reminder->reopenToken, $reminder->unsubscribeToken);

        $watched = $this->carts->find('C-1');
        self::assertNotNull($watched);
        self::assertEquals($this->at('12:00'), $watched->remindedAt);
        self::assertSame(hash('sha256', $reminder->reopenToken), $watched->reopenHash);
        self::assertSame(hash('sha256', $reminder->unsubscribeToken), $watched->unsubscribeHash);

        self::assertSame([], $this->service->sweep($this->at('23:00'))->sent);
        self::assertFalse($this->service->watch($this->orders->find('C-1') ?? self::fail(), 'ann@example.org', $this->at('23:00')));
        self::assertSame([], $this->service->sweep($this->at('23:00')->modify('+1 day'))->sent);
        self::assertCount(1, $this->sender->sent);
    }

    public function testAFailedSendIsCountedAndNeverRetried(): void
    {
        $this->sender->failing = ['C-1'];
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('09:00'));
        $this->service->watch($this->orders->cart('C-2'), 'ann@example.org', $this->at('10:00'));

        $result = $this->service->sweep($this->at('12:00'));

        self::assertSame(['C-2'], $result->sent);
        self::assertSame(['C-1'], $result->failed);
        self::assertNotNull($this->carts->find('C-1')?->remindedAt);

        $this->sender->failing = [];
        self::assertSame([], $this->service->sweep($this->at('13:00'))->failed);
        self::assertCount(1, $this->sender->sent);
    }

    public function testTheCartIsReadAgainBeforeItsReminder(): void
    {
        $this->consent('bob@example.org');
        $this->service->watch($placed = $this->orders->cart('placed'), 'ann@example.org', $this->at('09:00'));
        $this->service->watch($cancelled = $this->orders->cart('cancelled'), 'ann@example.org', $this->at('09:01'));
        $this->service->watch($emptied = $this->orders->cart('emptied'), 'ann@example.org', $this->at('09:02'));
        $this->service->watch($this->orders->cart('gone'), 'ann@example.org', $this->at('09:03'));
        $this->service->watch($this->orders->cart('withdrawn'), 'bob@example.org', $this->at('09:04'));
        $this->service->watch($this->orders->cart('kept'), 'ann@example.org', $this->at('09:05'));

        $placed->place($this->at('09:30'));
        $cancelled->cancel($this->at('09:30'));
        $emptied->remove(SellableReference::of('product', 'dice'));
        $this->orders->forget('gone');
        $this->consents->withdraw(EmailAddress::fromString('bob@example.org'), ConsentSource::Preferences, 'Unticked.', $this->at('09:30'));

        $result = $this->service->sweep($this->at('12:00'));

        self::assertSame(['kept'], $result->sent);
        self::assertSame([
            'placed' => WatchEnd::NotACart,
            'cancelled' => WatchEnd::Cancelled,
            'emptied' => WatchEnd::Emptied,
            'gone' => WatchEnd::NotACart,
            'withdrawn' => WatchEnd::ConsentWithdrawn,
        ], $result->ended);
        self::assertSame(WatchEnd::Emptied, $this->carts->find('emptied')?->end);
        self::assertEquals($this->at('12:00'), $this->carts->find('emptied')->endedAt);
        self::assertSame([], $this->service->sweep($this->at('13:00'))->ended);
    }

    public function testACartLeftPastTheWindowIsNeverRemindedOf(): void
    {
        $this->service->watch($this->orders->cart('stale'), 'ann@example.org', $this->at('09:59'));
        $this->service->watch($this->orders->cart('just-in'), 'ann@example.org', $this->at('10:00'));

        $result = $this->service->sweep($this->at('10:00')->modify('+2 days'));

        self::assertSame(['just-in'], $result->sent);
        self::assertSame(['stale' => WatchEnd::Stale], $result->ended);
    }

    public function testASweepTakesTheCartsLeftLongestFirstWithinItsLimit(): void
    {
        $this->service->watch($this->orders->cart('second'), 'ann@example.org', $this->at('09:00'));
        $this->service->watch($this->orders->cart('first'), 'ann@example.org', $this->at('08:00'));
        $this->service->watch($this->orders->cart('third'), 'ann@example.org', $this->at('09:30'));

        self::assertSame(['first'], $this->service->sweep($this->at('12:00'), 1)->sent);
        self::assertSame(['second'], $this->service->sweep($this->at('12:00'), 0)->sent);
        self::assertSame(['third'], $this->service->sweep($this->at('12:00'))->sent);
    }

    public function testASweepTakesTenThousandCartsAtMost(): void
    {
        for ($i = 0; $i < 10_001; ++$i) {
            $this->service->watch($this->orders->cart('C-'.$i), 'ann@example.org', $this->at('09:00'));
        }

        self::assertCount(10_000, $this->service->sweep($this->at('12:00'), 20_000)->sent);
    }

    public function testTheWatchOfACartEnds(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('09:00'));
        $this->service->end('C-1', WatchEnd::Purchased, $this->at('10:00'));
        $this->service->end('unknown', WatchEnd::Purchased, $this->at('10:00'));

        self::assertSame(WatchEnd::Purchased, $this->carts->find('C-1')?->end);
        self::assertNull($this->carts->find('unknown'));
        self::assertSame([], $this->service->sweep($this->at('12:00'))->sent);
        self::assertFalse($this->service->watch($this->orders->find('C-1') ?? self::fail(), 'ann@example.org', $this->at('12:00')));
    }

    public function testTheReopenLinkGivesTheCartBackUntilItExpires(): void
    {
        $token = $this->remindedToken();

        self::assertSame('C-1', $this->service->reopen($token, $this->at('12:00')));
        self::assertSame('C-1', $this->service->reopen($token, $this->at('11:59')->modify('+1 day')));
        self::assertNull($this->service->reopen($token, $this->at('12:00')->modify('+1 day')));
    }

    public function testTheReopenLinkGivesNothingForAnotherTokenOrACartNoLongerOne(): void
    {
        $token = $this->remindedToken();

        self::assertNull($this->service->reopen('not a token', $this->at('13:00')));
        self::assertNull($this->service->reopen(str_repeat('A', 32), $this->at('13:00')));
        self::assertNull($this->service->reopen($this->sender->sent[0]->unsubscribeToken, $this->at('13:00')));

        $this->orders->find('C-1')?->place($this->at('13:00'));

        self::assertNull($this->service->reopen($token, $this->at('13:01')));
    }

    public function testTheReopenLinkGivesNothingOnceTheWatchEnded(): void
    {
        $token = $this->remindedToken();
        $this->service->end('C-1', WatchEnd::Purchased, $this->at('12:30'));

        self::assertNull($this->service->reopen($token, $this->at('13:00')));
    }

    public function testTheReopenLinkGivesNothingWhenTheOrderIsGone(): void
    {
        $token = $this->remindedToken();
        $this->service = new AbandonedCarts($this->carts, new InMemoryOrders(), $this->consents, $this->sender, $this->identity, $this->locks);

        self::assertNull($this->service->reopen($token, $this->at('13:00')));
    }

    public function testTheUnsubscribeLinkWithdrawsTheConsentEachTimeUntilItExpires(): void
    {
        $this->remindedToken();
        $token = $this->sender->sent[0]->unsubscribeToken;
        $ann = EmailAddress::fromString('ann@example.org');

        self::assertTrue($this->service->unsubscribe($token, $this->at('13:00')));
        self::assertFalse($this->consents->allows($ann));
        $last = $this->consents->history($ann)[1];
        self::assertSame(ConsentSource::Unsubscribe, $last->source);
        self::assertSame('Unsubscribe link of the reminder of cart C-1.', $last->wording);
        self::assertEquals($this->at('13:00'), $last->at);

        self::assertTrue($this->service->unsubscribe($token, $this->at('11:59')->modify('+60 days')));
        self::assertCount(3, $this->consents->history($ann));
        self::assertFalse($this->service->unsubscribe($token, $this->at('12:00')->modify('+60 days')));
        self::assertCount(3, $this->consents->history($ann));
    }

    public function testTheUnsubscribeLinkStillWorksOnceTheCartIsBought(): void
    {
        $this->remindedToken();
        $this->service->end('C-1', WatchEnd::Purchased, $this->at('12:30'));

        self::assertTrue($this->service->unsubscribe($this->sender->sent[0]->unsubscribeToken, $this->at('13:00')));
    }

    public function testTheUnsubscribeLinkRefusesAnotherToken(): void
    {
        $token = $this->remindedToken();

        self::assertFalse($this->service->unsubscribe('not a token', $this->at('13:00')));
        self::assertFalse($this->service->unsubscribe($token, $this->at('13:00')));
        self::assertTrue($this->consents->allows(EmailAddress::fromString('ann@example.org')));
    }

    public function testAWithdrawalEndsTheOtherCartsOfTheAddressAtTheirSweep(): void
    {
        $this->remindedToken();
        $this->service->watch($this->orders->cart('C-2'), 'ann@example.org', $this->at('12:00'));
        $this->service->unsubscribe($this->sender->sent[0]->unsubscribeToken, $this->at('12:30'));

        self::assertSame(['C-2' => WatchEnd::ConsentWithdrawn], $this->service->sweep($this->at('15:00'))->ended);
    }

    public function testANewConsentDoesNotKeepTheCartsLeftBeforeTheUnsubscribeLink(): void
    {
        $this->remindedToken();
        $this->service->watch($this->orders->cart('C-2'), 'ann@example.org', $this->at('12:00'));
        $this->service->unsubscribe($this->sender->sent[0]->unsubscribeToken, $this->at('12:30'));
        $this->giveConsent('13:00');

        self::assertSame(['C-2' => WatchEnd::ConsentWithdrawn], $this->service->sweep($this->at('15:00'))->ended);
        self::assertCount(1, $this->sender->sent);
    }

    #[TestWith(['10:01'])]
    #[TestWith(['10:00'])]
    public function testANewConsentDoesNotKeepTheCartsLeftBeforeAWithdrawal(string $withdrawnAt): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $this->withdrawConsent($withdrawnAt);
        $this->giveConsent('11:00');

        self::assertSame(['C-1' => WatchEnd::ConsentWithdrawn], $this->service->sweep($this->at('13:00'))->ended);
        self::assertSame([], $this->sender->sent);
    }

    public function testACartWhoseAddressHasNoConsentLeftIsEnded(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $this->withdrawConsent('10:30');
        $this->consents->forgetWithdrawnBefore($this->at('11:00'), 1);

        self::assertSame(['C-1' => WatchEnd::ConsentWithdrawn], $this->service->sweep($this->at('13:00'))->ended);
    }

    public function testACartWatchedAgainAfterTheNewConsentIsReminded(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $this->withdrawConsent('10:30');
        $this->giveConsent('11:00');
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('11:30'));

        self::assertSame(['C-1'], $this->service->sweep($this->at('14:00'))->sent);
    }

    public function testThePurgeDeletesTheCartsEndedUnremindedAndThoseRemindedPastTheRetention(): void
    {
        $this->remindedToken();
        $this->service->watch($this->orders->cart('open'), 'ann@example.org', $this->at('11:00'));
        $this->service->watch($this->orders->cart('ended'), 'ann@example.org', $this->at('11:00'));
        $this->service->end('ended', WatchEnd::Emptied, $this->at('11:30'));

        self::assertSame(['ended'], $this->service->purge($this->at('12:00')->modify('+60 days')));
        self::assertSame(['C-1'], $this->service->purge($this->at('12:01')->modify('+60 days')));
        self::assertNull($this->carts->find('C-1'));
        self::assertNotNull($this->carts->find('open'));
    }

    public function testThePurgeKeepsToItsLimit(): void
    {
        foreach (['a', 'b', 'c'] as $number) {
            $this->service->watch($this->orders->cart($number), 'ann@example.org', $this->at('09:00'));
            $this->service->end($number, WatchEnd::Emptied, $this->at('09:30'));
        }

        self::assertSame(['a'], $this->service->purge($this->at('10:00'), 0));
        self::assertSame(['b', 'c'], $this->service->purge($this->at('10:00'), 2));
    }

    public function testThePurgeDeletesTenThousandCartsAtMost(): void
    {
        for ($i = 0; $i < 10_001; ++$i) {
            $this->service->watch($this->orders->cart('C-'.$i), 'ann@example.org', $this->at('09:00'));
            $this->service->end('C-'.$i, WatchEnd::Emptied, $this->at('09:30'));
        }

        self::assertCount(10_000, $this->service->purge($this->at('10:00'), 20_000));
    }

    public function testASweepTakesFiveHundredCartsByDefault(): void
    {
        for ($i = 0; $i < 501; ++$i) {
            $this->service->watch($this->orders->cart('C-'.$i), 'ann@example.org', $this->at('09:00'));
        }

        self::assertCount(500, $this->service->sweep($this->at('12:00'))->sent);
    }

    public function testThePurgeDeletesAThousandCartsByDefault(): void
    {
        for ($i = 0; $i < 1_001; ++$i) {
            $this->service->watch($this->orders->cart('C-'.$i), 'ann@example.org', $this->at('09:00'));
            $this->service->end('C-'.$i, WatchEnd::Emptied, $this->at('09:30'));
        }

        self::assertCount(1_000, $this->service->purge($this->at('10:00')));
    }

    public function testTheDefaultPolicyRemindsAfterTenHours(): void
    {
        $service = new AbandonedCarts($this->carts, $this->orders, $this->consents, $this->sender, $this->identity, $this->locks);
        $service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('00:00'));

        self::assertSame([], $service->sweep($this->at('09:59'))->sent);
        self::assertSame(['C-1'], $service->sweep($this->at('10:00'))->sent);
        self::assertEquals($this->at('10:00')->modify('+48 hours'), $this->sender->sent[0]->reopenUntil);
        self::assertEquals($this->at('10:00')->modify('+90 days'), $this->sender->sent[0]->unsubscribeUntil);
    }

    public function testTheLanguageGivenLastGoesWithTheReminder(): void
    {
        $cart = $this->orders->cart('C-1');
        $this->service->watch($cart, 'ann@example.org', $this->at('09:00'), 'fr-ca');
        $this->service->watch($cart, 'ann@example.org', $this->at('09:30'));

        self::assertSame('fr_CA', $this->carts->find('C-1')?->language?->value);

        $this->service->watch($cart, 'ann@example.org', $this->at('10:00'), 'en');
        $this->service->sweep($this->at('12:00'));

        self::assertEquals(CustomerLanguage::fromString('en'), $this->sender->sent[0]->language);
    }

    public function testACartWatchedWithoutALanguageIsRemindedWithoutOne(): void
    {
        $this->remindedToken();

        self::assertNull($this->sender->sent[0]->language);
    }

    public function testALanguageThatIsNotOneIsRefusedAndNothingIsKept(): void
    {
        try {
            $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'), 'français');
            self::fail('The language was taken.');
        } catch (InvalidAbandonedCart $invalidAbandonedCart) {
            self::assertSame('Not a language, such as "fr" or "fr_CA".', $invalidAbandonedCart->getMessage());
        }

        self::assertNull($this->carts->find('C-1'));
    }

    public function testASweepStartedWhileAnotherRunsDoesNothing(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $running = $this->locks->createLock(AbandonedCarts::SWEEP_LOCK);
        $running->acquire();

        $busy = $this->service->sweep($this->at('12:00'));

        self::assertFalse($busy->ran);
        self::assertSame([], $busy->sent);
        self::assertSame([], $this->sender->sent);

        $running->release();

        $result = $this->service->sweep($this->at('12:00'));

        self::assertTrue($result->ran);
        self::assertSame(['C-1'], $result->sent);
        self::assertFalse($this->locks->createLock(AbandonedCarts::SWEEP_LOCK)->isAcquired());
    }

    public function testTheSweepRenewsItsLockOfFiveMinutesBeforeEachCart(): void
    {
        foreach (['a', 'b'] as $number) {
            $this->service->watch($this->orders->cart($number), 'ann@example.org', $this->at('10:00'));
        }

        $this->service->sweep($this->at('12:00'));

        self::assertSame([AbandonedCarts::SWEEP_LOCK => [300.0, 300.0, 300.0]], $this->lockStore->lifetimes);
    }

    public function testTheLockIsReleasedWhenTheSweepFails(): void
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $this->sender->crash = true;

        try {
            $this->service->sweep($this->at('12:00'));
            self::fail('The sweep did not fail.');
        } catch (LogicException $logicException) {
            // The trace of the exception still holds the lock it was thrown under: only an explicit release frees it.
            self::assertTrue($this->locks->createLock(AbandonedCarts::SWEEP_LOCK)->acquire());
            self::assertSame('The sender is broken.', $logicException->getMessage());
        }
    }

    public function testThePurgeOfConsentsDeletesTheHistoriesWithdrawnLongerAgoThanThePrescription(): void
    {
        $ann = EmailAddress::fromString('ann@example.org');
        $bob = EmailAddress::fromString('bob@example.org');
        $this->consents->withdraw($ann, ConsentSource::Erasure, 'Erased.', $this->at('09:00'));
        $this->consents->give($bob, ConsentSource::Checkout, 'Yes.', $this->at('09:00'));
        $this->consents->withdraw($bob, ConsentSource::Preferences, 'No.', $this->at('09:01'));

        self::assertSame(0, $this->service->purgeConsents($this->at('09:00')->modify('+3 years')));
        self::assertSame(1, $this->service->purgeConsents($this->at('09:01')->modify('+3 years')));
        self::assertSame([], $this->consents->history($ann));
        self::assertCount(2, $this->consents->history($bob));
    }

    public function testThePurgeOfConsentsFollowsThePolicyAndKeepsAConsentThatHolds(): void
    {
        $service = new AbandonedCarts($this->carts, $this->orders, $this->consents, $this->sender, $this->identity, $this->locks, new ReminderPolicy(consentProofYears: 5));
        $this->consents->withdraw(EmailAddress::fromString('bob@example.org'), ConsentSource::Preferences, 'No.', $this->at('09:00'));

        self::assertSame(0, $service->purgeConsents($this->at('09:00')->modify('+5 years')));
        self::assertSame(1, $service->purgeConsents($this->at('09:01')->modify('+5 years')));
        self::assertTrue($this->consents->allows(EmailAddress::fromString('ann@example.org')));
    }

    public function testThePurgeOfConsentsKeepsToItsLimit(): void
    {
        for ($i = 0; $i < 10_002; ++$i) {
            $this->consents->withdraw(EmailAddress::fromString('u'.$i.'@example.org'), ConsentSource::Preferences, 'No.', $this->at('09:00'));
        }

        $later = $this->at('10:00')->modify('+3 years');

        self::assertSame(1, $this->service->purgeConsents($later, 0));
        self::assertSame(10_000, $this->service->purgeConsents($later, 20_000));

        for ($i = 0; $i < 1_001; ++$i) {
            $this->consents->withdraw(EmailAddress::fromString('v'.$i.'@example.org'), ConsentSource::Preferences, 'No.', $this->at('09:00'));
        }

        self::assertSame(1_000, $this->service->purgeConsents($later));
    }

    private function remindedToken(): string
    {
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $this->at('10:00'));
        $this->service->sweep($this->at('12:00'));

        return $this->sender->sent[0]->reopenToken;
    }

    private function consent(string $address): void
    {
        $this->consents->give(EmailAddress::fromString($address), ConsentSource::Checkout, 'Remind me of my cart by email; I may unsubscribe at any time.', $this->at('08:00'));
    }

    private function giveConsent(string $time): void
    {
        $this->consents->give(EmailAddress::fromString('ann@example.org'), ConsentSource::Checkout, 'Remind me again.', $this->at($time));
    }

    private function withdrawConsent(string $time): void
    {
        $this->consents->withdraw(EmailAddress::fromString('ann@example.org'), ConsentSource::Preferences, 'Reminders turned off.', $this->at($time));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08T'.$time.':00Z');
    }

    public function testTheDelayLastsItsLengthWhenTheClocksGoBack(): void
    {
        $end = new DateTimeImmutable('2026-11-01T01:30:00-05:00')->setTimezone(new DateTimeZone('America/Toronto'));
        $this->service->watch($this->orders->cart('C-1'), 'ann@example.org', $end->setTimestamp($end->getTimestamp() - 7_201));
        $this->service->watch($this->orders->cart('C-2'), 'ann@example.org', $end->setTimestamp($end->getTimestamp() - 7_199));

        self::assertCount(1, $this->service->sweep($end, 10)->sent);
    }
}
