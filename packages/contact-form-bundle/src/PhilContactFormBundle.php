<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle;

use LogicException;
use Override;
use Phil\ContactFormBundle\Application\ConfiguredRecipients;
use Phil\ContactFormBundle\Application\Recipients;
use Phil\ContactFormBundle\Infrastructure\DependencyInjection\GlobalSenderPass;
use Phil\ContactFormBundle\Infrastructure\Form\ConsentRequest;
use Phil\ContactFormBundle\Infrastructure\Form\ContactFormType;
use Phil\ContactFormBundle\Infrastructure\Http\ContactFormController;
use Phil\ContactFormBundle\Infrastructure\Mailer\ContactMailer;
use Phil\EmailAddress\EmailAddress;
use Phil\EmailAddress\Exception\InvalidEmailAddress;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A "write to us" form: the form type, the mailer, and the controller of the contact page, whose route
 * `config/routes.php` declares.
 *
 * With `consent.text`, the form asks for a consent, and the email of the message carries its proof.
 *
 * The form is protected by `phil/spam-protection-bundle`: register `PhilSpamProtectionBundle` too.
 */
final class PhilContactFormBundle extends AbstractBundle
{
    public const string TEMPLATE = '@PhilContactForm/contact.html.twig';

    #[Override]
    protected string $extensionAlias = 'phil_contact_form';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new GlobalSenderPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $email = static fn (mixed $address): bool => !\is_string($address) || !self::isEmailAddress($address);

        $definition->rootNode()
            ->children()
                ->scalarNode('sender')
                    ->info('The address messages are sent from, one of the site\'s own domain: "contact@example.com"; null, the Mailer\'s global "From" header.')
                    ->defaultNull()
                    ->validate()->ifTrue(static fn (mixed $address): bool => null !== $address && $email($address))->thenInvalid('The sender is an email address: %s.')->end()
                ->end()
                ->arrayNode('recipients')
                    ->info('The addresses messages are sent to.')
                    ->isRequired()
                    ->requiresAtLeastOneElement()
                    ->scalarPrototype()
                        ->validate()->ifTrue($email)->thenInvalid('A recipient is an email address: %s.')->end()
                    ->end()
                ->end()
                ->scalarNode('subject_prefix')
                    ->info('What the subject of every message starts with: "[Contact] ".')
                    ->defaultValue('')
                ->end()
                ->scalarNode('template')
                    ->info('The template of the contact page, given form, sent and failed.')
                    ->defaultValue(self::TEMPLATE)
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('consent')
                    ->info('A consent the form asks for, such as to write to the visitor about offers.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->stringNode('text')
                            ->info('The text beside the box, or its key in the "messages" translations of the application: who asks, for what, and how to withdraw; null, no box.')
                            ->defaultNull()
                            ->validate()->ifTrue(static fn (?string $text): bool => null !== $text && '' === trim($text))->thenInvalid('A consent is asked for in words: %s.')->end()
                        ->end()
                        ->stringNode('version')
                            ->info('The version of the form kept with the consent: change it with the text or the page.')
                            ->defaultValue('1')
                            ->cannotBeEmpty()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The check runs while extensions prepend, the one moment the container knows every registered extension; the
     * CSRF token of the form is declared stateless then too.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('phil_spam_protection')) {
            throw new LogicException('PhilContactFormBundle protects its form with PhilSpamProtectionBundle, from phil/spam-protection-bundle: register it too.');
        }

        if ($builder->hasExtension('framework')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [ContactFormType::CSRF_TOKEN_ID]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->set(ConfiguredRecipients::class)->args([$config['recipients']]);
        $services->alias(Recipients::class, ConfiguredRecipients::class);
        $consent = \is_array($config['consent']) ? $config['consent'] : [];
        $asked = null !== ($consent['text'] ?? null);

        if ($asked) {
            $services->set(ConsentRequest::class)->args([$consent['text'], $consent['version'], new Reference('translator'), new Reference('request_stack'), new Reference('clock')]);
        }

        $services->set(ContactFormType::class)->args([$asked ? new Reference(ConsentRequest::class) : null])->tag('form.type');
        $services->set(ContactMailer::class)->args([new Reference('mailer.transports'), new Reference(Recipients::class), $config['sender'], $config['subject_prefix']]);
        $services->set(ContactFormController::class)
            ->args([new Reference('form.factory'), new Reference(ContactMailer::class), new Reference('twig'), new Reference('logger'), $config['template']])
            ->tag('controller.service_arguments')
            ->public();
    }

    /**
     * An address `phil/email-address` reads as written: no space around it, a domain in any script.
     */
    private static function isEmailAddress(string $value): bool
    {
        if ($value !== trim($value, " \t\r\n")) {
            return false;
        }

        try {
            EmailAddress::parse($value);
        } catch (InvalidEmailAddress) {
            return false;
        }

        return true;
    }
}
