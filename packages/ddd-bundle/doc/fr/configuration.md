<!-- phil-dev source-sha256=c1393a5143b83486e64a283146e45c1f8295674eaaf4d7b8fdb66c0d03b954d7 -->
# Référence de la configuration

La configuration se trouve sous la clé `phil_ddd`. Elle a sept clés, toutes facultatives.

## Référence complète

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    # Service id of the Messenger bus that carries commands. It must be transactional:
    # the application gives it a transaction middleware (doctrine_transaction with Doctrine).
    # Type: string, not empty. Default: command.bus
    command_bus: command.bus

    # Service id of the Messenger bus that carries queries. It must not be transactional.
    # null, the default, leaves the query bus out: a query handler is then called directly.
    # Type: string, not empty, or null. Default: null
    query_bus: ~

    # Adds the Infrastructure/translations/ folder of each context to the translator paths.
    # false switches it off.
    context_translations:
        enabled: true
        # The directory that holds one folder per context; a path or a parameter, not an env var.
        # Type: string, not empty. Default: '%kernel.project_dir%/src'
        source_directory: '%kernel.project_dir%/src'

    # Adds the Infrastructure/assets/ folder of each context to the AssetMapper paths, under the name of the context
    # in snake_case, and its controllers/ to the Stimulus controller paths. The same two keys.
    context_assets:
        enabled: true
        source_directory: '%kernel.project_dir%/src'

    # Adds the Infrastructure/templates/ folder of each context to the Twig paths, in the namespace of the context.
    # The same two keys.
    context_templates:
        enabled: true
        source_directory: '%kernel.project_dir%/src'

    # Maps the Domain/ folder of each context by Doctrine attributes, under the name of the context.
    context_mappings:
        enabled: true
        source_directory: '%kernel.project_dir%/src'
        # The namespace of the source directory. Type: string, not empty. Default: App
        namespace: App

    # Stops the build of the container when a file is out of the folder its context holds it in. Off by default.
    context_placement:
        enabled: false
        source_directory: '%kernel.project_dir%/src'
