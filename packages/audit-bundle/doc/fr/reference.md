<!-- phil-dev source-sha256=8b2184c47a1a642dbffd817ab6479a62bd0b726d8fbfad2e8b60a4ba193a4a54 -->
# Référence de l'API

Chaque type sous `Phil\AuditBundle\`, par couche.

## Bundle

| Type | Rôle | État |
|---|---|---|
| `PhilAuditBundle` | `AbstractBundle`, alias `phil_audit` | Configuré et câblé ([configuration.md](configuration.md)) |

## Domain

### `Domain\Commitment`

| Type | Rôle | État |
|---|---|---|
| `Salt` | Clé HMAC propre à une ligne et à un champ; `MIN_BYTES = 16`; `generate()`, `fromBytes()`; `$bytes` public | Implémenté et testé |
| `Commitment` | `HMAC-SHA256(key = salt, message = value)`, 32 octets bruts; `of()`, `fromBytes()`, `matches()`, `equals()` en temps constant; `$bytes` public | Implémenté et testé |

### `Domain\Chain`

| Type | Rôle | État |
|---|---|---|
| `AuditRow`, `RowKind` | Une ligne : segment, séquence, genre, instant, version de sérialisation, charge utile, empreinte précédente, empreinte; `append()`, `restore()`, `isIntact()`; `GENESIS` | Implémenté et testé |
| `Anchor` | Les empreintes de bornes d'un segment à la fin d'une période | Implémenté et testé |
| `ChainVerifier`, `ChainBreak` | Vérifie un segment par rapport à ses ancres et à ses purges en une seule passe; ce qui ne va pas, une alarme ou une rupture expliquée par une discontinuité ancrée (`isAlarm()`) | Implémenté et testé |
| `Facts`, `Subject` | Ce qui indexe une ligne et que son empreinte couvre : action, acteur, sujet, locataire; `of()`, `read()`, `none()`, `inTenant()`, `restore()`, `isWellFormed()`, `isRead()` | Implémenté et testé |
| `Purge` | Le retrait des lignes d'un segment tel que sa ligne de purge le consigne : `of()`, `fromRow()`, `payload()`, `retires($anchor)`, `retention($duration)` ; `VERSION = 'phil-audit-purge-1'`, `ACTION`, `SUBJECT_TYPE` ([purge.md](purge.md)) | Implémenté et testé |
| `Transaction` | L'unité de travail qu'une charge nomme : `of($row)`, `isValid()`, `assert()`; `FIELD = 'transaction_id'`, `PATTERN` ([reading.md](reading.md#une-unité-de-travail)) | Implémenté et testé |
| `SiteSegment` | Le segment d'un locataire : `of()`, `isSite()`, `belongsTo()`, `base()`; `DIGEST_LENGTH = 32` (128 bits), `MAX_BASE_LENGTH = 29` | Implémenté et testé |

### `Domain\Contract`

| Type | Rôle | État |
|---|---|---|
| `CanonicalSerializer` | `version()` et `serialize($fields)` : les octets figés sur lesquels l'empreinte d'une ligne est calculée | Port seulement; aucune implémentation fournie, à dessein |
| `AnchorWriter` | `write($segment, $periodEnd, $firstHash, $headHash)` vers un stockage en ajout seul | Port |
| `AnchorReader` | `anchors($segment)` : les ancres écrites, de la plus ancienne à la plus récente ; lève `UnreadableAnchors` plutôt que d'en omettre une | Port |
| `AuditRowRepository` | L'endroit où les lignes sont ajoutées, lues dans l'ordre (`rows()`, `rowsAfter()`), et où les deux extrémités d'un segment (`first()`, `head()`) sont lues par la clé | Port |
| `SegmentPurger` | `purge($segment, $throughSequence)` : retire les lignes jusqu'à une séquence, jamais une après | Port |
| `AuditLogReader` | `page()`, `row()` | Port |
| `FactExporter` | `export($facts)` : un lot de faits vers un tableau de bord | Port |
| `FeedCheckpoints` | `position($feed, $segment)`, `advance($feed, $segment, $sequence)` : là où une alimentation s'est arrêtée | Port |

### `Domain\Exception` et `Domain\Export`

| Type | Rôle | État |
|---|---|---|
| `ChainConflict` | Une place d'un segment prise deux fois | Exception |
| `UnreadableAnchors` | Des ancres écrites qui ne se relisent pas en entier ; `in($place)`, `atLine($file, $line)` | Exception |
| `ExportedFact` | Ce qu'un tableau de bord reçoit d'une ligne, des identifiants seulement; `of()`, `toArray()`, `$unixNanos` | Implémenté et testé |

### `Domain\Read`

| Type | Rôle | État |
|---|---|---|
| `AuditQuery`, `Order` | Les filtres, l'ordre, la taille de page et le curseur d'une lecture, `reads()` pour les lectures seulement, `inTransaction()` pour une unité de travail; `matches()` et `isAfterCursor()` pour un adaptateur qui balaie | Implémenté et testé |
| `Cursor`, `AuditPage` | Où une page s'est arrêtée, sous forme de jeton; une page et le curseur de la suivante | Implémenté et testé |
| `SegmentStatus`, `ChainState` | La tête d'un segment et, une fois vérifié, ses ruptures et son état; son site (`site()`) et le segment nommé (`base()`) | Implémenté et testé |

## Application

| Type | Rôle | État |
|---|---|---|
| `AuditTrail` | `record($segment, $fields, $facts)`, `recordRead($segment, $what, $subject, $actor, $fields)`, `recordDiscontinuity($segment, $reason, $tenant)`, `recordPurge($serviceSegment, $purge)`, `segmentFor($segment, $tenant)`, retenté en cas de concurrence, estampillé du locataire, dans le segment du site avec les segments de site, passé au notificateur ; avec un `TransactionScope`, la charge porte `transaction_id` ; avec un `ImpersonatorResolver`, `impersonator_identifier` sous un compte emprunté | Implémenté et testé |
| `AuditLog` | `page()`, `history()`, `row()`, `each()`, limité au locataire courant, chaque ligne soumise à la requête avec `===` | Implémenté et testé |
| `ChainStatus` | `segments()`, `verify($segment)`, limité au site du locataire courant | Implémenté et testé |
| `DashboardFeed` | `feed($segments, $max)`, `feedSegment($segment, $max)`, `lag($segment)` : les faits depuis l'emplacement de l'alimentation | Implémenté et testé |
| `Exception\ExportFailed` | Un lot qui n'est pas arrivé à destination | Exception |
| `Contract\TenantScope`, `Contract\ActorResolver`, `Contract\AuditNotifier`, `Contract\PayloadReader`, `Contract\TransactionScope`, `Contract\ImpersonatorResolver` | Les ports du contexte et de la lecture | Ports |
| `Contract\PersonalValueKeeper` | Où vont le clair et le sel d'un champ personnel que la source Doctrine a engagé | Port |
| `Contract\PersonalValueEraser` | `forget($account)` : efface ce que le gardien a gardé d'une personne, pour une demande d'effacement | Port |
| `Attribute\AuditIgnore`, `Attribute\AuditPersonal` | Une propriété laissée hors des changements enregistrés ; une propriété écrite en engagement salé | Attributs |
| `PayloadValue` | Une valeur de l'application telle qu'une charge la garde | Implémenté et testé |
| `Contract\AuditActor`, `Contract\Auditable` | Implémentées par la classe de l'utilisateur et par le sujet d'un workflow | Interfaces |
| `Message\AuditRecorded` | L'emplacement d'une ligne consignée, envoyé sur un bus | Implémenté et testé |
| `Anchoring` | Ancre chaque segment à partir de ses lignes de début et de tête, sans lire les lignes entre les deux | Implémenté et testé |
| `TrailVerification` | Vérifie chaque segment, ou ceux qui sont nommés, ou ceux d'un site, par rapport aux purges du segment de service (`purges()`) | Implémenté et testé |
| `Purging` | `purge($before, $dryRun)` : retire en entier les segments ancrés dont la tête est plus vieille, la purge consignée d'abord | Implémenté et testé |

## Infrastructure

| Type | Rôle | État |
|---|---|---|
| `DbalAuditRowRepository`, `AuditTable`, `AuditSchemaListener` | Les tables `phil_audit_row` et `phil_audit_feed` d'une connexion Doctrine, pour sa plateforme (`AuditTable::configure($schema, $platform)`); le locataire, l'acteur et l'identifiant de l'enregistrement dans une collation binaire (`AuditTable::binaryCollation()`); la transaction dans une colonne que le serveur tire de la charge (`AuditTable::transactionDefinition()`, `transactionExpression()`) | Implémenté et testé |
| `DbalFeedCheckpoints` | Les emplacements des alimentations dans `phil_audit_feed`, toujours déplacés vers l'avant seulement | Implémenté et testé |
| `JsonLinesFactExporter`, `OtlpLogExporter` | Des faits en JSON Lines; des faits en enregistrements de journal OpenTelemetry sur OTLP/HTTP | Implémenté et testé |
| `JsonLinesAnchorStore` | Des ancres ajoutées à un fichier : développement et tests | Implémenté et testé |
| `AnchorCommand`, `VerifyCommand`, `FeedCommand`, `PurgeCommand` | `phil:audit:anchor`, `phil:audit:verify [--tenant] [--accept-explained] [--format=json]`, `phil:audit:feed [--max]`, `phil:audit:purge [--older-than] [--dry-run]` | Implémenté et testé |
| `DbalSegmentPurger` | La purge sur `phil_audit_row`, par une connexion dont le compte peut supprimer | Implémenté et testé |
| `AuditPrivacy` | L'export et l'effacement des données d'une personne pour `phil/privacy-bundle` | Implémenté et testé |
| `AuditDataCollector`, `AuditReport` | Le panneau du profileur : les lignes d'une requête, sans leur charge | Implémenté et testé |
| `DbalAuditLogReader`, `ScanningAuditLogReader` | Le journal lu sur les index de la table, chaque ligne soumise à la requête avec `===`, ou en balayant un dépôt | Implémenté et testé |
| `MessengerAuditNotifier`, `TenancyTenantScope`, `SecurityActorResolver`, `SecurityImpersonatorResolver`, `WorkflowAuditListener` | Les adaptateurs du contexte | Implémenté et testé |
| `FeedOnRecorded` | Alimente le segment de chaque message `AuditRecorded` | Implémenté et testé |
| `EntityChangeListener`, `SecurityAuditListener`, `ConsoleAuditListener`, `MessengerAuditListener` | Les sources automatiques : changements d'entités, événements de Security, fin des commandes, messages ([sources.md](sources.md)) | Implémenté et testé |
| `TransactionIds`, `TransactionStamp` | L'unité de travail d'une requête, d'une commande ou d'un message traité par un worker, portée de l'expéditeur au worker par un tampon | Implémenté et testé |
| `ContextPass` | Retire un adaptateur du contexte dont le service manque | Implémenté et testé |

## Erreurs

`ChainConflict` (un `DomainError`) pour une place dans un segment prise deux fois; `UnreadableAnchors` (un
`DomainError`) pour des ancres qui ne se relisent pas; `ExportFailed` (une
`RuntimeException`) pour un lot de faits qui n'est pas arrivé. `Salt::fromBytes()`, `Commitment::fromBytes()`,
`AuditRow::append()`, `Facts`, `Subject`, `SiteSegment::of()`, `AuditQuery` et `Cursor::fromToken()` lèvent
`Phil\Ddd\Exception\InvalidValue` de `phil/ddd`.

## Pas commencé

L'opération d'effacement : l'application supprime le texte en clair et le sel d'un champ et garde l'engagement. Voir
[hash-chain.md](hash-chain.md).
