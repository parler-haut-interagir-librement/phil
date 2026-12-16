<!-- phil-dev source-sha256=ce2720333539af1a35c0a00cb06c10fdd426b0158634bf27198df1eaa3532407 -->
# Référence

## Le bundle

| Classe | Rôle |
|---|---|
| `PhilTimezoneDisplayBundle` | Le bundle, sa configuration `phil_timezone_display` et sa passe de compilation. |

## Application

| Classe | Rôle |
|---|---|
| `Application\VisitorTimeZone` | Le fuseau du visiteur servi, la proposition et sa réponse pour son compte ; oublié entre les requêtes. |
| `Application\Contract\AccountTimeZoneStoreInterface` | Le fuseau qu'a choisi chaque compte, et s'il a refusé la proposition. |
| `Application\Contract\CurrentAccountInterface` | Le compte de la requête servie. |
| `Application\Exception\TimezoneDisplayBundleExceptionInterface` | Chaque exception que lance le bundle. |
| `Application\Exception\InvalidTimeArgument` | Un fuseau ou une présence que nomme un gabarit et que le bundle ne connaît pas. |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Infrastructure\Twig\LocalTimeExtension` | `phil_local_time()`, `phil_event_time()`, `phil_displayed_time()` et `phil_time_zone()`. |
| `Infrastructure\Twig\TimeZoneOfferExtension` | `phil_time_zone_offer()`. |
| `Infrastructure\Http\OfferController` | La réponse à la proposition, à la route `phil_timezone_display_offer`. |
| `Infrastructure\Http\OfferGuard` | Le jeton CSRF de la proposition, et la page du site où revient un visiteur. |
| `Infrastructure\Doctrine\DbalAccountTimeZoneStore` | Les fuseaux des comptes dans la table `phil_timezone_display_accounts`. |
| `Infrastructure\Doctrine\TimezoneDisplayTables` | La table : `account` (clé primaire), `time_zone`, `declined`. |
| `Infrastructure\Doctrine\TimezoneDisplaySchemaListener` | Ajoute la table au schéma que génère l'ORM. |
| `Infrastructure\Memory\InMemoryAccountTimeZoneStore` | Les fuseaux des comptes en mémoire, pour les tests. |
| `Infrastructure\Security\TokenCurrentAccount` | L'identifiant de l'utilisateur Symfony comme compte. |
| `Infrastructure\Privacy\TimezoneDisplayPrivacy` | L'export et l'effacement de phil/privacy-bundle, module `timezone_display`. |
| `Infrastructure\DependencyInjection\TimezoneDisplayServices` | Les services, chaque intégration branchée seulement quand ce qu'elle demande est là. |
| `Infrastructure\DependencyInjection\RequirementsPass` | Refuse la proposition sans la protection CSRF. |

## Gabarits et catalogues

| Fichier | Rôle |
|---|---|
| `templates/time.html.twig` | L'élément `<time>` d'une heure ou d'un événement. |
| `templates/offer.html.twig` | Le formulaire de la proposition. |
| `translations/phil_timezone_display.{en,fr}.php` | `time.at_venue`, `time.for_visitor` et les mots de la proposition. |
