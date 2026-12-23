<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Tests\Unit;

use LogicException;
use Phil\ContactFormBundle\Application\ConfiguredRecipients;
use Phil\ContactFormBundle\Application\Recipients;
use Phil\ContactFormBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\ContactFormBundle\Infrastructure\Form\ConsentRequest;
use Phil\ContactFormBundle\Infrastructure\Form\ContactFormType;
use Phil\ContactFormBundle\Infrastructure\Http\ContactFormController;
use Phil\ContactFormBundle\Infrastructure\Mailer\ContactMailer;
use Phil\ContactFormBundle\PhilContactFormBundle;
use Phil\SpamProtectionBundle\PhilSpamProtectionBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilContactFormBundle::class)]
final class PhilContactFormBundleTest extends TestCase
{
    private const array CONFIG = ['sender' => 'contact@example.com', 'recipients' => ['info@example.com']];

    public function testTheExtensionAliasIsPhilContactForm(): void
    {
        self::assertSame('phil_contact_form', $this->extension()->getAlias());
        self::assertSame('@PhilContactForm/contact.html.twig', PhilContactFormBundle::TEMPLATE);
    }

    public function testTheServicesAreRegistered(): void
    {
        $container = $this->load([self::CONFIG]);

        self::assertSame(['service_container', ConfiguredRecipients::class, ContactFormType::class, ContactMailer::class, ContactFormController::class], array_keys($container->getDefinitions()));
        self::assertSame(ConfiguredRecipients::class, (string) $container->getAlias(Recipients::class));
        self::assertSame([['info@example.com']], $container->getDefinition(ConfiguredRecipients::class)->getArguments());
        self::assertTrue($container->getDefinition(ContactFormType::class)->hasTag('form.type'));
        self::assertSame([null], $container->getDefinition(ContactFormType::class)->getArguments());

        $mailer = $container->getDefinition(ContactMailer::class)->getArguments();
        self::assertEquals([new Reference('mailer.transports'), new Reference(Recipients::class), 'contact@example.com', ''], $mailer);

        $controller = $container->getDefinition(ContactFormController::class);
        self::assertEquals([new Reference('form.factory'), new Reference(ContactMailer::class), new Reference('twig'), new Reference('logger'), PhilContactFormBundle::TEMPLATE], $controller->getArguments());
        self::assertTrue($controller->hasTag('controller.service_arguments'));
        self::assertTrue($controller->isPublic());
    }

    public function testTheConsentAskedForIsWired(): void
    {
        $container = $this->load([[...self::CONFIG, 'consent' => ['text' => 'contact.offers']]]);

        self::assertEquals([new Reference(ConsentRequest::class)], $container->getDefinition(ContactFormType::class)->getArguments());
        self::assertEquals(['contact.offers', '1', new Reference('translator'), new Reference('request_stack'), new Reference('clock')], $container->getDefinition(ConsentRequest::class)->getArguments());
        self::assertSame('2026-12', $this->load([[...self::CONFIG, 'consent' => ['text' => 'contact.offers', 'version' => '2026-12']]])->getDefinition(ConsentRequest::class)->getArgument(1));
    }

    public function testThePrefixAndTheTemplateAreTaken(): void
    {
        $container = $this->load([[...self::CONFIG, 'subject_prefix' => '[Contact] ', 'template' => 'contact.html.twig']]);

        self::assertSame('[Contact] ', $container->getDefinition(ContactMailer::class)->getArgument(3));
        self::assertSame('contact.html.twig', $container->getDefinition(ContactFormController::class)->getArgument(4));
    }

    public function testWithoutSenderTheMailerTakesNone(): void
    {
        self::assertNull($this->load([['recipients' => ['info@example.com']]])->getDefinition(ContactMailer::class)->getArgument(2));
        self::assertNull($this->load([['sender' => null, 'recipients' => ['info@example.com']]])->getDefinition(ContactMailer::class)->getArgument(2));
        self::assertSame('contact@exemple.québec', $this->load([['sender' => 'contact@exemple.québec', 'recipients' => ['info@exemple.québec']]])->getDefinition(ContactMailer::class)->getArgument(2));
    }

    public function testTheBundleChecksTheGlobalSender(): void
    {
        $container = new ContainerBuilder();
        new PhilContactFormBundle()->build($container);

        self::assertContains(GlobalSenderPass::class, array_map(get_class(...), $container->getCompilerPassConfig()->getBeforeOptimizationPasses()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badConfigs(): iterable
    {
        yield 'a sender that is no address' => [['sender' => 'contact', 'recipients' => ['info@example.com']], 'The sender is an email address: "contact".'];
        yield 'a sender that is no text' => [['sender' => 12, 'recipients' => ['info@example.com']], 'The sender is an email address: 12.'];
        yield 'no recipients' => [['sender' => 'contact@example.com'], 'The child config "recipients" under "phil_contact_form" must be configured'];
        yield 'empty recipients' => [['sender' => 'contact@example.com', 'recipients' => []], 'should have at least 1 element'];
        yield 'a recipient that is no address' => [['sender' => 'contact@example.com', 'recipients' => ['info']], 'A recipient is an email address: "info".'];
        yield 'a quoted recipient' => [['sender' => 'contact@example.com', 'recipients' => ['"in fo"@example.com']], 'A recipient is an email address: "\\"in fo\\"@example.com".'];
        yield 'a sender with a space around it' => [['sender' => 'contact@example.com ', 'recipients' => ['info@example.com']], 'The sender is an email address: "contact@example.com ".'];
        yield 'a blank consent' => [[...self::CONFIG, 'consent' => ['text' => ' ']], 'A consent is asked for in words: " ".'];
        yield 'an empty version' => [[...self::CONFIG, 'consent' => ['text' => 'Yes', 'version' => '']], 'cannot contain an empty value'];
        yield 'an empty template' => [[...self::CONFIG, 'template' => ''], 'cannot contain an empty value'];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigs')]
    public function testABadConfigurationIsRefused(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->load([$config]);
    }

    public function testTheSpamProtectionBundleIsRequired(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new PhilSpamProtectionBundle()->getContainerExtension() ?? throw new LogicException());

        $extension = $this->extension();
        $container->registerExtension($extension);
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);
        self::assertSame([], $container->getExtensionConfig('framework'));

        $container->registerExtension(new FrameworkExtension());
        $extension->prepend($container);
        self::assertSame([['csrf_protection' => ['stateless_token_ids' => ['phil_contact_form']]]], $container->getExtensionConfig('framework'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('PhilContactFormBundle protects its form with PhilSpamProtectionBundle, from phil/spam-protection-bundle: register it too.');

        $extension->prepend(new ContainerBuilder());
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilContactFormBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }
}
