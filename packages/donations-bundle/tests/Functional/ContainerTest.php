<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Functional;

use LogicException;
use Override;
use Phil\DonationsBundle\Application\Goals;
use Phil\DonationsBundle\Application\Pledges;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServices;
use Phil\DonationsBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\PhilDonationsBundle;
use Phil\DonationsBundle\Tests\Functional\App\TestKernel;
use Phil\DonationsBundle\Tests\Unit\Fixture\Donors;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The container of an application that has some of the optional packages and not the others.
 */
#[CoversClass(PhilDonationsBundle::class)]
#[CoversClass(OptionalServices::class)]
#[CoversClass(OptionalServicesPass::class)]
final class ContainerTest extends TestCase
{
    use NeedsAKernel;

    #[Override]
    protected function setUp(): void
    {
        self::skipWithoutAKernel();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        new Filesystem()->remove(sys_get_temp_dir().'/phil-donations-bundle-test');
    }

    #[DataProvider('applications')]
    public function testTheContainerCompiles(string $environment, bool $recordsGifts, bool $sendsMails): void
    {
        $container = $this->boot(['donors' => Donors::class], $environment);

        self::assertInstanceOf(Goals::class, $container->get(Goals::class));
        self::assertInstanceOf(Pledges::class, $container->get(Pledges::class));
        $tests = $container->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $tests);
        self::assertSame([$recordsGifts, $sendsMails, $sendsMails], [$tests->has(DonationPurchases::class), $tests->has(SendThankYouHandler::class), $tests->has(SendTributeNoticeHandler::class)]);
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function applications(): iterable
    {
        yield 'everything' => ['test', true, true];
        yield 'without commerce' => ['no_commerce', false, true];
        yield 'without subscriptions' => ['no_subscriptions', true, true];
        yield 'without Messenger' => ['no_messenger', true, false];
        yield 'without the Mailer' => ['no_mailer', true, false];
        yield 'without the translator' => ['bare', false, false];
        yield 'without privacy' => ['no_privacy', true, true];
    }

    /**
     * @param array<string, mixed>                                       $receipts
     * @param class-string<LogicException|InvalidConfigurationException> $refusal
     */
    #[DataProvider('receiptsRefused')]
    public function testTaxReceiptsThatCannotBeIssuedStopTheContainer(?string $donors, array $receipts, string $environment, string $refusal, string $message): void
    {
        $this->expectException($refusal);
        $this->expectExceptionMessageIsOrContains($message);

        $this->boot(['donors' => $donors, 'tax_receipts' => $receipts], $environment);
    }

    /**
     * @return iterable<string, array{?string, array<string, mixed>, string, class-string<LogicException|InvalidConfigurationException>, string}>
     */
    public static function receiptsRefused(): iterable
    {
        $receipts = ['charity' => TestKernel::CHARITY];

        yield 'no directory' => [null, $receipts, 'test', LogicException::class, 'phil_donations.donors'];
        yield 'no worker' => [Donors::class, $receipts, 'no_messenger', LogicException::class, 'enable "framework.messenger"'];
        yield 'no charity' => [Donors::class, ['enabled' => true], 'test', InvalidConfigurationException::class, 'The tax receipts name the charity that issues them'];
        yield 'an unknown fund' => [Donors::class, ['funds' => ['other']] + $receipts, 'test', LogicException::class, 'funds that are not configured: other.'];
        yield 'a registration number' => [Donors::class, ['charity' => ['registration_number' => '1234'] + TestKernel::CHARITY], 'test', InvalidConfigurationException::class, 'nine digits, "RR" and four digits'];
        yield 'a time zone' => [Donors::class, ['charity' => ['time_zone' => 'Mars/Olympus'] + TestKernel::CHARITY], 'test', InvalidConfigurationException::class, 'is not a time zone'];
        yield 'a period' => [Donors::class, ['period' => 'month'] + $receipts, 'test', InvalidConfigurationException::class, 'period'];
    }

    /**
     * @param array<string, mixed> $donations
     */
    private function boot(array $donations, string $environment): ContainerInterface
    {
        $kernel = new TestKernel($donations, $environment);
        $kernel->boot();

        return $kernel->getContainer();
    }
}
