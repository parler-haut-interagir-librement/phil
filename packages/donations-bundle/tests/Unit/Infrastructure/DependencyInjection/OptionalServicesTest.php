<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\DependencyInjection;

use LogicException;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Domain\Event\SubscriptionEnded;
use Phil\CommerceSubscriptionBundle\Domain\Repository\OfferRepository;
use Phil\CommerceSubscriptionBundle\Domain\Repository\SubscriptionRepository;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Message\IssueTaxReceipt;
use Phil\DonationsBundle\Application\Message\IssueYearlyTaxReceipt;
use Phil\DonationsBundle\Application\Message\SendThankYou;
use Phil\DonationsBundle\Application\Message\SendTributeNotice;
use Phil\DonationsBundle\Application\Port\DonorDirectory;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Contract\FundRepository;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Infrastructure\Commerce\PledgeCharges;
use Phil\DonationsBundle\Infrastructure\Console\TaxReceiptsCommand;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServices;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\DonationsBundle\Infrastructure\Mailer\DonationMail;
use Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps;
use Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy;
use Phil\DonationsBundle\Infrastructure\Privacy\TributeAddressPurger;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\Charity;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueYearlyTaxReceiptHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptIssuer;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\TaxReceiptRecipients;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\YearlyTaxReceipts;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionBilling;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionCharges;
use Phil\DonationsBundle\Infrastructure\Subscription\SubscriptionEndings;
use Phil\DonationsBundle\PhilDonationsBundle;
use Phil\ReceiptEmail\Application\DonationReceipts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mime\Address;

#[CoversClass(OptionalServices::class)]
#[CoversClass(OptionalServicesPass::class)]
#[CoversClass(PhilDonationsBundle::class)]
final class OptionalServicesTest extends TestCase
{
    private const array CHARITY = [
        'name' => 'Relief Fund',
        'address' => ['1 Charity Lane', 'Montréal'],
        'registration_number' => '123456789 RR 0001',
        'issued_in' => 'Montréal',
        'signatory' => 'Grace Hopper',
        'time_zone' => 'America/Toronto',
    ];

    private const array EVERYTHING = ['PhilCommerceBundle' => 'x', 'PhilCommerceSubscriptionBundle' => 'x', 'PhilPrivacyBundle' => 'x'];

