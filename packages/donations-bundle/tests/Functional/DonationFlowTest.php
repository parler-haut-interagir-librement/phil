<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Application\Refunds;
use Phil\CommerceBundle\Domain\Exception\UnknownSellable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Refund\RefundState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionStarted;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Domain\Subscription\SubscriptionState;
use Phil\DonationsBundle\Application\Donor;
use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Application\Pledges;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy;
use Phil\DonationsBundle\PhilDonationsBundle;
use Phil\DonationsBundle\Tests\Functional\App\ReceiptTable;
use Phil\DonationsBundle\Tests\Functional\App\TestKernel;
use Phil\DonationsBundle\Tests\Unit\Fixture\Donors;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\Debug\TraceableEventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Mailer\EventListener\MessageLoggerListener;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * Gifts through the container of a shop: chosen, paid by cheque, thanked, receipted, refunded and forgotten.
 */
#[CoversClass(PhilDonationsBundle::class)]
final class DonationFlowTest extends TestCase
{
    use NeedsAKernel;

    private TestKernel $kernel;

    private ContainerInterface $services;

    #[Override]
    protected function setUp(): void
    {
        self::skipWithoutAKernel();
        // Each test boots its own.
        $this->kernel = new TestKernel();
        $this->services = new Container();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        new Filesystem()->remove(sys_get_temp_dir().'/phil-donations-bundle-test');
    }

