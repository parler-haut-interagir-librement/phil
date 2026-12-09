# The register of anonymizations

In Québec, a business whose purposes are achieved destroys the personal information, or anonymizes it to use it for
serious and legitimate purposes (section 23 of the *Act respecting the protection of personal information in the
private sector*, chapter P-39.1). The *Regulation respecting the anonymization of personal information* (chapter A-2.1,
r. 0.1) says how, and asks for a register of what was anonymized. The bundle keeps that register; it computes no risk
and anonymizes nothing.

Destruction stays the default way, and needs no register: the retention schedule purges what has served its purpose
([retention.md](retention.md)). A copy made with `phil:privacy:anonymize` is not anonymized information either: it keeps
its keys, and stays personal information ([anonymization.md](anonymization.md#in-québec-the-copy-is-still-personal-information)).
Turn the register on only when the business really anonymizes information to keep it.

## What Québec asks

| Section of r. 0.1 | What it asks | What the bundle keeps |
|---|---|---|
| 3 | The purposes the anonymized information will be used for, set before anonymizing it. | `--purposes`, required. |
| 4 | The process is supervised by a person qualified in the field. | `--supervisor`, required: who that person is. |
| 5 | The direct identifiers are removed first, then a preliminary analysis of the re-identification risks is done. | Nothing: the work of the qualified person. |
| 6 | Anonymization techniques recognised by the best practices, with protection and security measures proportionate to the sensitivity, the purposes and the distribution of the information. | `--techniques`: the techniques used and the measures, required once the analysis is recorded. |
| 7 | An analysis of the re-identification risks — individualisation, correlation, inference — shows that it is reasonable to expect, at all times, that the person can no longer be identified, directly or indirectly. | `--analysed`: the date the analysis was completed. Without it, the line is not anonymized information. |
| 8 | The analysis is reassessed periodically, against technological advances and the information available. | `--reassessed`: the date of the last reassessment; the next one, a period after the last analysis, and a reminder once it has come. |
| 9 | A register: a description of the information, the purposes, the techniques and measures, and the date of the analysis and of its updates. | The table `phil_privacy_anonymization`; `phil:privacy:anonymizations` prints it. |

The analysis itself belongs to the qualified person: what counts as a reasonable expectation, which techniques
suffice, when the information is no longer anonymized. The bundle keeps what they record, and says when a line has no
analysis or a reassessment due.

## Turning it on

```yaml
# config/packages/phil_privacy.yaml
phil_privacy:
    anonymization_register:
        enabled: true
        reassess_every: P1Y         # from the last analysis to the next reassessment
        reminder_frequency: 1 day   # how often the schedule warns about the reassessments due
```

The register needs the clock and a store: the table of the bundle on the Doctrine DBAL connection, or a service of the
application named by `anonymization_register.store`. A missing one fails the build. The table comes with the next
`doctrine:migrations:diff` ([installation.md](installation.md#the-tables)).

The regulation sets no period for the reassessments; `P1Y` is a default, not a rule. The qualified person may set the
date of each line with `--next-reassessment`.

## Recording a line

A line is recorded once the purposes are set, before the information is anonymized, then completed:

```bash
bin/console phil:privacy:anonymization --information="Orders of 2025, by postal area" \
    --purposes="Yearly sales study" --supervisor="Jane Roe, statistician"
# Line 0193… recorded, not anonymized: until the analysis of the re-identification risks is recorded (section 7),
# the information stays personal.

bin/console phil:privacy:anonymization --id=0193… \
    --techniques="Postal code cut to its first three characters; groups under 10 people suppressed" \
    --analysed=2026-11-20
# Line 0193… recorded, anonymized; next reassessment on 2027-11-20 (section 8).
```

With `--id`, the options given replace the values of the line and the others stay. `--analysed` or `--reassessed` sets
the next reassessment `reassess_every` after the date it gives, the reassessment's when both are given, unless `--next-reassessment` gives it; an update that
records no new analysis keeps the date already set. A line is refused when it lacks its purposes or its supervisor,
when it records an analysis without its techniques, a reassessment without an analysis, an analysis dated after now, or
a next reassessment that does not come after the last analysis.

| Option | What it records |
|---|---|
| `--id` | The line to update; a new line without it. |
| `--information` | A description of the personal information anonymized. |
| `--purposes` | What the anonymized information is used for (section 3). |
| `--supervisor` | The qualified person who supervises the process (section 4). |
| `--techniques` | The techniques used, and the protection and security measures (section 6). |
| `--analysed` | When the analysis of the re-identification risks was completed (section 7). |
| `--reassessed` | When that analysis was last updated (section 8). |
| `--next-reassessment` | When it is to be reassessed next. |

## The status of a line

| Status | When |
|---|---|
| `not_anonymised` | No analysis is recorded: the information is still personal, at best de-identified. |
| `anonymised` | An analysis is recorded, and its next reassessment has not come. |
| `reassessment_due` | The date of the next reassessment has come: until it is recorded, the business cannot show that the information is still anonymized. |

A reassessment that finds the information can be re-identified again ends its anonymized use: the business destroys
it, or anonymizes it again with another analysis. The register does not decide it.

## Printing the register and the reminders

```bash
bin/console phil:privacy:anonymizations                # Markdown, the copy to hand to the Commission
bin/console phil:privacy:anonymizations --format=json
bin/console phil:privacy:anonymizations --due          # only the reassessments that have come; fails when there is one
```

With `symfony/scheduler` and a message bus, the schedule `phil_privacy` warns in the log, at `reminder_frequency`, for
each line whose reassessment has come, naming the line by its identifier only; the warning comes back at each tick
until the reassessment is recorded. Without a logger, the reminder is left out of the schedule, and `--due`, run by
cron, gives the same answer by its exit code.

## Not covered

- Computing a risk, removing identifiers or applying a technique: `ip-anonymizer` offers techniques, the
  `SmallNumberSuppression` of `analytics-bundle` masks small counts, and neither makes information anonymized on its
  own.
- Unpublishing a data set whose reassessment fails: the work of the code that publishes it.
- The register of processing of the application ([export-and-erasure.md](export-and-erasure.md#the-register-of-processing)),
  which is another register.