```

| Clé | Type | Valeur par défaut | Effet |
|---|---|---|---|
| `command_bus` | chaîne non vide, un identifiant de service | `command.bus` | Le bus vers lequel `MessengerCommandBus` répartit, et le bus de chaque `#[AsCommandHandler]` |
| `query_bus` | chaîne non vide, un identifiant de service, ou `null` | `null` | Le bus vers lequel `MessengerQueryBus` répartit, et le bus de chaque `#[AsQueryHandler]` ; `null` laisse le bus de requêtes de côté (voir [Sans bus de requêtes](#sans-bus-de-requêtes)) |
| `context_translations.enabled` | booléen | `true` | Si le dossier de traductions de chaque contexte est un chemin du traducteur |
| `context_translations.source_directory` | chaîne non vide, un chemin | `%kernel.project_dir%/src` | Le répertoire dont les dossiers sont les contextes |
| `context_assets.enabled` | booléen | `true` | Si le dossier d'assets de chaque contexte est un chemin d'AssetMapper, et son `controllers/` un chemin de contrôleurs Stimulus |
| `context_assets.source_directory` | chaîne non vide, un chemin | `%kernel.project_dir%/src` | Le répertoire dont les dossiers sont les contextes |
| `context_templates.enabled` | booléen | `true` | Si le dossier de gabarits de chaque contexte est un chemin de Twig |
| `context_templates.source_directory` | chaîne non vide, un chemin | `%kernel.project_dir%/src` | Le répertoire dont les dossiers sont les contextes |
| `context_mappings.enabled` | booléen | `true` | Si la couche Domain de chaque contexte est une correspondance Doctrine |
| `context_mappings.source_directory` | chaîne non vide, un chemin | `%kernel.project_dir%/src` | Le répertoire dont les dossiers sont les contextes |
| `context_mappings.namespace` | chaîne non vide | `App` | L'espace de noms de ce répertoire |
| `context_placement.enabled` | booléen | `false` | Si un fichier hors de sa place arrête la construction (voir [Place des fichiers](#place-des-fichiers)) |
| `context_placement.source_directory` | chaîne non vide, un chemin | `%kernel.project_dir%/src` | Le répertoire dont les dossiers sont les contextes |

Sans fichier `phil_ddd.yaml`, les valeurs par défaut s'appliquent.

## Traductions des contextes

Avec l'extension `translation` — le `TranslationBundle` de `symfony/translation` 8.2, que FrameworkBundle enregistre
quand le composant est installé —, le bundle ajoute en tête de `translation.paths` (`framework.translator.paths`)
chaque dossier `<source_directory>/*/Infrastructure/translations` qui existe :

```yaml
# What the bundle prepends, as absolute paths, for src/Catalog and src/Ordering
translation:
    paths:
        - '%kernel.project_dir%/src/Catalog/Infrastructure/translations'
        - '%kernel.project_dir%/src/Ordering/Infrastructure/translations'
```

- **Ajouté en tête, pas imposé.** La configuration `translation` ou `framework.translator` de l'application est
  fusionnée après : ses chemins s'ajoutent, et `enabled: false` éteint toujours le traducteur.
- **Seulement les dossiers qui existent.** Le traducteur refuse un chemin qui n'est pas un répertoire : un contexte sans
  le dossier est laissé de côté, et une application qui n'en a aucun ne reçoit aucune configuration. Sans l'extension
  `translation`, rien n'est ajouté.
- **Un contexte l'emporte sur un bundle.** Le traducteur lit d'abord les catalogues des bundles, puis ces chemins, puis
  le `translations/` de l'application, et le dernier lu l'emporte. Un contexte, souvent `Shared`, retraduit un message
  d'un bundle dans le domaine de ce bundle, sans `translations/` global. Une exception : un bundle qui ajoute lui-même
  un chemin en tête de ceux du traducteur, et qui est enregistré avant celui-ci, est lu après les contextes.
- **Trouvés à la construction du conteneur.** En mode débogage, un nouveau `source_directory`, ou un nouveau dossier de
  traductions dans un contexte, reconstruit le conteneur ; ailleurs, videz le cache après avoir ajouté un contexte.
- L'ajout lit la configuration `phil_ddd` avant le chargement de l'extension : `source_directory` prend donc un chemin
  ou un paramètre, pas une variable d'environnement.

Désactivez-le pour lister vous-même les chemins :

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_translations: false
```

## Assets et gabarits des contextes

Le même mécanisme, pour le reste de ce qu'affiche un contexte. Chaque nom porte le contexte : deux contextes peuvent
donc avoir les mêmes noms de fichiers.

| Dossier de `src/Ordering/Infrastructure/` | Exige | Ajouté en tête de | Un fichier | Son nom |
|---|---|---|---|---|
| `templates/` | `symfony/twig-bundle` | `twig.paths` | `show.html.twig` | `@Ordering/show.html.twig` |
| `assets/` | `symfony/asset-mapper` | `asset_mapper.paths` | `images/logo.svg` | `asset('ordering/images/logo.svg')` |
| `assets/controllers/` | `symfony/stimulus-bundle` aussi | `stimulus.controller_paths` | `ordering/preview_controller.js` | `ordering--preview` |

```yaml
# What the bundle prepends, as absolute paths, for src/Billing and src/Ordering
twig:
    paths:
        '%kernel.project_dir%/src/Billing/Infrastructure/templates': Billing
        '%kernel.project_dir%/src/Ordering/Infrastructure/templates': Ordering
asset_mapper:
    paths:
        '%kernel.project_dir%/src/Billing/Infrastructure/assets': billing
        '%kernel.project_dir%/src/Ordering/Infrastructure/assets': ordering
stimulus:
    controller_paths:
        - '%kernel.project_dir%/src/Billing/Infrastructure/assets/controllers'
        - '%kernel.project_dir%/src/Ordering/Infrastructure/assets/controllers'
        - '%kernel.project_dir%/assets/controllers'
```

- **Sans le paquet, rien.** Chaque configuration n'est ajoutée que si son extension est là et qu'un contexte a le
  dossier. La configuration de l'application est fusionnée après. En mode débogage, un nouveau dossier reconstruit le
  conteneur.
- **L'identifiant Stimulus a besoin d'un dossier.** StimulusBundle tire l'identifiant du chemin sous un chemin de
  contrôleurs, et n'a aucun préfixe à configurer : mettez les contrôleurs dans un dossier au nom du contexte, comme le
  fait `make:ddd:context`. Un contrôleur placé directement dans `controllers/` est `preview`, et celui d'un contexte
  remplace celui de l'autre sans rien dire.
- **Les contrôleurs de l'application restent.** Un chemin configuré remplace celui par défaut de StimulusBundle,
  `assets/controllers/` : le bundle le remet quand il existe et que l'application ne configure aucun `controller_paths`.
- **Un premier dossier `controllers/` demande de vider le cache**, en mode débogage aussi : lancez une fois
  `bin/console cache:clear`. Le conteneur est reconstruit, mais AssetMapper garde le script qui enregistre les
  contrôleurs dans un cache à lui, qui ne surveille que les dossiers qu'il connaissait. Les contrôleurs suivants du
  contexte sont trouvés sans cela.
- **Tout ce qui est dans `assets/` est public**, sauf les fichiers PHP et ceux dont le nom commence par un point.
- **Un contexte au nom d'un bundle** partage son espace de noms Twig : avec un contexte `Greeting` et un
  `GreetingBundle`, `@Greeting` cherche d'abord dans le contexte, puis dans `templates/bundles/GreetingBundle/`, puis
  dans le bundle.
- **Tailwind** ne lit que les fichiers qu'il trouve ou qu'on lui nomme. Nommez les deux dossiers dans la feuille de
  style principale :

```css
/* assets/styles/app.css */
@source "../../src/*/Infrastructure/assets/**/*.js";
@source "../../src/*/Infrastructure/templates/**/*.twig";
```

Désactivez-les pour lister vous-même les chemins :

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_assets: false
    context_templates: false
```

## Correspondances des contextes

Avec DoctrineBundle et une configuration `orm`, le bundle ajoute en tête une correspondance par dossier
`<source_directory>/*/Domain` qui existe, au nom du contexte :

```yaml
# What the bundle prepends, with an absolute path, for src/Ordering
doctrine:
    orm:
        entity_managers:
            default:
                mappings:
                    Ordering:
                        type: attribute
                        is_bundle: false
                        dir: '%kernel.project_dir%/src/Ordering/Domain'
                        prefix: 'App\Ordering\Domain'
```

- **Toute la couche Domain**, pas seulement `Domain/Model` : un objet incorporable de `Domain/ValueObject` est associé
  aussi. Une classe sans attribut de correspondance est ignorée.
- **L'application garde le dernier mot.** Une correspondance qu'elle nomme comme le contexte remplace celle du bundle,
  et `Ordering: false` laisse le contexte de côté.
- **Un contexte associé autrement est laissé tel quel** : en XML ou en PHP sous n'importe quel nom, ou dans un autre
  gestionnaire d'entités.
- **Avec plusieurs gestionnaires d'entités**, les contextes vont dans celui par défaut : `default_entity_manager`, ou
  sinon le premier.
- **La découverte des entités reste active.** DoctrineBundle découvre les entités que le conteneur parcourt seulement
  tant que rien n'est associé. Quand c'était le cas, le bundle règle `auto_discover_entities` : une entité hors des
  contextes est encore trouvée.
- **Trouvées à la construction du conteneur.** En mode débogage, un nouveau dossier `Domain/` reconstruit le conteneur.
- **Un autre espace de noms** que `App` pour `src/` se nomme dans `context_mappings.namespace`.

Désactivez-les par `context_mappings: false`.

## Place des fichiers

Un fichier dans le mauvais dossier n'est pas une erreur pour Symfony : le gabarit n'est pas trouvé, le catalogue n'est
pas lu. Activée, cette option arrête la construction du conteneur, et nomme chaque fichier avec la place attendue :

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    context_placement: true
```

```text
These files are out of the place "phil_ddd.context_placement" asks for:
 - src/Ordering/Application/show.html.twig: expected in Ordering/Infrastructure/templates/
 - templates/order/list.html.twig: expected in <Context>/Infrastructure/templates/
```

| Fichier de `src/` | Sa seule place |
|---|---|
| `*.twig` | `<Context>/Infrastructure/templates/` |
| `*.js` | `<Context>/Infrastructure/assets/` |
| `*_controller.js` | `<Context>/Infrastructure/assets/controllers/<context>/` |
| `*.yaml` | `<Context>/Infrastructure/translations/`, nommé `<context>.<locale>.yaml` ou `<context>+intl-icu.<locale>.yaml` |
| Une classe avec `#[ORM\Entity]` | `<Context>/Domain/` |

- **`Shared` nomme ses catalogues librement** : il retraduit les messages des bundles, dans leurs propres domaines.
- **Les dossiers globaux gardent ce qui n'est à aucun contexte** : `templates/base.html.twig`, `templates/layout/` et
  `templates/bundles/` ; les scripts à la racine de `assets/`, et `assets/vendor/` ; aucun fichier YAML dans
  `translations/`.
- **Tout fichier YAML de `src/` est pris pour un catalogue** : la configuration d'un contexte vit dans `config/`.
- **En mode débogage, un nouveau fichier reconstruit le conteneur**, et passe donc la vérification. Une entité dans un
  dossier qu'aucune ressource de services ne parcourt est revérifiée à l'ajout d'un fichier, ou au vidage du cache.

## Ce que le bundle câble

| Identifiant de service | Classe | Visibilité | Argument |
|---|---|---|---|
| `Phil\DddBundle\Infrastructure\Messenger\MessengerCommandBus` | `MessengerCommandBus` | privé | une référence au service `command_bus` |
| `Phil\Ddd\Bus\CommandBus` | alias de `MessengerCommandBus` | privé | |
| `Phil\DddBundle\Infrastructure\Messenger\MessengerQueryBus` | `MessengerQueryBus` | privé | une référence au service `query_bus`, quand il est défini |
| `Phil\Ddd\Bus\QueryBus` | alias de `MessengerQueryBus`, quand `query_bus` est défini | privé | |

Injectez les interfaces, `CommandBus` et `QueryBus` ; l'autoconfiguration des arguments (*autowiring*) les résout par
les alias.

Le bundle enregistre aussi deux attributs pour l'autoconfiguration, sur une classe ou une méthode :

| Attribut | Étiquette ajoutée | Attributs de l'étiquette |
|---|---|---|
| `Phil\DddBundle\Application\Attribute\AsCommandHandler` | `messenger.message_handler` | `bus: <command_bus>`, et `handles`, `method`, `priority`, `from_transport` quand l'attribut les définit |
| `Phil\DddBundle\Application\Attribute\AsQueryHandler` | `messenger.message_handler`, quand `query_bus` est défini | `bus: <query_bus>`, et les mêmes options |

Deux autres services suivent les composants que l'application installe :

| Identifiant de service | Étiquette | Enregistré quand |
|---|---|---|
| `Phil\DddBundle\Infrastructure\HttpKernel\IdentifierValueResolver` | `controller.argument_value_resolver`, nommée d'après sa classe | `symfony/http-kernel` est installé |
| `Phil\DddBundle\Infrastructure\Serializer\IdentifierNormalizer` | `serializer.normalizer` | `symfony/serializer` est installé |
| `Phil\DddBundle\Infrastructure\Maker\MakeDddContext`, `MakeDddIdentifier`, `MakeDddCommand`, `MakeDddQuery`, `MakeDddEvent` | `maker.command` | `symfony/maker-bundle` est installé |

Voir [identifiers-in-controllers-and-serializer.md](identifiers-in-controllers-and-serializer.md), et
[maker.md](maker.md) pour les commandes `make:ddd:*`.

Avec DoctrineBundle, le bundle enregistre un type Doctrine par classe d'identifiant, sous forme de service étiqueté
`doctrine.dbal.type`, et le mappeur de champs typés `phil.doctrine.typed_field_mapper`, chaîné après le mappeur de
chaque gestionnaire d'entités ([doctrine-identifier-type.md](doctrine-identifier-type.md)). Il n'enregistre aucun
écouteur d'événements ni aucun bus Messenger.

## Erreurs à la construction

| Configuration | Erreur |
|---|---|
| `command_bus: ''` ou `~` | `InvalidConfigurationException` : le chemin `phil_ddd.command_bus` ne peut pas contenir de valeur vide |
| `query_bus: ''` | `InvalidConfigurationException` : `"phil_ddd.query_bus" must be a service id.` |
| Une valeur qui n'est pas une chaîne, comme `5` ou `true` | `InvalidConfigurationException` : `"phil_ddd.<key>" must be a service id.` |
| `context_translations: { source_directory: '' }`, ou la même chose pour les autres options `context_*` | `InvalidConfigurationException` : le chemin `phil_ddd.context_translations.source_directory` ne peut pas contenir de valeur vide |
| `context_placement` est activé, et un fichier est hors de sa place | `LogicException` : le chemin de chaque fichier, et la place attendue |
| Toute autre clé sous `phil_ddd` | `InvalidConfigurationException` : option non reconnue |
| Un *handler* qui porte aussi `#[AsMessageHandler]`, sur la classe ou une méthode | `LogicException` : `"<class>" carries #[AsCommandHandler] and #[AsMessageHandler]: keep only the first, which decides the bus.` |
| `method` défini sur un attribut posé sur une méthode | `LogicException` : l'attribut ne peut nommer une autre méthode |
| Un identifiant de bus qui ne nomme aucun service | Symfony refuse de compiler le conteneur : l'adaptateur référence un service qui n'existe pas, et Messenger refuse une étiquette de *handler* qui nomme un bus inconnu |

## Sans bus de requêtes

`query_bus` vaut `null` par défaut : le bundle ne déclare ni `MessengerQueryBus` ni l'alias `QueryBus`, et une classe
qui porte `#[AsQueryHandler]` ne reçoit aucune étiquette. Un *handler* de requête est alors un service comme un autre,
qui lit par DBAL ou par un dépôt de lecture, et le code qui a besoin de la réponse l'injecte et l'appelle :

```php
$summary = ($this->findOrderSummary)(new FindOrderSummary($orderId));
```

Un service qui demande `QueryBus` arrête le conteneur : rien ne le fournit. Pour garder un bus de requêtes, nommez-le,
comme avant la 0.4.0-alpha :

```yaml
# config/packages/phil_ddd.yaml
phil_ddd:
    query_bus: query.bus
```

## Exemple : d'autres noms de bus

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        default_bus: write.bus
        buses:
            write.bus:
                middleware: [validation, doctrine_transaction]
            read.bus: ~

# config/packages/phil_ddd.yaml
phil_ddd:
    command_bus: write.bus
    query_bus: read.bus
```
