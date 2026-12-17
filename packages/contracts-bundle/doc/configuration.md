# Configuration

The bundle's configuration lives under `phil_contracts`:

```yaml
# config/packages/phil_contracts.yaml
phil_contracts:
    signing_days: 30
    reminders:
        every_days: 7
        ending_days: 30
        batch: 500
    templates:
        volunteer:
            version: 3
            title: Volunteer agreement
            format: markdown
            signers: [volunteer, coordinator]
            order: sequential
            signing_days: 14
            term_months: 12
            body: |
                # Volunteer agreement

                {{ volunteer }} helps at {{ event }} from {{ start }}.
```

| Option | Default | What it does |
|---|---|---|
| `signing_days` | `30` | How many days, 1 to 366, the signers have to sign from sending, unless a template says otherwise. |
| `reminders.every_days` | `7` | How many days, 1 to 366, after their last link a signer who has not signed is sent a new one. |
| `reminders.ending_days` | `30` | How many days, 1 to 366, before its end a contract in force is told it ends. |
| `reminders.batch` | `500` | How many contracts or signers each step of one run handles at most, 1 to 10,000. |
| `templates` | `{}` | The templates, by code: 1 to 64 lowercase letters, digits, `.`, `_` or `-`. |

Each template:

| Option | Default | What it does |
|---|---|---|
| `version` | `1` | Raised at each change of the text: a contract keeps the version it was drafted from. |
| `title` | required | The contract's title, 1 to 255 characters. |
| `format` | `text` | `text`, `markdown` or `html`: how a field's value is escaped into the body. |
| `body` | required | The text, its fields written `{{ name }}`. |
| `signers` | required | The roles that sign, each 1 to 32 lowercase letters, digits, `_` or `-`, in the order a sequential contract asks them. |
| `order` | `sequential` | `sequential`: one signer after the other; `parallel`: all at once. |
| `signing_days` | `null` | How many days, 1 to 366, the signers have to sign; the bundle's `signing_days` when `null`. |
| `term_months` | `null` | How many months, 1 to 120, the contract lasts once signed; no end when `null`. |

A wrong template fails when the container is built.
