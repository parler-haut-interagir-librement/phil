<!-- phil-dev source-sha256=a038bc1b1b94bbb0c450fde96b2328167a00360b47c18a1834e80a34b995bbec -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/ddd-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) énumère chaque changement.
[phil/rector](https://github.com/parler-haut-interagir-librement/rector) récrit le code PHP de l'application ; ce qu'il
laisse à faire à la main est dans sa documentation.

## De 0.6 à 0.7

### La couche Domain des contextes est associée

Avec DoctrineBundle, chaque `src/<Context>/Domain/` devient une correspondance par attributs, au nom du contexte :

- Retirez de `doctrine.yaml` les correspondances des contextes qui suivent cette disposition. Celle qui reste, au nom du
  contexte, remplace celle du bundle : rien ne change pour elle.
- Une application dont le `src/` n'est pas `App` règle `context_mappings.namespace`.
- Une entité d'une couche Domain qui n'était associée nulle part l'est maintenant : lancez
  `bin/console doctrine:schema:validate`. Pour laisser un contexte de côté, associez-le à `false` ; pour les laisser
  tous, réglez `context_mappings: false`.

Voir [Correspondances des contextes](doc/fr/configuration.md#correspondances-des-contextes).

## De 0.5 à 0.6

### Les assets et les gabarits des contextes sont trouvés

Rien ne change pour une application dont les contextes n'ont ni `Infrastructure/assets/` ni
`Infrastructure/templates/`. Sinon, ces dossiers deviennent des chemins d'AssetMapper, de Stimulus et de Twig, au nom du
contexte, en snake_case pour les assets (`@Ordering/show.html.twig`, `asset('ordering/images/logo.svg')`) :

- Un chemin que l'application déclare déjà, écrit comme le même chemin absolu, garde l'espace de noms que lui donne
  l'application. Retirez-le pour prendre celui du bundle, ou éteignez l'ajout du bundle par `context_assets: false` ou
  `context_templates: false`.
- Les fichiers de `assets/` deviennent publics.
- Déplacez les contrôleurs Stimulus d'un contexte de `assets/controllers/` à `assets/controllers/<context>/` :
  directement dans `controllers/`, leur identifiant ne porte pas le contexte.

Voir [Assets et gabarits des contextes](doc/fr/configuration.md#assets-et-gabarits-des-contextes).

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
