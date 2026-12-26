<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Infrastructure\DependencyInjection;

use LogicException;
use Override;
use Phil\DonationsBundle\Infrastructure\Messenger\DonationFollowUps;
use Phil\DonationsBundle\Infrastructure\Messenger\SendThankYouHandler;
use Phil\DonationsBundle\Infrastructure\Messenger\SendTributeNoticeHandler;
use Phil\DonationsBundle\Infrastructure\ReceiptEmail\IssueTaxReceiptHandler;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Leaves out the mails when the application installed the components without enabling them: Messenger, the Mailer or the
 * translator. No message then leaves for a handler that is not there. The tax receipts, asked for by name, refuse to go
 * without Messenger.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(DonationFollowUps::class)) {
            return;
        }

        if (!$container->has('messenger.default_bus')) {
            if ($container->hasDefinition(IssueTaxReceiptHandler::class)) {
                throw new LogicException('The tax receipts of phil_donations are issued by a worker: enable "framework.messenger".');
            }

            $container->removeDefinition(DonationFollowUps::class);
            $container->removeDefinition(SendThankYouHandler::class);
            $container->removeDefinition(SendTributeNoticeHandler::class);

            return;
        }

        // `translator` exists without the component too, and gives back the keys of the messages.
        if ($container->has('mailer.mailer') && $container->has('translator.default')) {
            return;
        }

        // The places of `$thankYou` and `$tributeNotice` among the arguments.
        foreach ([2 => SendThankYouHandler::class, 3 => SendTributeNoticeHandler::class] as $argument => $handler) {
            $container->removeDefinition($handler);
            $container->getDefinition(DonationFollowUps::class)->replaceArgument($argument, false);
        }
    }
}
