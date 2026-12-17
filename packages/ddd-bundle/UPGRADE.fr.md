<!-- phil-dev source-sha256=7e3debb7dd9c460368619c5ce907f2ca48c4358de79afadb52c32dc28f89e100 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/ddd-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) énumère chaque changement.

## De 0.4 à 0.5

### Le noyau vient de phil/ddd

Les types sans Symfony sont passés dans `phil/ddd`, que le bundle exige, sans alias. Une application remplace ses
instructions `use` :

| 0.4 | 0.5 |
|---|---|
| `Phil\DddBundle\Domain\Identifier\Identifier` | `Phil\Ddd\Identifier\Identifier` |
| `Phil\DddBundle\Domain\Exception\DomainError` | `Phil\Ddd\Exception\DomainError` |
| `Phil\DddBundle\Domain\Exception\InvalidValue` | `Phil\Ddd\Exception\InvalidValue` |
| `Phil\DddBundle\Domain\Event\DomainEvent` | `Phil\Ddd\Event\DomainEvent` |
| `Phil\DddBundle\Domain\Attribute\IntegrationEvent` | `Phil\Ddd\Attribute\IntegrationEvent` |
| `Phil\DddBundle\Domain\Attribute\SharedContract` | `Phil\Ddd\Attribute\SharedContract` |
| `Phil\DddBundle\Application\Bus\Command`, `Query`, `CommandBus`, `QueryBus` | `Phil\Ddd\Bus\Command`, `Query`, `CommandBus`, `QueryBus` |

Les préfixes suffisent à une recherche et remplacement dans `src/` et `tests/` :

```bash
grep -rl 'Phil\\DddBundle\\Domain\\' src tests | xargs sed -i '' 's/Phil\\DddBundle\\Domain\\/Phil\\Ddd\\/g'
grep -rlE 'Phil\\DddBundle\\Application\\Bus\\(Command|Query)' src tests \
    | xargs sed -i '' -E 's/Phil\\DddBundle\\Application\\Bus\\(Command|CommandBus|Query|QueryBus)\b/Phil\\Ddd\\Bus\\\1/g'
```

Un `phpstan.neon` qui inclut `vendor/phil/ddd-bundle/extension.neon` inclut plutôt `vendor/phil/ddd/extension.neon` ;
avec `phpstan/extension-installer`, rien ne change. Les identifiants des erreurs des règles, `philDdd.*`, gardent leurs
noms. Une configuration Deptrac qui laisse le domaine d'un contexte atteindre le bundle lui laisse plutôt atteindre
`Phil\Ddd\` (voir [Commandes du maker](doc/fr/maker.md)).

### Des attributs remplacent les interfaces de *handler*

`CommandHandler` et `QueryHandler` ont disparu, sans transition : une classe qui en implémente encore une n'est plus
étiquetée, et une commande qui lui est envoyée ne trouve aucun *handler*. Chaque *handler* porte plutôt l'attribut :

```php
// 0.4
use Phil\DddBundle\Application\Bus\CommandHandler;

final readonly class PlaceOrderHandler implements CommandHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}

// 0.5
use Phil\DddBundle\Application\Attribute\AsCommandHandler;

#[AsCommandHandler]
final readonly class PlaceOrderHandler
{
    public function __invoke(PlaceOrder $command): void { /* … */ }
}
```

`#[AsQueryHandler]` remplace `QueryHandler` de la même façon. Le bus reste celui que nomme la configuration. Un
*handler* qui portait `#[AsMessageHandler]` à côté de l'interface, pour ses options, les passe au nouvel attribut
(`handles`, `method`, `priority`, `fromTransport`) et retire `#[AsMessageHandler]` : la construction du conteneur refuse
désormais une classe qui porte les deux. `bin/console debug:messenger` liste chaque *handler* sous son bus, comme avant.
