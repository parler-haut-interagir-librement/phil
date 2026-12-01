<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\EmailTemplatesBundle\Application\Contract\DeliveryResolver;
use Phil\EmailTemplatesBundle\Application\Delivery;
use Phil\EmailTemplatesBundle\Application\EmailComposer;
use Phil\EmailTemplatesBundle\Domain\ValueObject\Site;
use Phil\EmailTemplatesBundle\Domain\ValueObject\TemplateDefinition;
use Phil\EmailTemplatesBundle\Infrastructure\Console\ListTemplatesCommand;
use Phil\EmailTemplatesBundle\Infrastructure\Console\RenderTemplateCommand;
use Phil\EmailTemplatesBundle\Infrastructure\Messenger\MailerRateLimit;
use Phil\EmailTemplatesBundle\Infrastructure\Messenger\SendTemplatedEmail;
use Phil\EmailTemplatesBundle\Infrastructure\Messenger\SendTemplatedEmailHandler;
use Phil\EmailTemplatesBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Messenger\MessageHandler;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;
use Throwable;

#[CoversClass(ListTemplatesCommand::class)]
#[CoversClass(RenderTemplateCommand::class)]
#[CoversClass(SendTemplatedEmailHandler::class)]
#[CoversClass(SendTemplatedEmail::class)]
#[CoversClass(MailerRateLimit::class)]
#[CoversClass(Delivery::class)]
final class ConsoleAndMessengerBoundariesTest extends TestCase
{
    public function testTheListHasItsHeaders(): void
    {
        $tester = new CommandTester(new ListTemplatesCommand(new Stage()->templates));
        $tester->execute([]);

        self::assertMatchesRegularExpression('/\|\s+Key\s+\|\s+Locale\s+\|\s+Origin\s+\|\s+Version\s+\|\s+Draft\s+\|\s+Saved at\s+\|/', $tester->getDisplay());
    }

    public function testTheSegmentsAreGivenOneOptionEach(): void
    {
        $stage = new Stage();
        $command = new RenderTemplateCommand($stage->previews);
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command->run(new ArgvInput(['phil', 'welcome', '--part=text', '--segment=new', '--segment=vip']), $output));
        self::assertStringContainsString('Welcome aboard.', $output->fetch());
        self::assertTrue($command->getDefinition()->getOption('segment')->isArray());
    }

    public function testThePlainTextPartIsTheTextAndNotTheHtml(): void
    {
        $tester = new CommandTester(new RenderTemplateCommand(new Stage()->previews));

        self::assertSame(Command::SUCCESS, $tester->execute(['key' => 'plain', '--part' => 'text']));
        self::assertSame("Code: 7\n", $tester->getDisplay());
    }

    public function testTheSiteOfTheDeliveryIsTheOneRendered(): void
    {
        $stage = new Stage();
        $definition = static fn (string $subject): TemplateDefinition => TemplateDefinition::fromArray(['subject' => $subject, 'body' => '<p>x</p>', 'variables' => ['name' => ['type' => 'string']]]);
        $stage->publish('welcome', 'en', $definition('From the message'), Site::fromString('message'));
        $stage->publish('welcome', 'en', $definition('From the delivery'), Site::fromString('delivery'));

        $mailer = new class implements MailerInterface {
            /** @var list<RawMessage> */
            public array $sent = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $resolver = new class implements DeliveryResolver {
            public function resolve(string $template, string $reference): Delivery
            {
                return new Delivery([new Address('ada@example.com')], [], 'en', [], 'delivery');
            }
        };

        new SendTemplatedEmailHandler($resolver, new EmailComposer($stage->renderer), $mailer)(new SendTemplatedEmail('welcome', 'r-1', 'message'));

        $email = $mailer->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('From the delivery', $email->getSubject());
    }

    public function testATransportPastItsRateLimitHasMessengerRetryTheMessageWithTheLimitersDelay(): void
    {
        $transport = $this->limited(new DateTimeImmutable('+1 hour'));

        foreach ([new Mailer($transport), new Mailer($transport, new MessageBus([new HandleMessageMiddleware(new HandlersLocator([SendEmailMessage::class => [new MessageHandler($transport)]]))]))] as $mailer) {
            try {
                $this->handler($mailer)(new SendTemplatedEmail('welcome', 'r-1'));
                self::fail('Expected a recoverable failure.');
            } catch (RecoverableMessageHandlingException $recoverable) {
                self::assertGreaterThan(3_598_000, $recoverable->getRetryDelay());
                self::assertLessThanOrEqual(3_600_000, $recoverable->getRetryDelay());
                self::assertInstanceOf(RateLimitExceededException::class, $recoverable->getPrevious());
                self::assertSame(0, $recoverable->getCode());
            }
        }
    }

    public function testALimitAlreadyOverWaitsNoLonger(): void
    {
        try {
            $this->handler(new Mailer($this->limited(new DateTimeImmutable('-1 minute'))))(new SendTemplatedEmail('welcome', 'r-1'));
            self::fail('Expected a recoverable failure.');
        } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
            self::assertSame(0, $recoverableMessageHandlingException->getRetryDelay());
            self::assertSame('The rate limit of the mail transport is exceeded.', $recoverableMessageHandlingException->getMessage());
        }
    }

    public function testAnyOtherFailureOfTheMailersHandlerGoesUpAsItIs(): void
    {
        $transport = $this->failing(new TransportException('The transport is down.'));
        $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([SendEmailMessage::class => [static function (): never {
            throw new RecoverableMessageHandlingException('Not the limiter.', previous: new TransportException('Down.'));
        }]]))]);

        try {
            $this->handler(new Mailer($transport, $bus))(new SendTemplatedEmail('welcome', 'r-1'));
            self::fail('Expected the failure of the handler.');
        } catch (HandlerFailedException $handlerFailedException) {
            self::assertInstanceOf(RecoverableMessageHandlingException::class, $handlerFailedException->getPrevious());
        }

        $this->expectException(TransportException::class);

        $this->handler(new Mailer($transport))(new SendTemplatedEmail('welcome', 'r-1'));
    }

    private function handler(MailerInterface $mailer): SendTemplatedEmailHandler
    {
        $stage = new Stage();
        $stage->publish('welcome', 'en', TemplateDefinition::fromArray(['subject' => 'Hello', 'body' => '<p>x</p>', 'variables' => []]));

        $resolver = new class implements DeliveryResolver {
            public function resolve(string $template, string $reference): Delivery
            {
                return new Delivery([new Address('ada@example.com')], [], 'en');
            }
        };

        return new SendTemplatedEmailHandler($resolver, new EmailComposer($stage->renderer), $mailer);
    }

    private function limited(DateTimeImmutable $retryAfter): TransportInterface
    {
        return $this->failing(new RateLimitExceededException(new RateLimit(0, $retryAfter, false, 10)));
    }

    private function failing(Throwable $failure): TransportInterface
    {
        return new readonly class($failure) implements TransportInterface {
            public function __construct(
                private Throwable $failure,
            ) {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                throw $this->failure;
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        };
    }
}
