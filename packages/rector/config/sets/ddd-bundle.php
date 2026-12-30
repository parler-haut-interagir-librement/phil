<?php

declare(strict_types=1);

use Phil\Ddd\Attribute\IntegrationEvent;
use Phil\Ddd\Attribute\SharedContract;
use Phil\Ddd\Bus\Command;
use Phil\Ddd\Bus\CommandBus;
use Phil\Ddd\Bus\Query;
use Phil\Ddd\Bus\QueryBus;
use Phil\Ddd\Event\DomainEvent;
use Phil\Ddd\Exception\DomainError;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Ddd\Identifier\Identifier;
use Phil\Ddd\PHPStan\IntegrationEventRule;
use Phil\Ddd\PHPStan\SharedContractRule;
use Phil\DddBundle\Application\Attribute\AsCommandHandler;
use Phil\DddBundle\Application\Attribute\AsQueryHandler;
use Phil\Rector\MarkerInterface;
use Phil\Rector\MarkerInterfaceToAttributeRector;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

return static function (RectorConfig $rectorConfig): void {
    // 0.5: the core without Symfony moved to phil/ddd, with no alias.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\DddBundle\Application\Bus\Command' => Command::class,
        'Phil\DddBundle\Application\Bus\CommandBus' => CommandBus::class,
        'Phil\DddBundle\Application\Bus\Query' => Query::class,
        'Phil\DddBundle\Application\Bus\QueryBus' => QueryBus::class,
        'Phil\DddBundle\Domain\Attribute\IntegrationEvent' => IntegrationEvent::class,
        'Phil\DddBundle\Domain\Attribute\SharedContract' => SharedContract::class,
        'Phil\DddBundle\Domain\Event\DomainEvent' => DomainEvent::class,
        'Phil\DddBundle\Domain\Exception\DomainError' => DomainError::class,
        'Phil\DddBundle\Domain\Exception\InvalidValue' => InvalidValue::class,
        'Phil\DddBundle\Domain\Identifier\Identifier' => Identifier::class,
        'Phil\DddBundle\Infrastructure\PHPStan\IntegrationEventRule' => IntegrationEventRule::class,
        'Phil\DddBundle\Infrastructure\PHPStan\SharedContractRule' => SharedContractRule::class,
    ], 'phil/ddd-bundle', '>=0.5');

    // 0.5: attributes replaced the interfaces of the handlers. The bundle refuses #[AsMessageHandler] beside them.
    $messenger = [AsMessageHandler::class];
    $rectorConfig->ruleWithConfigurationComposerVersionBound(MarkerInterfaceToAttributeRector::class, [
        new MarkerInterface('Phil\DddBundle\Application\Bus\CommandHandler', AsCommandHandler::class, $messenger),
        new MarkerInterface('Phil\DddBundle\Application\Bus\QueryHandler', AsQueryHandler::class, $messenger),
    ], 'phil/ddd-bundle', '>=0.5');
};
