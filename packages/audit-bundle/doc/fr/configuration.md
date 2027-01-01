<!-- phil-dev source-sha256=db28978500a9327233782242d4c191753c73e1f30de6fe93b25049e8a62db333 -->
# Configuration

```yaml
# config/packages/phil_audit.yaml
phil_audit:
    connection: default                      # the Doctrine connection of the table; null: your own repository
    serializer: App\Audit\CanonicalSerializerV1   # your frozen CanonicalSerializer
    anchor_writer: App\Audit\ObjectLockAnchors    # to append-only storage
    anchor_reader: App\Audit\ObjectLockAnchors    # reads them back for verification
    # anchor_file: '%kernel.project_dir%/var/audit-anchors.jsonl'   # development only
    dispatch_bus: messenger.bus.default           # each recorded row dispatched as an AuditRecorded message
    workflow_segment: states                      # each transition of an Auditable subject recorded there
    site_segments: true                           # each tenant's rows in a chain of its own
    transaction_id: true                          # the rows of one request, message or command linked
    sources:                                      # events the bundle records itself, each behind its key
        doctrine: { ignore: [updatedAt], personal_values: App\Audit\PersonalValues }
        security: true
        console: { exclude: ['app:heartbeat'] }
        messenger: true
    purge:                                        # segments older than the retention removed whole
        older_than: P7Y
    feed:                                         # the facts sent to dashboards, identifiers only
        json_lines: '%kernel.logs_dir%/audit-facts.jsonl'
```

