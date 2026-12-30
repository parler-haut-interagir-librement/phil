<?php

namespace App\Ordering;

return [
    \Phil\DddBundle\Application\Bus\Command::class,
    \Phil\DddBundle\Application\Bus\CommandBus::class,
    \Phil\DddBundle\Application\Bus\Query::class,
    \Phil\DddBundle\Application\Bus\QueryBus::class,
    \Phil\DddBundle\Domain\Attribute\IntegrationEvent::class,
    \Phil\DddBundle\Domain\Attribute\SharedContract::class,
    \Phil\DddBundle\Domain\Event\DomainEvent::class,
    \Phil\DddBundle\Domain\Exception\DomainError::class,
    \Phil\DddBundle\Domain\Exception\InvalidValue::class,
    \Phil\DddBundle\Domain\Identifier\Identifier::class,
    \Phil\DddBundle\Infrastructure\PHPStan\IntegrationEventRule::class,
    \Phil\DddBundle\Infrastructure\PHPStan\SharedContractRule::class,
];

?>
-----
<?php

namespace App\Ordering;

return [
    \Phil\Ddd\Bus\Command::class,
    \Phil\Ddd\Bus\CommandBus::class,
    \Phil\Ddd\Bus\Query::class,
    \Phil\Ddd\Bus\QueryBus::class,
    \Phil\Ddd\Attribute\IntegrationEvent::class,
    \Phil\Ddd\Attribute\SharedContract::class,
    \Phil\Ddd\Event\DomainEvent::class,
    \Phil\Ddd\Exception\DomainError::class,
    \Phil\Ddd\Exception\InvalidValue::class,
    \Phil\Ddd\Identifier\Identifier::class,
    \Phil\Ddd\PHPStan\IntegrationEventRule::class,
    \Phil\Ddd\PHPStan\SharedContractRule::class,
];

?>
