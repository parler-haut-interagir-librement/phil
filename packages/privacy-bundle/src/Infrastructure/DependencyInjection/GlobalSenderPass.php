<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\PrivacyBundle\Infrastructure\Mailer\MailerGuestLinkSender;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Without `guest_requests.from`, the links of the requests without an account take the `From` the Mailer adds to every
 * email, `framework.mailer.headers.From`: the build fails when the Mailer adds none, rather than the first request.
 */
final readonly class GlobalSenderPass implements CompilerPassInterface
{
    /** The service of the Mailer that adds the global headers, removed when there are none. */
    public const string MESSAGE_LISTENER = 'mailer.message_listener';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(MailerGuestLinkSender::class) || null !== ($container->getDefinition(MailerGuestLinkSender::class)->getArguments()[3] ?? null)) {
            return;
        }

        if (!$this->hasGlobalFrom($container)) {
            throw new InvalidConfigurationException('phil_privacy.guest_requests.from is not set and the Mailer adds no "From" header: name the sender of the site once under framework.mailer.headers.From, or under phil_privacy.guest_requests.from, or a service of your own under guest_requests.sender.');
        }
    }

    private function hasGlobalFrom(ContainerBuilder $container): bool
    {
        if (!$container->hasDefinition(self::MESSAGE_LISTENER)) {
            return false;
        }

        $headers = $container->getDefinition(self::MESSAGE_LISTENER)->getArguments()[0] ?? null;
        if (!$headers instanceof Definition) {
            return true;
        }

        return array_any($headers->getMethodCalls(), fn (mixed $call): bool => $this->addsFrom($call));
    }

    /**
     * Whether a method call of the headers, `[method, arguments]`, adds the `From` header, whatever its case.
     */
    private function addsFrom(mixed $call): bool
    {
        $arguments = \is_array($call) && 'addHeader' === ($call[0] ?? null) ? $call[1] ?? null : null;
        $name = \is_array($arguments) ? $arguments[0] ?? null : null;

        return \is_string($name) && 'from' === strtolower($name);
    }
}
