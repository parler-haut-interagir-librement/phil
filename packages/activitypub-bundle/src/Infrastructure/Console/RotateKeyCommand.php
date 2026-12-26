<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Console;

use LogicException;
use Phil\ActivitypubBundle\Application\Keys\KeyRotation;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Replaces the key of an actor of the site, on a schedule or after a leak.
 */
#[AsCommand(name: 'phil:activitypub:rotate-key', description: 'Replaces the key an actor signs with, and tells the servers of its followers')]
final readonly class RotateKeyCommand
{
    public function __construct(
        private KeyRotation $rotation,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('The user name of the actor')] string $username): int
    {
        try {
            $key = $this->rotation->rotate($username);
        } catch (ActorNotFound|LogicException|UnreadableKey $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('The actor "%s" now signs with "%s".', $username, $key->id()->value));

        return Command::SUCCESS;
    }
}
