<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\ConversationBundle\Application\Contract\BlockList;
use Phil\ConversationBundle\Application\Contract\ParticipantInteractions;
use Phil\ConversationBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Stops the container with a message that says what to install when the service of the blocks is not defined: a block
 * is never ignored in silence. An application that aliases `ParticipantInteractions` to its own service needs none.
 */
final readonly class BlocksPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(UserBlocksInteractions::class)) {
            return;
        }

        $blocks = $container->getDefinition(UserBlocksInteractions::class)->getArgument(0);
        $id = $blocks instanceof Reference ? (string) $blocks : '';

        if ($container->has($id)) {
            return;
        }

        if ($this->reads($container, ParticipantInteractions::class)) {
            throw new LogicException(\sprintf('"phil_conversation.user_blocks" reads the blocks between members from the service "%s", which is not defined: run "composer require phil/user-blocks-bundle" and register Phil\UserBlocksBundle\PhilUserBlocksBundle, set "phil_conversation.user_blocks" to your own Phil\UserBlocks\UserBlocks service, or alias %s to the service of your own blocks.', $id, ParticipantInteractions::class));
        }

        if ($this->reads($container, BlockList::class)) {
            $container->removeAlias(BlockList::class);
        }

        $container->removeDefinition(UserBlocksInteractions::class);
    }

    private function reads(ContainerBuilder $container, string $port): bool
    {
        return $container->hasAlias($port) && UserBlocksInteractions::class === (string) $container->getAlias($port);
    }
}
