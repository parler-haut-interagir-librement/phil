<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Infrastructure\DependencyInjection;

use Phil\PrivacyBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\PrivacyBundle\Infrastructure\Mailer\MailerGuestLinkSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mime\Header\Headers;

#[CoversClass(GlobalSenderPass::class)]
final class GlobalSenderPassTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, Definition|Reference|null}>
     */
    public static function accepted(): iterable
    {
        yield 'a sender of its own' => ['privacy@example.org', null];
        yield 'the global From' => [null, self::headers(['X-Site' => 'shop', 'From' => 'site@example.com'])];
        yield 'the global from, in any case' => [null, self::headers(['from' => 'site@example.com'])];
        yield 'headers of a service the bundle cannot read' => [null, new Reference('app.headers')];
    }

    #[DataProvider('accepted')]
    public function testASenderIsFound(?string $sender, Definition|Reference|null $headers): void
    {
        $container = $this->container($sender, $headers);

        new GlobalSenderPass()->process($container);

        self::assertTrue($container->hasDefinition(MailerGuestLinkSender::class));
    }

    public function testWithoutTheMailerServiceThereIsNothingToCheck(): void
    {
        $container = new ContainerBuilder();

        new GlobalSenderPass()->process($container);

        self::assertFalse($container->hasDefinition(MailerGuestLinkSender::class));
    }

    /**
     * @return iterable<string, array{Definition|null}>
     */
    public static function refused(): iterable
    {
        yield 'no global header' => [null];
        yield 'global headers without From' => [self::headers(['Reply-To' => 'site@example.com', 'X-From' => 'site@example.com'])];
        yield 'From named by another call' => [new Definition(Headers::class)->addMethodCall('remove', ['From'])->addMethodCall('addHeader', [new Reference('app.name'), 'site@example.com'])];
    }

    #[DataProvider('refused')]
    public function testWithoutAnySenderTheBuildFails(?Definition $headers): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('phil_privacy.guest_requests.from is not set and the Mailer adds no "From" header: name the sender of the site once under framework.mailer.headers.From, or under phil_privacy.guest_requests.from, or a service of your own under guest_requests.sender.');

        new GlobalSenderPass()->process($this->container(null, $headers));
    }

    public function testTheListenerIsTheMailers(): void
    {
        self::assertSame('mailer.message_listener', GlobalSenderPass::MESSAGE_LISTENER);
    }

    private function container(?string $sender, Definition|Reference|null $headers): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(MailerGuestLinkSender::class, MailerGuestLinkSender::class)->setArguments([new Reference('mailer.transports'), new Reference('twig'), new Reference('router'), $sender]);
        if (null !== $headers) {
            $container->register(GlobalSenderPass::MESSAGE_LISTENER)->setArguments([$headers]);
        }

        return $container;
    }

    /**
     * @param array<string, string> $values
     */
    private static function headers(array $values): Definition
    {
        $headers = new Definition(Headers::class);
        foreach ($values as $name => $value) {
            $headers->addMethodCall('addHeader', [$name, \in_array(strtolower($name), ['from', 'reply-to'], true) ? [$value] : $value]);
        }

        return $headers;
    }
}
