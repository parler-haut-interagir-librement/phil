<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Tests\Functional;

use Override;
use Phil\ContactFormBundle\Application\ContactMessage;
use Phil\ContactFormBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\ContactFormBundle\Infrastructure\Mailer\ContactMailer;
use Phil\ContactFormBundle\Tests\Functional\App\SentMessages;
use Phil\ContactFormBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * One sender for the whole site: without `sender`, a message takes the Mailer's global `From` header,
 * `framework.mailer.headers.From`, whether the application names one DSN or several transports.
 */
#[CoversClass(GlobalSenderPass::class)]
#[CoversClass(ContactMailer::class)]
final class GlobalSenderTest extends KernelTestCase
{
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
        yield 'a sender of the bundle' => ['test', 'contact@example.com'];
        yield 'the global From, one DSN' => ['global_from', 'site@example.com'];
        yield 'the global From, named transports' => ['global_from_transports', 'site@example.com'];
    }

    #[DataProvider('environments')]
    public function testTheMessageIsSentFromTheSender(string $environment, string $from): void
    {
        self::bootKernel(['environment' => $environment]);
        $message = new ContactMessage();
        $message->name = 'Ada Lovelace';
        $message->email = 'ada@example.com';
        $message->subject = 'Une soumission';
        $message->message = 'Une soumission pour douze exemplaires.';

        $mailer = self::getContainer()->get(ContactMailer::class);
        self::assertInstanceOf(ContactMailer::class, $mailer);
        $mailer->send($message, 'fr');

        $sent = self::getContainer()->get(SentMessages::class);
        self::assertInstanceOf(SentMessages::class, $sent);
        self::assertCount(1, $sent->messages);
        $email = $sent->messages[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame([$from], array_map(static fn (Address $address): string => $address->getAddress(), $email->getFrom()));
        self::assertSame(['ada@example.com'], array_map(static fn (Address $address): string => $address->getAddress(), $email->getReplyTo()));
    }

    public function testWithoutAnySenderTheKernelDoesNotBoot(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_contact_form.sender is not set and the Mailer adds no "From" header');

        self::bootKernel(['environment' => 'no_sender']);
    }
}
