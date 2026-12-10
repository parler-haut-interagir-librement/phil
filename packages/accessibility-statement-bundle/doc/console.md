# Console

`phil:accessibility-statement:generate` writes the next version of the statement from the latest audit, with the
`StatementGenerator` of `phil/accessibility-statement`, and publishes it. It is registered when `audit` is enabled.

```sh
bin/console phil:accessibility-statement:generate
bin/console phil:accessibility-statement:generate --dry-run
bin/console phil:accessibility-statement:generate --format=json
```

| Option | Means |
|---|---|
| `--dry-run` | Shows the next version without publishing it. |
| `--format` | `text`, a summary — target, status, evaluation and a table of the non-conformities —, or `json`, the statement as the data the configuration takes. |

With the `config` source, the command cannot publish: it shows the next version, which is written in the
configuration by hand — `--format=json` gives it.

| Exit code | When |
|---|---|
| 0 | the version is published, or shown |
| 1 | no statement is published yet, or no audit is there to read |
| 2 | a report cannot be read, the version cannot be published, or the format is unknown |

## Reviewing a version

`phil:accessibility-statement:review` records that a version kept in the table was found still accurate: the page
shows the date of the last review apart from the publication. It is registered with the `doctrine` source; a statement
of the configuration is reviewed by writing `reviewed_at` there.

```sh
bin/console phil:accessibility-statement:review 3
bin/console phil:accessibility-statement:review 3 --at=2026-12-08
bin/console phil:accessibility-statement:review 3 --at=2026-12-08T14:00:00-05:00
```

| Option | Means |
|---|---|
| `--at` | When the review was done, a date (midnight UTC) or a moment with its offset; now by default. |

The moment is kept in UTC. A review before the publication of the version, before the review already recorded, or
still to come is refused; nothing else of the version changes.

| Exit code | When |
|---|---|
| 0 | the review is recorded |
| 1 | the table does not keep that version, or the moment is refused |
| 2 | the version is not a number from 1, or the moment does not read (`StatementReader::moment()`) |

## The audit directory

By default the audit is the directory `var/accessibility`: one JSON report of `phil/accessibility-check` per page,
named after it, such as

```sh
bin/console phil:accessibility:check templates/pages/home.html --format=json > var/accessibility/home.json
bin/console phil:accessibility:check templates/pages/events.html --format=json > var/accessibility/events.json
bin/console phil:accessibility-statement:generate
```

The audit is dated by the newest report; its method is `audit.method`, its report `audit.report_url`. A file whose name
starts with a dot, a file that does not end with `.json` and a subdirectory are left alone; a directory of more than
1 000 reports, or a report larger than 5 MiB, is refused before it is read. An audit that checks the pages some other
way gives an `AuditSource` service of its own ([Extension points](extension-points.md)).