    public function testATributeFromTheCartToTheMails(): void
    {
        $this->boot(['tax_receipts' => ['attach_pdf' => true, 'charity' => TestKernel::CHARITY]]);
        $order = $this->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'memory', 'tribute_name' => 'Jeanne', 'tribute_notify' => 'famille@example.org', 'message' => 'Un secret'], 'donation_tip:general' => ['amount' => '250']]);
        self::assertSame(2_750, $order->total()->minorUnits);
        $this->pay($order);

        self::assertEquals([new SendThankYou('A-1#1'), new SendTributeNotice('A-1#1'), new IssueTaxReceipt('A-1#1')], $this->waiting());
        self::assertDoesNotMatchRegularExpression('/ada|jeanne|famille|secret/i', serialize($this->waiting()), "The queue holds nobody's data.");

        $this->work();
        $mails = $this->mails();
        self::assertSame(['ada@example.org', 'famille@example.org', 'ada@example.org'], array_map(static fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $mails));
        self::assertSame('Thank you for your donation to General fund', $mails[0]->getSubject());
        self::assertSame('dons@example.org', $mails[0]->getFrom()[0]->getAddress());
        self::assertSame('%PDF-2026-1', $mails[2]->getAttachments()[0]->getBody());
        self::assertSame([1], $this->receipts()->numbers());
        self::assertSame(2_500, $this->receipts()->find('2026-1')?->donation->amount->minorUnits, 'Never the tip.');

        $donation = $this->donation('A-1#1');
        self::assertSame(['Jeanne', null, 'Un secret', '2026-1'], [$donation->tribute?->name, $donation->tribute?->notify, $donation->message, $donation->taxReceipt()]);
    }

    public function testAReceiptThatFailsAfterItsNumberUndoesEverything(): void
    {
        $this->boot(['tax_receipts' => ['charity' => TestKernel::CHARITY], 'emails' => ['thank_you' => false, 'tribute_notice' => false]]);
        $this->pay($this->order('A-1', ['donation:general:one_time' => ['amount' => '2500']]));
        self::assertEquals([new IssueTaxReceipt('A-1#1')], $this->waiting());
        $this->receipts()->isFull = true;

        try {
            $this->handle(new IssueTaxReceipt('A-1#1'));
            self::fail('The failure was kept.');
        } catch (HandlerFailedException $handlerFailedException) {
            self::assertInstanceOf(RuntimeException::class, $handlerFailedException->getPrevious());
        }

        self::assertSame([], $this->receipts()->numbers(), 'The number is given back.');
        self::assertNull($this->donation('A-1#1')->taxReceipt());

        $this->receipts()->isFull = false;
        $this->handle(new IssueTaxReceipt('A-1#1'));
        self::assertSame([1], $this->receipts()->numbers());
    }

    public function testOneReceiptForTheYear(): void
    {
        $this->boot(['tax_receipts' => ['period' => 'year', 'charity' => TestKernel::CHARITY], 'emails' => ['thank_you' => false]]);

        foreach (['A-1', 'A-2'] as $number) {
            $this->pay($this->order($number, ['donation:general:one_time' => ['amount' => '2500']]));
        }

        self::assertSame([], $this->waiting(), 'No receipt leaves with a gift.');

        $command = new CommandTester(new Application($this->kernel)->find('phil:donations:tax-receipts'));
        self::assertSame(2, $command->execute(['year' => '2026']), 'The year is not over.');
        $this->clock()->modify('2027-01-15T10:00:00Z');
        self::assertSame(0, $command->execute([]));
        self::assertEquals([new IssueYearlyTaxReceipt('A-1#1')], $this->waiting());

        $this->work();
        self::assertSame(['2026-1', '2026-1'], [$this->donation('A-1#1')->taxReceipt(), $this->donation('A-2#1')->taxReceipt()]);
        self::assertSame([2026, 5_000], [$this->receipts()->find('2026-1')?->donation->received, $this->receipts()->find('2026-1')?->donation->amount->minorUnits]);
        self::assertCount(1, $this->mails());
        $command->execute([]);
        self::assertSame([], $this->waiting());
    }

    /**
     * The event of a refund comes before the refund is committed.
     */
    public function testRefundsInPartThenInFull(): void
    {
        $this->boot();
        $order = $this->order('A-1', ['donation:general:one_time' => ['amount' => '2500'], 'donation:drive:one_time' => ['amount' => '1500'], 'donation_tip:general' => ['amount' => '1000']]);
        $payment = $this->pay($order);

        foreach ([1_000 => [2_000, 1_200], 4_000 => [0, 0]] as $amount => $left) {
            $this->manager()->wrapInTransaction(function () use ($payment, $amount): void {
                $refunds = $this->service(Refunds::class);
                $refund = $refunds->grant($payment, Gifts::money($amount), 'Changed their mind', 'admin', $this->clock()->now());

                if (RefundState::Granted === $refund->state()) {
                    $refunds->execute($refund, 'admin', $this->clock()->now());
                }
            });

            self::assertSame($left, array_map(static fn (Donation $donation): int => $donation->net()->minorUnits, $this->service(DonationRepository::class)->ofOrder('A-1')));
        }
    }

    public function testAMonthlyGiftFollowedByItsSubscription(): void
    {
        $this->boot();
        $this->pay($this->order('A-1', ['donation:general:monthly' => ['amount' => '1500', 'anonymous' => 'yes']]));
        $this->manager()->clear();

        $pledge = $this->pledge('A-1');
        self::assertSame([], $this->service(Pledges::class)->due(new DateTimeImmutable('2028-01-01')));
        $subscriptions = $this->service(Subscriptions::class);

        foreach (['2027-01-02' => 'B-1', '2027-02-02' => 'B-2'] as $day => $number) {
            $at = new DateTimeImmutable($day.'T10:00:00Z');
            $this->clock()->modify($at->format(\DATE_ATOM));
            $due = $subscriptions->sweep($at);
            self::assertCount(1, $due);
            $order = $subscriptions->order($due[0], $number, null, $at);
            self::assertSame(1_500, $order->total()->minorUnits);
            $this->service(OrderRepository::class)->add($order);
            $this->pay($order, placed: true);
            $subscriptions->paid($due[0], $number, $at);
            $this->manager()->flush();
            $this->manager()->clear();
        }

        self::assertSame(3, $this->pledge('A-1')->charges());
        $gifts = $this->service(DonationRepository::class)->ofCustomer('customer-1');
        self::assertSame([['A-1#1', $pledge->id, true], ['B-1#1', $pledge->id, true], ['B-2#1', $pledge->id, true]], array_map(static fn (Donation $donation): array => [$donation->id, $donation->pledge, $donation->anonymous], $gifts));

        $this->service(Pledges::class)->cancel($pledge->id, $this->clock()->now());
        $this->manager()->flush();
        self::assertSame([], $subscriptions->sweep(new DateTimeImmutable('2027-03-02T10:00:00Z')));
        self::assertSame(SubscriptionState::Ended, $this->service(SubscriptionRepository::class)->find((string) $pledge->subscription())?->state());
        self::assertSame(PledgeStatus::Cancelled, $this->pledge('A-1')->status());
    }

    /**
     * Given on 1 March at 23:30 in Toronto, paused and resumed after the clocks went forward: the month already paid
     * is charged by one subscription, once.
     */
    public function testAPledgePausedAndResumedInTheMonthPaid(): void
    {
        $this->boot();
        $this->clock()->modify('2027-03-02T04:30:00Z');
        $opened = 0;
        $this->listen(SubscriptionStarted::class, static function () use (&$opened): void {
            ++$opened;
        });
        $this->pay($this->order('A-1', ['donation:general:monthly' => ['amount' => '1500']]));
        $this->manager()->clear();
        $pledge = $this->pledge('A-1');
        $subscription = $pledge->subscription();

        $this->service(Pledges::class)->pause($pledge->id, new DateTimeImmutable('2027-03-05T10:00:00Z'));
        $this->manager()->flush();
        $this->manager()->clear();
        self::assertSame(PledgeStatus::Paused, $this->pledge('A-1')->status());
        self::assertTrue($this->service(SubscriptionRepository::class)->find((string) $subscription)?->cancelsAtPeriodEnd());

        $this->service(Pledges::class)->resume($pledge->id, new DateTimeImmutable('2027-03-20T10:00:00Z'));
        $this->manager()->flush();
        $this->manager()->clear();
        self::assertSame([PledgeStatus::Active, $subscription], [$this->pledge('A-1')->status(), $this->pledge('A-1')->subscription()]);
        self::assertSame(0, $opened, 'The welcome of a subscription is not for a donor.');

        $subscriptions = $this->service(Subscriptions::class);
        self::assertSame([], $subscriptions->sweep(new DateTimeImmutable('2027-04-01T03:00:00Z')));
        self::assertCount(1, $subscriptions->sweep(new DateTimeImmutable('2027-04-03T00:00:00Z')));
    }

    /**
     * The offer behind a pledge is not one a visitor may subscribe to.
     */
    public function testTheOfferOfAPledgeIsNotSold(): void
    {
        $this->boot();
        $this->pay($this->order('A-1', ['donation:general:monthly' => ['amount' => '1500']]));

        $this->expectException(UnknownSellable::class);
        $this->order('B-1', ['offer:donation-'.$this->pledge('A-1')->id => []]);
    }

    public function testTheMonthsLeftToTheApplication(): void
    {
        $this->boot(['subscriptions' => false]);
        $this->pay($this->order('A-1', ['donation:general:monthly' => ['amount' => '1500']]));

        self::assertNull($this->pledge('A-1')->subscription());
        self::assertCount(1, $this->service(Pledges::class)->due(new DateTimeImmutable('2027-01-03')));
    }

    public function testAPersonErasedThroughThePrivacyBundle(): void
    {
        $this->boot();
        $this->pay($this->order('A-1', ['donation:general:monthly' => ['amount' => '1500']]));
        $subscription = (string) $this->pledge('A-1')->subscription();

        $this->service(DonationsPrivacy::class)->erase(DataSubject::fromString('customer-1'));
        $this->manager()->clear();

        self::assertNull($this->donation('A-1#1')->customer);
        self::assertSame([null, PledgeStatus::Cancelled], [$this->pledge('A-1')->customer, $this->pledge('A-1')->status()]);
        self::assertTrue($this->service(SubscriptionRepository::class)->find($subscription)?->cancelsAtPeriodEnd());
    }

    public function testTheMailsInFrench(): void
    {
        $this->boot();
        $this->service(Donors::class)->donor = new Donor('ada@example.org', 'Ada', 'fr-CA');
        $this->pay($this->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'tribute_name' => 'J.Robert', 'tribute_notify' => 'famille@example.org']]));
        $this->work();

        self::assertSame(["Merci de votre don\u{a0}: General fund", 'Un don en hommage à J. Robert'], array_map(static fn (Email $mail): ?string => $mail->getSubject(), $this->mails()));
    }

    /**
     * @param array<string, mixed> $donations
     */
    private function boot(array $donations = []): void
    {
        $this->kernel = new TestKernel($donations + ['donors' => Donors::class]);
        $this->kernel->boot();

        $services = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $services);
        $this->services = $services;
        new SchemaTool($this->manager())->createSchema($this->manager()->getMetadataFactory()->getAllMetadata());
        $this->receipts()->create();
    }

    /**
     * @param array<string, array<string, string>> $lines
     */
    private function order(string $number, array $lines): Order
    {
        $order = Order::open($number, Gifts::money(0)->currency);
        $order->assignCustomer('customer-1');

        foreach ($lines as $reference => $options) {
            $this->service(OrderModifier::class)->add($order, SellableReference::fromValue($reference), 1, PricingContext::of(1, $this->clock()->now()), LineConfiguration::of(array_map(OptionValue::chosen(...), $options)));
        }

        $this->service(OrderRepository::class)->add($order);

        return $order;
    }

    private function pay(Order $order, bool $placed = false): Payment
    {
        $now = $this->clock()->now();

        if (!$placed) {
            $this->service(OrderModifier::class)->place($order, $now);
        }

        $this->manager()->flush();
        $payment = $this->service(Payments::class)->declareOffline($order, 'cheque', $now);
        $this->manager()->flush();
        $this->service(Payments::class)->confirmOffline($order, $payment, $now);
        $this->manager()->flush();

        return $payment;
    }

    /**
     * @param class-string $event
     */
    private function listen(string $event, callable $listener): void
    {
        $dispatcher = $this->services->get('event_dispatcher');
        self::assertInstanceOf(TraceableEventDispatcher::class, $dispatcher);
        $dispatcher->addListener($event, $listener);
    }

    private function work(): void
    {
        while ([] !== $messages = $this->waiting()) {
            $this->transport()->reset();
            array_map($this->handle(...), $messages);
        }
    }

    private function handle(object $message): void
    {
        $this->service(MessageBusInterface::class)->dispatch(new Envelope($message, [new ReceivedStamp('async')]));
    }

    /**
     * @return list<object>
     */
    private function waiting(): array
    {
        return array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), array_values($this->transport()->getSent()));
    }

    private function transport(): InMemoryTransport
    {
        $transport = $this->services->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /**
     * @return list<Email>
     */
    private function mails(): array
    {
        $logger = $this->services->get('mailer.message_logger_listener');
        self::assertInstanceOf(MessageLoggerListener::class, $logger);

        return array_values(array_filter($logger->getEvents()->getMessages(), static fn (object $message): bool => $message instanceof Email));
    }

    private function donation(string $id): Donation
    {
        return $this->service(DonationRepository::class)->find($id) ?? self::fail('No gift is stored as '.$id.'.');
    }

    private function pledge(string $order): Pledge
    {
        return $this->service(PledgeRepository::class)->find(Pledge::idFor($order, 'general')) ?? self::fail('No pledge.');
    }

    private function receipts(): ReceiptTable
    {
        return $this->service(ReceiptTable::class);
    }

    private function clock(): MockClock
    {
        $clock = $this->services->get('clock');
        self::assertInstanceOf(MockClock::class, $clock);

        return $clock;
    }

    private function manager(): EntityManagerInterface
    {
        return $this->service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = $this->services->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
