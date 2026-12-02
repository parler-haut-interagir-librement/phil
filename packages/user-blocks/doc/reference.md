# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `UserBlocks` | The service: `mute()`, `ignore()`, `block()`, `restrict()`, `lift()`, `restrictionOn()`, `restrictionsOf()`, `addFilter()`, `updateFilter()`, `removeFilter()`, `filtersOf()`, `canInteract()`, `recipientsToNotify()`, `notifies()`, `viewerFilter()`, `forgetMember()`, `purgeExpired()`. |
| `RestrictionLevel` | Mute, ignore or block; `hides()`, `refuses()`. |
| `Target`, `TargetKind` | What a measure aims at: a member, a group or a domain; `domainOf()` for an address read by `phil/url`. |
| `Restriction` | A measure an owner holds on a target, since a moment, until another or for good; `isActiveAt()`. |
| `Interaction` | What one member does toward another: a mention, a reply, a reaction, a direct message, a follow, an invitation. |
| `FilterDefinition` | What a member asks of a keyword filter; `fromArray()`, `toArray()`, `appliesIn()`. |
| `Keyword` | A word or phrase a filter looks for, as a whole word or anywhere. |
| `KeywordFilter` | A saved filter, its keywords compiled once; `matches()`, `isActiveAt()`. |
| `Context`, `FilterAction` | Where a filter applies, and whether it warns or hides. |
| `Content` | A piece of content as the measures read it: its author, text, groups and domains. |
| `ViewerFilter` | One member's measures and filters compiled for a request; `decide()`, `notifies()`, `isEmpty()`. |
| `Verdict`, `Visibility`, `HiddenBecause` | How a member sees a piece of content, and why. |
| `Identifier` | The checks of members, groups and domains. |
| `Contract\UserBlocksStoreInterface`, `InMemoryUserBlocksStore` | Where the measures and filters are kept. |
| `Event\RestrictionAdded`, `Event\RestrictionLifted` | Dispatched after a measure is taken, changed or lifted, with identifiers only. |
| `Exception\UserBlocksExceptionInterface` | Every exception of the package. |
| `Exception\InvalidUserBlock` | A value, a filter, a moment or a measure refused. |
| `Exception\SelfRestrictionRefused` | A member aimed a measure at themselves. |
| `Exception\RestrictionLimitReached` | A member holds the most restrictions or filters the library keeps for one member. |
