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

| Key | Default | Effect |
|---|---|---|
| `connection` | `default`; `null` without DoctrineBundle | The connection of `phil_audit_row`, through `DbalAuditRowRepository`. With `null`, the bundle registers nothing: the application gives its own `AuditRowRepository` and wires the services over it |
| `serializer` | `null` | The service of the `CanonicalSerializer` rows are written with; without it, no `AuditTrail` |
| `anchor_writer` | `null` | The `AnchorWriter`; without it (and without `anchor_file`), no `Anchoring` and no `phil:audit:anchor` |
| `anchor_reader` | `null` | The `AnchorReader` verification reads anchors back with; without it, the chain is verified without anchors. It throws `UnreadableAnchors` when it cannot read them all |
| `anchor_file` | `null` | A `JsonLinesAnchorStore` on that file, as writer and reader when they are not given: append-only only on WORM storage, so for development and tests |
| `dispatch_bus` | `null` | The service id of a Messenger bus each recorded row is dispatched on, as an `AuditRecorded` message that carries its place only ([integrations.md](integrations.md)) |
| `workflow_segment` | `null` | The segment the completed transitions of `Auditable` workflow subjects are recorded in; it needs `serializer`, and the container build fails without it |
| `site_segments` | `false` | Whether the rows of each tenant go to a segment of that tenant's own, chained, anchored and verified on its own ([sites.md](sites.md)) |
| `transaction_id` | `false` | Whether each event carries, in its payload under `transaction_id`, the random identifier of the request, command or worker message it belongs to, carried to the workers by a `TransactionStamp` ([sources.md](sources.md#one-unit-of-work)) |
| `sources.doctrine` | off | The changes of `Auditable` entities, in `segment` (`entities`); `ignore` lists fields left out of every entity; `personal_values` is the service id of a `PersonalValueKeeper` ([sources.md](sources.md#doctrine)); `personal_values_eraser` is that of the `PersonalValueEraser` an erasure request calls ([commitments-and-erasure.md](commitments-and-erasure.md#a-persons-request)) |
| `sources.security` | off | Logins, failed logins, logouts and switches of user, in `segment` (`security`) |
| `sources.console` | off | The end of each command and its exit code, in `segment` (`console`), but for the names in `exclude` |
| `sources.messenger` | off | Messages sent, handled and failed, in `segment` (`messages`), but for the classes in `exclude` |
| `privacy` | on | Whether the trail answers the access and erasure requests of `phil/privacy-bundle`, when it is installed |
| `privacy.account_type` | `account` | The subject type of the rows about a person's account |
| `purge` | off | The purge of the segments whose last row is older than the retention, each removed whole once an anchor holds it; it needs `serializer` and an anchor reader, and the container build fails without them ([purge.md](purge.md)) |
| `purge.older_than` | `null` | The retention, an ISO 8601 duration above zero such as `P7Y`; without it, `phil:audit:purge` asks for `--older-than` |
| `purge.segment` | `audit.purges` | The service segment each purge is recorded in, never purged, and read by verification even when the purge is off |
| `purge.connection` | `null` | The Doctrine connection rows are deleted through, whose account may delete; without it, the trail's |
| `feed.name` | `dashboards` | The feed's name, the key of its places |
| `feed.batch` | `500` | The rows read and sent at once, 1 to 500 |
| `feed.exporter` | `null` | The service id of a `FactExporter` of the application |
| `feed.json_lines` | `null` | A file, or a `php://` stream, the facts are appended to as JSON Lines |
| `feed.json_lines_mode` | `'0600'` | The mode the `json_lines` file is created with, quoted: `'0600'`, `'0640'` or `'0660'`; a file found open to more is not written to ([dashboards.md](dashboards.md)) |
| `feed.otlp.endpoint` | `null` | The logs endpoint of an OpenTelemetry collector the facts are posted to, read by `phil/url`: a host name of two labels at least, or `localhost`; a refused address stops the compilation ([dashboards.md](dashboards.md)) |
| `feed.otlp.service_name` | `symfony` | The `service.name` of the resource |
| `feed.otlp.headers` | `{}` | Headers sent with every request |
| `feed.otlp.http_client` | `http_client` | The service id of the HTTP client |
| `feed.checkpoints` | `null` | The service id of a `FeedCheckpoints`; without it, the table `phil_audit_feed` of the trail's connection |

At most one of `feed.exporter`, `feed.json_lines` and `feed.otlp.endpoint` is set; two fail the container build, and
none registers no feed ([dashboards.md](dashboards.md)).

An unknown key is refused when the container is built.

## Services wired

With a connection:

| Service id | Public | Definition |
|---|---|---|
| `DbalAuditRowRepository`, aliased `AuditRowRepository` | the alias | Over `doctrine.dbal.<connection>_connection` |
| `AuditSchemaListener` | no | `postGenerateSchema` on that connection: migrations create `phil_audit_row` and `phil_audit_feed`, the tenant, the actor and the record's identifier in the connection platform's binary collation ([reading.md](reading.md#exact-comparison)) |
| `AuditTrail` | yes | With `serializer`, the clock, the `TenantScope` and `AuditNotifier` when there are, `site_segments`, and the `TransactionScope` and `ImpersonatorResolver` when there are |
| `DbalAuditLogReader`, aliased `AuditLogReader` | no | Over the same connection |
| `AuditLog` | yes | With the `AuditLogReader` and the `TenantScope` when there is one ([reading.md](reading.md)) |
| `ChainStatus` | yes | With the repository, `TrailVerification` and the `TenantScope` when there is one |
| `MessengerAuditNotifier`, aliased `AuditNotifier` | no | With `dispatch_bus` |
| `TenancyTenantScope`, aliased `TenantScope` | no | When `phil/tenancy-bundle` is registered |
| `SecurityActorResolver`, aliased `ActorResolver` | no | When SecurityBundle is registered |
| `SecurityImpersonatorResolver`, aliased `ImpersonatorResolver` | no | When SecurityBundle is registered: every event under an account taken names the impersonator ([sources.md](sources.md#under-an-account-taken)) |
| `WorkflowAuditListener` | no | With `workflow_segment`, on `workflow.completed` |
| `TrailVerification` | yes | With the anchor reader, when there is one, and `purge.segment` |
| `DbalSegmentPurger`, `Purging` | `Purging` | With `purge`: over `purge.connection`, the anchor reader, the `AuditTrail` and `purge.segment` |
| `phil:audit:purge` | — | With `purge` and Symfony Console |
| `AuditDataCollector` | no | In debug, with WebProfilerBundle: the profiler's panel, and the trail's notifier ([integrations.md](integrations.md#the-rows-of-a-request-in-the-symfony-profiler)) |
| `Anchoring` | yes | With the anchor writer |
| `JsonLinesAnchorStore` | no | With `anchor_file` |
| `phil:audit:verify`, `phil:audit:anchor` | — | With Symfony Console; the second with an anchor writer |
| `JsonLinesFactExporter`, `OtlpLogExporter` | no | With `feed.json_lines`, with `feed.otlp.endpoint` |
| `DbalFeedCheckpoints` | no | With a feed and no `feed.checkpoints` |
| `DashboardFeed` | yes | With a feed: the repository, the exporter, the checkpoints, `feed.name` and `feed.batch` |
| `phil:audit:feed` | — | With a feed and Symfony Console |
| `FeedOnRecorded` | no | With a feed and `dispatch_bus`: a handler of `AuditRecorded` |
| `TransactionIds`, aliased `TransactionScope` | no | With `transaction_id`: on `kernel.request` and `kernel.terminate`, `console.command` and `console.terminate`, and the worker's message events, first and last; stamps a message sent to a transport, and opens its stamp's unit on the worker; reset with the container |
| `EntityChangeListener` | no | With `sources.doctrine`: `onFlush` and `postFlush` on every connection |
| `AuditPrivacy` | no | With `phil/privacy-bundle` and `privacy`: its exporter and its eraser |
| `SecurityAuditListener`, `ConsoleAuditListener`, `MessengerAuditListener` | no | With `sources.security`, `sources.console`, `sources.messenger` |

Do not alias `CanonicalSerializer` to a single implementation if you expect more than one version: each row
records the version it was serialized under ([serialization-door.md](serialization-door.md)).

The partitioning of the table, the database roles that may insert and select — and never update or delete —, the
account the purge deletes with, the events it records itself and, outside the Doctrine source, the fields declared
personal are all the application's.
