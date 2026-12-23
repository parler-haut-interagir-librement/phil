<!-- phil-dev source-sha256=f02f9eb6af167ac05a5865392e0192991512b26c9d7e1421799b4d3422e05464 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilUserBlocksBundle` | Le bundle : sa configuration `phil_user_blocks` et ses services |
| `Application\Message\PurgeExpiredRestrictions` | Retirer les mesures et les filtres finis ; ne porte rien |
| `Application\Exception\UserBlocksBundleExceptionInterface` | Toute exception que lance le bundle |
| `Application\Exception\StoredBlockUnreadable` | Une ligne garde une valeur que le bundle n'écrit jamais |
| `Infrastructure\Doctrine\UserBlocksTables` | Les quatre tables, leurs noms sous un préfixe, et les instants tels qu'ils sont gardés |
| `Infrastructure\Doctrine\DbalUserBlocksStore` | Les mesures et les filtres de mots des membres dans Doctrine DBAL |
| `Infrastructure\Doctrine\UserBlocksSchemaListener` | Ajoute les tables au schéma que génère l'ORM |
| `Infrastructure\Messenger\PurgeExpiredRestrictionsHandler` | Traite `PurgeExpiredRestrictions` |
| `Infrastructure\Scheduler\UserBlocksSchedule` | L'horaire `phil_user_blocks` |
| `Infrastructure\Console\PurgeCommand` | La commande `phil:user-blocks:purge` |
| `Application\InstanceBlocks` | Les mesures de l'instance : prises, retirées, levées et reprises par un membre |
| `Application\InstanceBlock` | Une mesure de l'instance sur un groupe ou un domaine |
| `Application\InstanceAwareUserBlocksStore` | Le magasin des membres, avec les mesures de l'instance ajoutées aux lectures qui jugent le contenu |
| `Application\Contract\InstanceBlocksStoreInterface` | Où sont gardées les mesures de l'instance et leurs levées |
| `Application\Contract\SeversOnBlockInterface` | Ce qu'une fonctionnalité défait entre deux membres quand l'un bloque l'autre |
| `Application\Exception\InstanceBlockRefused` | Une mesure que l'instance ne prend pas |
| `Infrastructure\Doctrine\DbalInstanceBlocksStore` | Les mesures de l'instance et leurs levées dans Doctrine DBAL |
| `Infrastructure\Memory\InMemoryInstanceBlocksStore` | La même chose en mémoire, pour les tests |
| `Infrastructure\EventListener\SeverOnBlock` | Appelle chaque `SeversOnBlockInterface` après qu'un membre en bloque un autre |
| `Infrastructure\Twig\UserBlocksExtension` | `user_blocks_can_interact()`, `user_blocks_verdict()`, `user_blocks_measure()` |
| `Infrastructure\Http\SettingsController` | La page de réglages du membre, route `phil_user_blocks_settings` |
| `Application\Contract\CurrentMemberInterface` | Nomme le membre connecté de la page de réglages |
| `Application\Exception\MemberNotIdentified` | Quelqu'un est connecté sous un nom qu'aucun membre ne peut avoir, comme un courriel |
| `Infrastructure\Security\CurrentMember` | Le membre connecté, tiré du jeton de sécurité |
| `Infrastructure\Console\InstanceBlocksCommand` | La commande `phil:user-blocks:instance` |
| `Infrastructure\Privacy\UserBlocksPrivacy` | L'export et l'effacement de phil/privacy-bundle, module `user_blocks` |

## Services

| Service | Public | Classe |
|---|---|---|
| `Phil\UserBlocks\UserBlocks` | oui | Les mesures et les filtres, sur le magasin configuré, l'horloge et le répartiteur d'événements de Symfony |
| `Phil\UserBlocks\Contract\UserBlocksStoreInterface` | oui, alias | `DbalUserBlocksStore`, ou `InMemoryUserBlocksStore` |
| `Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksSchemaListener` | non, écoute `postGenerateSchema` | Avec doctrine/orm et le magasin `doctrine` |
| `Phil\UserBlocksBundle\Infrastructure\Messenger\PurgeExpiredRestrictionsHandler` | non, étiqueté `messenger.message_handler` | Avec symfony/messenger |
| `Phil\UserBlocksBundle\Infrastructure\Scheduler\UserBlocksSchedule` | non, étiqueté `scheduler.schedule_provider` | Avec symfony/scheduler et `purge.schedule` en marche |
| `Phil\UserBlocksBundle\Infrastructure\Console\PurgeCommand` | non, étiqueté `console.command` | Avec symfony/console |
| `Phil\UserBlocksBundle\Application\InstanceBlocks` | oui | Avec `instance.enabled` |
| `Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface` | oui, alias | `DbalInstanceBlocksStore`, ou `InMemoryInstanceBlocksStore` |
| `Phil\UserBlocksBundle\Infrastructure\EventListener\SeverOnBlock` | non, écoute `RestrictionAdded` | Toujours |
| `Phil\UserBlocksBundle\Infrastructure\Twig\UserBlocksExtension` | non, étiqueté `twig.attribute_extension` et `twig.runtime` | Avec twig/twig |
| `Phil\UserBlocksBundle\Infrastructure\Http\SettingsController` | oui, un contrôleur | Avec `settings.enabled` |
| `Phil\UserBlocksBundle\Infrastructure\Console\InstanceBlocksCommand` | non, étiqueté `console.command` | Avec symfony/console et `instance.enabled` |
| `Phil\UserBlocksBundle\Infrastructure\Privacy\UserBlocksPrivacy` | non, étiqueté `phil_privacy.exporter` et `phil_privacy.eraser` | Avec phil/privacy-bundle et le magasin `doctrine` |