    #[DataProvider('switches')]
    public function testTheSubscriptions(bool $opens): void
    {
        $container = $this->load(['subscriptions' => $opens, 'tax_category' => 'gift'], self::EVERYTHING);

        $this->assertArguments([new Reference(OfferRepository::class), new Reference(SubscriptionRepository::class), new Reference(Subscriptions::class), new Reference(FundRepository::class), 'gift', $opens], $container->getDefinition(SubscriptionBilling::class)->getArguments());
        self::assertSame([SubscriptionBilling::class, SubscriptionCharges::class], [(string) $container->getAlias(PledgeBilling::class), (string) $container->getAlias(PledgeCharges::class)]);
        $this->assertArguments([new Reference(SubscriptionRepository::class), new Reference(PledgeRepository::class)], $container->getDefinition(SubscriptionCharges::class)->getArguments());
        $this->assertArguments([new Reference(PledgeRepository::class)], $container->getDefinition(SubscriptionEndings::class)->getArguments());
        self::assertSame([['event' => SubscriptionEnded::class, 'method' => '__invoke']], $container->getDefinition(SubscriptionEndings::class)->getTag('kernel.event_listener'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function switches(): iterable
    {
        yield 'opened by the subscriptions' => [true];
        yield 'left to the application' => [false];
    }

    public function testWithoutTheSubscriptionsOrThePrivacyBundle(): void
    {
        $container = $this->load([], ['PhilCommerceBundle' => 'x']);

        self::assertFalse($container->hasDefinition(SubscriptionBilling::class));
        self::assertFalse($container->hasDefinition(DonationsPrivacy::class));
        self::assertFalse($this->load([], ['PhilCommerceSubscriptionBundle' => 'x'])->hasDefinition(SubscriptionBilling::class), 'Never without commerce.');
    }

    public function testThePrivacyRequests(): void
    {
        $container = $this->load([], ['PhilPrivacyBundle' => 'x']);

        $privacy = $container->getDefinition(DonationsPrivacy::class);
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(PledgeRepository::class), new Reference('clock'), $this->optional(PledgeBilling::class), $this->optional('doctrine.orm.entity_manager')], $privacy->getArguments());
        self::assertSame(['phil_privacy.exporter', 'phil_privacy.eraser'], array_keys($privacy->getTags()));
        $purger = $container->getDefinition(TributeAddressPurger::class);
        $this->assertArguments([new Reference(DonationRepository::class)], $purger->getArguments());
        self::assertTrue($purger->hasTag('phil_privacy.retention_purger'));
    }

    public function testTheMails(): void
    {
        $container = $this->load(['donors' => 'app.donors']);

        self::assertSame('app.donors', (string) $container->getAlias(DonorDirectory::class));
        $this->assertArguments([$this->optional('translator'), null, '%kernel.default_locale%'], $container->getDefinition(DonationMail::class)->getArguments());
        $thanks = $container->getDefinition(SendThankYouHandler::class);
        $this->assertArguments(array_map(static fn (string $id): Reference => new Reference($id), [DonationRepository::class, FundRepository::class, DonorDirectory::class, Goals::class, DonationMail::class, 'mailer.mailer', 'clock']), $thanks->getArguments());
        self::assertSame([['handles' => SendThankYou::class]], $thanks->getTag('messenger.message_handler'));
        $notice = $container->getDefinition(SendTributeNoticeHandler::class);
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(FundRepository::class), new Reference(DonationMail::class), new Reference('mailer.mailer'), $this->optional(DonorDirectory::class)], $notice->getArguments());
        self::assertSame([['handles' => SendTributeNotice::class]], $notice->getTag('messenger.message_handler'));
        $followUps = $container->getDefinition(DonationFollowUps::class);
        $this->assertArguments([new Reference('messenger.default_bus'), new Reference(DonationRepository::class), true, true, false, $this->optional('logger')], $followUps->getArguments());
        self::assertSame([['event' => DonationReceived::class, 'method' => '__invoke']], $followUps->getTag('kernel.event_listener'));
        self::assertFalse($container->hasDefinition(IssueTaxReceiptHandler::class));
    }

    public function testTheSenderOfTheMails(): void
    {
        $container = $this->load(['emails' => ['from' => 'Relief Fund <dons@example.org>']]);

        self::assertEquals(new Definition(Address::class, ['Relief Fund <dons@example.org>'])->setFactory([Address::class, 'create']), $container->getDefinition(DonationMail::class)->getArgument(1));
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[DataProvider('mailsLeftOut')]
    public function testTheMailsLeftOut(array $configuration, bool $thanks, bool $notice): void
    {
        $container = $this->load($configuration);

        self::assertSame([$thanks, $notice], [$container->hasDefinition(SendThankYouHandler::class), $container->hasDefinition(SendTributeNoticeHandler::class)]);
        self::assertSame([$thanks, $notice, false], \array_slice($container->getDefinition(DonationFollowUps::class)->getArguments(), 2, 3));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, bool}>
     */
    public static function mailsLeftOut(): iterable
    {
        yield 'no directory of donors' => [[], false, true];
        yield 'no thank-you' => [['donors' => 'app.donors', 'emails' => ['thank_you' => false]], false, true];
        yield 'no notice' => [['donors' => 'app.donors', 'emails' => ['tribute_notice' => false]], true, false];
    }

    public function testTheTaxReceiptsOfEachGift(): void
    {
        $container = $this->load(['donors' => 'app.donors', 'tax_receipts' => ['charity' => self::CHARITY]]);

        self::assertSame(array_values(self::CHARITY), $container->getDefinition(Charity::class)->getArguments());
        $this->assertArguments([new Reference(DonorDirectory::class), new Reference(DonationReceipts::class), new Reference(Charity::class), new Reference('clock'), []], $container->getDefinition(TaxReceiptIssuer::class)->getArguments());
        $handler = $container->getDefinition(IssueTaxReceiptHandler::class);
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(TaxReceiptIssuer::class), new Reference('messenger.default_bus'), false], $handler->getArguments());
        self::assertSame([['handles' => IssueTaxReceipt::class]], $handler->getTag('messenger.message_handler'));
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(DonorDirectory::class), '%kernel.default_locale%'], $container->getDefinition(TaxReceiptRecipients::class)->getArguments());
        self::assertTrue($container->getDefinition(DonationFollowUps::class)->getArgument(4));

        foreach ([IssueYearlyTaxReceiptHandler::class, YearlyTaxReceipts::class, TaxReceiptsCommand::class] as $yearly) {
            self::assertFalse($container->hasDefinition($yearly), $yearly);
        }
    }

    public function testTheTaxReceiptsOfAYear(): void
    {
        $fund = ['title' => 'General fund', 'currency' => 'CAD', 'minimum' => '5', 'maximum' => '10'];
        $container = $this->load(['donors' => 'app.donors', 'funds' => ['general' => $fund, '12' => $fund], 'tax_receipts' => ['period' => 'year', 'attach_pdf' => true, 'funds' => ['general', '12'], 'charity' => self::CHARITY]]);

        self::assertFalse($container->getDefinition(DonationFollowUps::class)->getArgument(4), 'No gift asks for its own.');
        self::assertSame(['general', '12'], $container->getDefinition(TaxReceiptIssuer::class)->getArgument(4));
        self::assertTrue($container->getDefinition(IssueTaxReceiptHandler::class)->getArgument(3));
        $handler = $container->getDefinition(IssueYearlyTaxReceiptHandler::class);
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(TaxReceiptIssuer::class), new Reference('messenger.default_bus'), true], $handler->getArguments());
        self::assertSame([['handles' => IssueYearlyTaxReceipt::class]], $handler->getTag('messenger.message_handler'));
        $this->assertArguments([new Reference(DonationRepository::class), new Reference(TaxReceiptIssuer::class), new Reference(Charity::class), new Reference('messenger.default_bus'), new Reference('clock')], $container->getDefinition(YearlyTaxReceipts::class)->getArguments());
        $this->assertArguments([new Reference(YearlyTaxReceipts::class)], $container->getDefinition(TaxReceiptsCommand::class)->getArguments());
        self::assertTrue($container->getDefinition(TaxReceiptsCommand::class)->hasTag('console.command'));
    }

    public function testTaxReceiptsLeftOff(): void
    {
        foreach ([['enabled' => false], ['enabled' => false, 'funds' => ['other'], 'charity' => self::CHARITY]] as $receipts) {
            self::assertFalse($this->load(['tax_receipts' => $receipts])->hasDefinition(IssueTaxReceiptHandler::class));
        }
    }

    public function testTheFundsOfTheReceiptsMayBeTheApplications(): void
    {
        $container = $this->load(['donors' => 'app.donors', 'tax_receipts' => ['funds' => ['other'], 'charity' => self::CHARITY]]);

        self::assertSame(['other'], $container->getDefinition(TaxReceiptIssuer::class)->getArgument(4));
    }

    /**
     * @param array<string, mixed> $receipts
     */
    #[DataProvider('receiptsRefused')]
    public function testTaxReceiptsRefused(?string $donors, array $receipts, string $message): void
    {
        try {
            $this->load(['donors' => $donors, 'tax_receipts' => $receipts, 'funds' => ['general' => ['title' => 'General fund', 'currency' => 'CAD', 'minimum' => '5', 'maximum' => '10']]]);
            self::fail('The configuration was read.');
        } catch (InvalidConfigurationException|LogicException $refused) {
            self::assertStringContainsString($message, $refused->getMessage());
        }
    }

    /**
     * @return iterable<string, array{?string, array<string, mixed>, string}>
     */
    public static function receiptsRefused(): iterable
    {
        yield 'no directory of donors' => [null, ['charity' => self::CHARITY], 'need phil/receipt-email, symfony/messenger and "phil_donations.donors"'];
        yield 'no charity' => ['app.donors', ['enabled' => true], 'The tax receipts name the charity that issues them: give "charity".'];
        yield 'an unknown fund' => ['app.donors', ['funds' => ['general', 'other', 'more'], 'charity' => self::CHARITY], 'name funds that are not configured: other, more.'];
        yield 'another period' => ['app.donors', ['period' => 'month', 'charity' => self::CHARITY], 'Permissible values: "gift", "year"'];
        yield 'no address' => ['app.donors', ['charity' => ['address' => []] + self::CHARITY], 'should have at least 1 element'];
        yield 'an empty line in the address' => ['app.donors', ['charity' => ['address' => ['']] + self::CHARITY], 'cannot contain an empty value'];
        yield 'an empty fund' => ['app.donors', ['funds' => [''], 'charity' => self::CHARITY], 'cannot contain an empty value'];

        foreach (['name', 'issued_in', 'signatory'] as $key) {
            yield 'an empty '.$key => ['app.donors', ['charity' => [$key => ''] + self::CHARITY], 'cannot contain an empty value'];
        }

        foreach (array_keys(self::CHARITY) as $key) {
            yield 'no '.$key.' at all' => ['app.donors', ['charity' => array_diff_key(self::CHARITY, [$key => true])], \sprintf('"%s"', $key)];
        }

        foreach (['1234', 123456789, 'x123456789 RR 0001', '123456789 RR 0001x', "123456789 RR 0001\n", '123456789 RC 0001'] as $index => $number) {
            yield 'the registration number '.$index => ['app.donors', ['charity' => ['registration_number' => $number] + self::CHARITY], 'nine digits, "RR" and four digits'];
        }

        foreach (['Mars/Olympus', '-05:00', 'EST'] as $zone) {
            yield 'the time zone '.$zone => ['app.donors', ['charity' => ['time_zone' => $zone] + self::CHARITY], 'is not a time zone, such as "America/Toronto"'];
        }
    }

    #[DataProvider('registrationNumbers')]
    public function testTheRegistrationNumbersRead(string $number): void
    {
        $container = $this->load(['donors' => 'app.donors', 'tax_receipts' => ['charity' => ['registration_number' => $number] + self::CHARITY]]);

        self::assertSame($number, $container->getDefinition(Charity::class)->getArgument(2));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function registrationNumbers(): iterable
    {
        yield ['123456789 RR 0001'];
        yield ['123456789RR0001'];
        yield ['123456789 RR0001'];
    }

    public function testAnApplicationWithEverythingKeepsEverything(): void
    {
        $container = $this->processed(['messenger.default_bus', 'mailer.mailer', 'translator.default']);

        self::assertTrue($container->hasDefinition(SendThankYouHandler::class));
        self::assertSame([true, true, false], \array_slice($container->getDefinition(DonationFollowUps::class)->getArguments(), 2, 3));
    }

    /**
     * @param list<string> $services
     */
    #[DataProvider('mailless')]
    public function testWithoutTheMailerOrTheTranslatorNoMailLeaves(array $services): void
    {
        $container = $this->processed($services, ['tax_receipts' => ['charity' => self::CHARITY]]);

        self::assertFalse($container->hasDefinition(SendThankYouHandler::class));
        self::assertFalse($container->hasDefinition(SendTributeNoticeHandler::class));
        self::assertTrue($container->hasDefinition(IssueTaxReceiptHandler::class));
        self::assertSame([false, false, true], \array_slice($container->getDefinition(DonationFollowUps::class)->getArguments(), 2, 3));
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function mailless(): iterable
    {
        yield 'no Mailer' => [['messenger.default_bus', 'translator.default']];
        yield 'the translator that gives the keys back' => [['messenger.default_bus', 'mailer.mailer', 'translator']];
    }

    public function testWithoutMessengerNothingFollowsAGift(): void
    {
        $container = $this->processed([]);

        foreach ([DonationFollowUps::class, SendThankYouHandler::class, SendTributeNoticeHandler::class] as $service) {
            self::assertFalse($container->hasDefinition($service), $service);
        }
    }

    public function testWithoutMessengerTaxReceiptsAreRefused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('enable "framework.messenger"');

        $this->processed(['mailer.mailer', 'translator.default'], ['tax_receipts' => ['charity' => self::CHARITY]]);
    }

    public function testADisabledBundleIsLeftAlone(): void
    {
        $container = new ContainerBuilder();
        $container->register('messenger.default_bus', stdClass::class);
        new OptionalServicesPass()->process($container);

        self::assertSame(['service_container', 'messenger.default_bus'], $container->getServiceIds());
    }

    /**
     * After it, the handlers this pass removes would be wired already.
     */
    public function testThePassRunsBeforeThoseOfTheApplication(): void
    {
        $container = new ContainerBuilder();
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
            }
        });
        new PhilDonationsBundle()->build($container);

        $passes = array_map(static fn (object $pass): string => $pass::class, $container->getCompilerPassConfig()->getBeforeOptimizationPasses());
        $places = array_keys($passes, OptionalServicesPass::class, true);
        $others = array_keys(array_filter($passes, static fn (string $pass): bool => str_contains($pass, '@anonymous')));
        self::assertLessThan($others[0] ?? -1, $places[0] ?? \PHP_INT_MAX);
    }

    /**
     * @param list<string>         $services
     * @param array<string, mixed> $configuration
     */
    private function processed(array $services, array $configuration = []): ContainerBuilder
    {
        $container = $this->load($configuration + ['donors' => 'app.donors']);

        foreach ($services as $service) {
            $container->register($service, stdClass::class);
        }

        new OptionalServicesPass()->process($container);

        return $container;
    }

    /**
     * assertEquals() reads a reference and its identifier as the same.
     *
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $arguments
     */
    private function assertArguments(array $expected, array $arguments): void
    {
        self::assertEquals($expected, $arguments);
        self::assertSame(array_map(get_debug_type(...), $expected), array_map(get_debug_type(...), $arguments));
    }

    private function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }

    /**
     * @param array<string, mixed>  $configuration
     * @param array<string, string> $bundles
     */
    private function load(array $configuration, array $bundles = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        new PhilDonationsBundle()->getContainerExtension()?->load([$configuration], $container);

        return $container;
    }
}
