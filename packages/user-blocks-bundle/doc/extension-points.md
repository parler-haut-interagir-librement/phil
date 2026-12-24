# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the measures and the filters elsewhere | Alias `Phil\UserBlocks\Contract\UserBlocksStoreInterface` to your own service; `UserBlocks`, the export and the erasure follow the alias. The erasure report still names the tables of the bundle: to name yours, answer the privacy requests another way, below |
| React to a measure taken or lifted | Listen to `Phil\UserBlocks\Event\RestrictionAdded` and `RestrictionLifted`, dispatched with identifiers only: the moment to undo a follow on a block or to clear a cached feed |
| Purge from your own code | Dispatch `Application\Message\PurgeExpiredRestrictions`, or call `UserBlocks::purgeExpired()` |
| Purge on your own schedule | Leave `purge.schedule` off and run `phil:user-blocks:purge`, or add `PurgeExpiredRestrictions` to a schedule of yours |
| Answer the privacy requests another way | Set `privacy.enabled: false` and tag your own `PersonalDataExporter` and `PersonalDataEraser` |
| Undo a follow, an invitation, a subscription once a member blocks another | Implement `Application\Contract\SeversOnBlockInterface`; autoconfiguration tags it `phil_user_blocks.severs_on_block`, and `SeverOnBlock` calls it after each block of a member, in the same request |
| Keep the measures of the instance elsewhere | Alias `Application\Contract\InstanceBlocksStoreInterface` to your own service |
| Change the settings page | Override `@PhilUserBlocks/settings.html.twig` or the domain `phil_user_blocks`, or leave `settings` off and write your own page on `UserBlocks` and `InstanceBlocks`, the member's own measures read from `UserBlocksStoreInterface` |
| Name the member of the settings page | Implement `Application\Contract\CurrentMemberInterface` and name the service in `settings.current_member` |
| Name the tables | Set `table_prefix`, and `connection` for another database |

Never show `RestrictionAdded` to the target of the measure: nothing in the library or the bundle tells a member that
someone restricts them.
