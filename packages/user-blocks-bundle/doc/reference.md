# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilUserBlocksBundle` | The bundle: its configuration `phil_user_blocks` and its services |
| `Application\Message\PurgeExpiredRestrictions` | Remove the measures and filters that ended; carries nothing |
| `Application\Exception\UserBlocksBundleExceptionInterface` | Every exception the bundle throws |
| `Application\Exception\StoredBlockUnreadable` | A row holds a value the bundle never writes |
| `Infrastructure\Doctrine\UserBlocksTables` | The four tables, their names under a prefix, and the instants as they are kept |
| `Infrastructure\Doctrine\DbalUserBlocksStore` | The members' measures and keyword filters in Doctrine DBAL |
| `Infrastructure\Doctrine\UserBlocksSchemaListener` | Adds the tables to the schema the ORM generates |
| `Infrastructure\Messenger\PurgeExpiredRestrictionsHandler` | Handles `PurgeExpiredRestrictions` |
| `Infrastructure\Scheduler\UserBlocksSchedule` | The schedule `phil_user_blocks` |
| `Infrastructure\Console\PurgeCommand` | The command `phil:user-blocks:purge` |
| `Application\InstanceBlocks` | The measures of the instance: taken, removed, lifted and taken back by a member |
| `Application\InstanceBlock` | A measure of the instance on a group or a domain |
| `Application\InstanceAwareUserBlocksStore` | The members' store with the measures of the instance added to the reads that judge content |
| `Application\Contract\InstanceBlocksStoreInterface` | Where the measures of the instance and their lifts are kept |
| `Application\Contract\SeversOnBlockInterface` | What a feature undoes between two members once one blocks the other |
| `Application\Exception\InstanceBlockRefused` | A measure the instance does not take |
| `Infrastructure\Doctrine\DbalInstanceBlocksStore` | The measures of the instance and their lifts in Doctrine DBAL |
| `Infrastructure\Memory\InMemoryInstanceBlocksStore` | The same in memory, for tests |
| `Infrastructure\EventListener\SeverOnBlock` | Calls each `SeversOnBlockInterface` after a member blocks another |
| `Infrastructure\Twig\UserBlocksExtension` | `user_blocks_can_interact()`, `user_blocks_verdict()`, `user_blocks_measure()` |
| `Infrastructure\Http\SettingsController` | The member's settings page, route `phil_user_blocks_settings` |
| `Application\Contract\CurrentMemberInterface` | Names the signed-in member of the settings page |
| `Application\Exception\MemberNotIdentified` | Someone is signed in under a name no member can have, such as an email address |
| `Infrastructure\Security\CurrentMember` | The signed-in member, from the security token |
| `Infrastructure\Console\InstanceBlocksCommand` | The command `phil:user-blocks:instance` |
| `Infrastructure\Privacy\UserBlocksPrivacy` | The export and the erasure of phil/privacy-bundle, module `user_blocks` |

## Services

| Service | Public | Class |
|---|---|---|
| `Phil\UserBlocks\UserBlocks` | yes | The measures and filters, on the configured store, the Symfony clock and the event dispatcher |
| `Phil\UserBlocks\Contract\UserBlocksStoreInterface` | yes, alias | `DbalUserBlocksStore`, or `InMemoryUserBlocksStore` |
| `Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksSchemaListener` | no, listens to `postGenerateSchema` | With doctrine/orm and the `doctrine` store |
| `Phil\UserBlocksBundle\Infrastructure\Messenger\PurgeExpiredRestrictionsHandler` | no, tagged `messenger.message_handler` | With symfony/messenger |
| `Phil\UserBlocksBundle\Infrastructure\Scheduler\UserBlocksSchedule` | no, tagged `scheduler.schedule_provider` | With symfony/scheduler and `purge.schedule` on |
| `Phil\UserBlocksBundle\Infrastructure\Console\PurgeCommand` | no, tagged `console.command` | With symfony/console |
| `Phil\UserBlocksBundle\Application\InstanceBlocks` | yes | With `instance.enabled` |
| `Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface` | yes, alias | `DbalInstanceBlocksStore`, or `InMemoryInstanceBlocksStore` |
| `Phil\UserBlocksBundle\Infrastructure\EventListener\SeverOnBlock` | no, listens to `RestrictionAdded` | Always |
| `Phil\UserBlocksBundle\Infrastructure\Twig\UserBlocksExtension` | no, tagged `twig.attribute_extension` and `twig.runtime` | With twig/twig |
| `Phil\UserBlocksBundle\Infrastructure\Http\SettingsController` | yes, a controller | With `settings.enabled` |
| `Phil\UserBlocksBundle\Infrastructure\Console\InstanceBlocksCommand` | no, tagged `console.command` | With symfony/console and `instance.enabled` |
| `Phil\UserBlocksBundle\Infrastructure\Privacy\UserBlocksPrivacy` | no, tagged `phil_privacy.exporter` and `phil_privacy.eraser` | With phil/privacy-bundle and the `doctrine` store |