| Clé | Valeur par défaut | Effet |
|---|---|---|
| `connection` | `default`; `null` sans DoctrineBundle | La connexion de `phil_audit_row`, par `DbalAuditRowRepository`. Avec `null`, le bundle n'enregistre rien : l'application fournit son propre `AuditRowRepository` et câble les services par-dessus |
| `serializer` | `null` | Le service du `CanonicalSerializer` avec lequel les lignes sont écrites; sans lui, aucun `AuditTrail` |
| `anchor_writer` | `null` | L'`AnchorWriter`; sans lui (et sans `anchor_file`), ni `Anchoring` ni `phil:audit:anchor` |
| `anchor_reader` | `null` | L'`AnchorReader` avec lequel la vérification relit les ancres; sans lui, la chaîne est vérifiée sans ancres. Il lève `UnreadableAnchors` quand il ne peut pas toutes les lire |
| `anchor_file` | `null` | Un `JsonLinesAnchorStore` sur ce fichier, comme auteur et lecteur quand ils ne sont pas fournis : en ajout seul uniquement sur un stockage WORM, donc pour le développement et les tests |
| `dispatch_bus` | `null` | L'identifiant de service d'un bus de Messenger sur lequel chaque ligne consignée est envoyée, sous la forme d'un message `AuditRecorded` qui ne porte que son emplacement ([integrations.md](integrations.md)) |
| `workflow_segment` | `null` | Le segment où sont consignées les transitions terminées des sujets `Auditable` d'un workflow; il exige `serializer`, et la construction du conteneur échoue sans lui |
| `site_segments` | `false` | Si les lignes de chaque locataire vont dans un segment qui lui est propre, chaîné, ancré et vérifié séparément ([sites.md](sites.md)) |
| `transaction_id` | `false` | Si chaque événement porte, dans sa charge sous `transaction_id`, l'identifiant aléatoire de la requête, de la commande ou du message traité par un worker auquel il appartient, porté jusqu'aux workers par un `TransactionStamp` ([sources.md](sources.md#une-unité-de-travail)) |
| `sources.doctrine` | éteinte | Les changements des entités `Auditable`, dans `segment` (`entities`) ; `ignore` nomme les champs laissés hors de toute entité ; `personal_values` est l'identifiant de service d'un `PersonalValueKeeper` ([sources.md](sources.md#doctrine)) ; `personal_values_eraser` est celui du `PersonalValueEraser` qu'appelle une demande d'effacement ([commitments-and-erasure.md](commitments-and-erasure.md#la-demande-dune-personne)) |
| `sources.security` | éteinte | Les connexions, les échecs, les déconnexions et les changements d'utilisateur, dans `segment` (`security`) |
| `sources.console` | éteinte | La fin de chaque commande et son code de sortie, dans `segment` (`console`), sauf les noms de `exclude` |
| `sources.messenger` | éteinte | Les messages envoyés, traités et en échec, dans `segment` (`messages`), sauf les classes de `exclude` |
| `privacy` | allumée | Si la piste répond aux demandes d'accès et d'effacement de `phil/privacy-bundle`, quand il est installé |
| `privacy.account_type` | `account` | Le type de fiche des lignes qui portent sur le compte d'une personne |
| `purge` | éteinte | La purge des segments dont la dernière ligne est plus vieille que la durée de conservation, chacun retiré en entier une fois qu'une ancre le tient ; elle demande `serializer` et un lecteur d'ancres, et la construction du conteneur échoue sans eux ([purge.md](purge.md)) |
| `purge.older_than` | `null` | La durée de conservation, une durée ISO 8601 au-dessus de zéro comme `P7Y` ; sans elle, `phil:audit:purge` demande `--older-than` |
| `purge.segment` | `audit.purges` | Le segment de service où chaque purge est consignée, jamais purgé, et lu par la vérification même quand la purge est éteinte |
| `purge.connection` | `null` | La connexion Doctrine par laquelle les lignes sont supprimées, dont le compte peut supprimer ; sans elle, celle de la piste |
| `feed.name` | `dashboards` | Le nom de l'alimentation, la clé de ses emplacements |
| `feed.batch` | `500` | Le nombre de lignes lues et envoyées à la fois, de 1 à 500 |
| `feed.exporter` | `null` | L'identifiant de service d'un `FactExporter` de l'application |
| `feed.json_lines` | `null` | Un fichier, ou un flux `php://`, auquel les faits sont ajoutés en JSON Lines |
| `feed.json_lines_mode` | `'0600'` | Le mode avec lequel le fichier `json_lines` est créé, entre guillemets : `'0600'`, `'0640'` ou `'0660'`; un fichier trouvé ouvert à plus ne reçoit rien ([dashboards.md](dashboards.md)) |
| `feed.otlp.endpoint` | `null` | Le point de terminaison des journaux d'un collecteur OpenTelemetry auquel les faits sont envoyés par POST, lu par `phil/url` : un nom d'hôte d'au moins deux étiquettes, ou `localhost`; une adresse refusée arrête la compilation ([dashboards.md](dashboards.md)) |
| `feed.otlp.service_name` | `symfony` | Le `service.name` de la ressource |
| `feed.otlp.headers` | `{}` | Les en-têtes envoyés avec chaque requête |
| `feed.otlp.http_client` | `http_client` | L'identifiant de service du client HTTP |
| `feed.checkpoints` | `null` | L'identifiant de service d'un `FeedCheckpoints`; sans lui, la table `phil_audit_feed` de la connexion de la piste |

Au plus un de `feed.exporter`, `feed.json_lines` et `feed.otlp.endpoint` est défini; deux font échouer la construction
du conteneur, et aucun n'enregistre d'alimentation ([dashboards.md](dashboards.md)).

Une clé inconnue est refusée à la construction du conteneur.

## Services câblés

Avec une connexion :

| Identifiant de service | Public | Définition |
|---|---|---|
| `DbalAuditRowRepository`, alias `AuditRowRepository` | l'alias | Sur `doctrine.dbal.<connection>_connection` |
| `AuditSchemaListener` | non | `postGenerateSchema` sur cette connexion : les migrations créent `phil_audit_row` et `phil_audit_feed`, le locataire, l'acteur et l'identifiant de l'enregistrement dans la collation binaire de la plateforme de la connexion ([reading.md](reading.md#comparaison-exacte)) |
| `AuditTrail` | oui | Avec `serializer`, l'horloge, le `TenantScope` et l'`AuditNotifier` quand il y en a, `site_segments`, et le `TransactionScope` et l'`ImpersonatorResolver` quand il y en a |
| `DbalAuditLogReader`, alias `AuditLogReader` | non | Sur la même connexion |
| `AuditLog` | oui | Avec l'`AuditLogReader` et le `TenantScope` quand il y en a un ([reading.md](reading.md)) |
| `ChainStatus` | oui | Avec le dépôt, `TrailVerification` et le `TenantScope` quand il y en a un |
| `MessengerAuditNotifier`, alias `AuditNotifier` | non | Avec `dispatch_bus` |
| `TenancyTenantScope`, alias `TenantScope` | non | Quand `phil/tenancy-bundle` est enregistré |
| `SecurityActorResolver`, alias `ActorResolver` | non | Quand SecurityBundle est enregistré |
| `SecurityImpersonatorResolver`, alias `ImpersonatorResolver` | non | Quand SecurityBundle est enregistré : chaque événement sous un compte emprunté nomme l'emprunteur ([sources.md](sources.md#sous-un-compte-emprunté)) |
| `WorkflowAuditListener` | non | Avec `workflow_segment`, sur `workflow.completed` |
| `TrailVerification` | oui | Avec le lecteur d'ancres, s'il y en a un, et `purge.segment` |
| `DbalSegmentPurger`, `Purging` | `Purging` | Avec `purge` : sur `purge.connection`, le lecteur d'ancres, l'`AuditTrail` et `purge.segment` |
| `phil:audit:purge` | — | Avec `purge` et Symfony Console |
| `AuditDataCollector` | non | En débogage, avec WebProfilerBundle : le panneau du profileur, et le notificateur de la piste ([integrations.md](integrations.md#les-lignes-dune-requête-dans-le-profileur-de-symfony)) |
| `Anchoring` | oui | Avec l'auteur d'ancres |
| `JsonLinesAnchorStore` | non | Avec `anchor_file` |
| `phil:audit:verify`, `phil:audit:anchor` | — | Avec Symfony Console; la seconde avec un auteur d'ancres |
| `JsonLinesFactExporter`, `OtlpLogExporter` | non | Avec `feed.json_lines`, avec `feed.otlp.endpoint` |
| `DbalFeedCheckpoints` | non | Avec une alimentation et sans `feed.checkpoints` |
| `DashboardFeed` | oui | Avec une alimentation : le dépôt, l'exportateur, les emplacements, `feed.name` et `feed.batch` |
| `phil:audit:feed` | — | Avec une alimentation et Symfony Console |
| `FeedOnRecorded` | non | Avec une alimentation et `dispatch_bus` : un *handler* de `AuditRecorded` |
| `TransactionIds`, alias `TransactionScope` | non | Avec `transaction_id` : sur `kernel.request` et `kernel.terminate`, `console.command` et `console.terminate`, et les événements de message du worker, en premier et en dernier ; estampille un message envoyé à un transport, et ouvre l'unité de son tampon sur le worker ; remis à zéro avec le conteneur |
| `EntityChangeListener` | non | Avec `sources.doctrine` : `onFlush` et `postFlush` sur chaque connexion |
| `AuditPrivacy` | non | Avec `phil/privacy-bundle` et `privacy` : son exportateur et son effaceur |
| `SecurityAuditListener`, `ConsoleAuditListener`, `MessengerAuditListener` | non | Avec `sources.security`, `sources.console`, `sources.messenger` |

Ne faites pas de `CanonicalSerializer` l'alias d'une seule implémentation si vous prévoyez plus d'une version : chaque
ligne consigne la version sous laquelle elle a été sérialisée ([serialization-door.md](serialization-door.md)).

Le partitionnement de la table, les rôles de base de données qui peuvent insérer et sélectionner (et jamais modifier ni
supprimer), le compte avec lequel la purge supprime, les événements qu'elle enregistre elle-même et, hors de la source
Doctrine, les champs déclarés personnels relèvent tous de l'application.
