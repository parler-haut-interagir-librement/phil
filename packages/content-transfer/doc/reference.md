# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Exporter` | On the source site: `export()` builds a package from roots, to a depth, an item limit and a byte budget. |
| `Planner` | On the target site: `plan()` previews an import by the rules, writing nothing. |
| `Importer` | On the target site: `apply()` carries out a plan in two passes and gives a report. |
| `PackageJson` | `encode()` and `decode()`: a package as one JSON document, read without trust. |
| `TransferPackage` | The source site, the moment of the export, the roots, the items and the bytes of their files; `item()`, `items()`, `isRoot()`, `addressKeyOf()`, `bytesOf()`, `media()`. |
| `Item` | One item: its reference, fields, references, address and media file. |
| `ItemRef` | An item of the source site by kind and identifier; `fromKey()`, `key()`, `equals()`. |
| `MediaFile` | A media file's name, type, size and SHA-256; `of()`, `matches()`. |
| `Origin` | The source site: its identifier and base addresses; `keyOf()`. |
| `Rules` | The strategies by kind, by item and by default, and whether what was received before is kept; `defaults()`, `withKind()`, `withItem()`, `keepingExisting()`, `strategyFor()`. |
| `Strategy` | Copy, attach, attach or copy, skip. |
| `Action` | Create, update, keep, link, skip, missing, unresolved; `arrives()`, `writes()`. |
| `Step` | One line of a plan or a report: an item, its action, its identifier on the target site; `withTarget()`. |
| `TransferPlan` | The preview: its package, its steps and the links left; `step()`, `count()`. |
| `TransferReport` | What an import did: its steps and the links left; `targetOf()`, `count()`. |
| `RemainingLink` | An address of the source site left as written, and the item it is in. |
| `Incoming` | What the target site receives to create or update a record; `targetOf()`. |
| `LinkRewriter` | Finds the addresses of the source site in a text or in fields, and rewrites those with a target; `rewrite()`, `rewriteFields()`. |
| `Identifier` | The checks of kinds, identifiers, sites and field names. |
| `InMemoryIdentityMap` | The identity map in memory. |
| `Contract\SourceSiteInterface` | The source site: `load()`, `bytesOf()`. |
| `Contract\TargetSiteInterface` | The target site: `exists()`, `find()`, `create()`, `update()`, `addressOf()`. |
| `Contract\IdentityMapInterface` | What the target site received: `targetOf()`, `remember()`, `forget()`. |
| `Exception\ContentTransferExceptionInterface` | Every exception of the package. |
| `Exception\InvalidTransfer` | A value refused: an identifier, a field, an address, a media file, a package whose parts disagree, a root the source site lacks, an export over its bounds. |
| `Exception\InvalidPackage` | A JSON document refused: too large, not JSON, of another format or version, or with a part out of its bounds. |
