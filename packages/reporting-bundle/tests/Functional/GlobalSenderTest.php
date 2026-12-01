<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Functional;

use Override;
use Phil\ReportingBundle\Application\Message\RunScheduledReport;
use Phil\ReportingBundle\Infrastructure\Delivery\MailDelivery;
use Phil\ReportingBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\ReportingBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * One sender for the whole site: without `mail.from`, a mailed report takes the Mailer's global `From` header,
 * `framework.mailer.headers.From`, whether the application names one DSN or several transports.
 */
#[CoversClass(GlobalSenderPass::class)]
#[CoversClass(MailDelivery::class)]
final class GlobalSenderTest extends KernelTestCase
{
    use MailerAssertionsTrait;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        if (!ContainerBuilder::willBeAvailable('symfony/event-dispatcher', EventDispatcher::class, ['symfony/dependency-injection'])) {
            self::markTestSkipped('The event dispatcher is installed for development only: no kernel can boot.');
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function environments(): iterable
    {
        yield 'a sender of the bundle' => ['test', 'reports@example.com'];
        yield 'the global From, one DSN' => ['global_from', 'site@example.com'];
        yield 'the global From, named transports' => ['global_from_transports', 'site@example.com'];
    }

    #[DataProvider('environments')]
    public function testTheReportIsMailedFromTheSender(string $environment, string $from): void
    {
        self::bootKernel(['environment' => $environment]);
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new RunScheduledReport('monthly_members'));

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([$from], array_map(static fn (Address $address): string => $address->getAddress(), $email->getFrom()));
        self::assertSame('ada@example.com', $email->getTo()[0]->getAddress());
    }

    public function testWithoutAnySenderTheKernelDoesNotBoot(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_reporting.mail.from is not set and the Mailer adds no "From" header');

        self::bootKernel(['environment' => 'no_sender']);
    }
}
