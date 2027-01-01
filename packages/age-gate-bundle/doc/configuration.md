# Configuration

The bundle's configuration lives under `phil_age_gate`:

```yaml
# config/packages/phil_age_gate.yaml
phil_age_gate:
    thresholds: [14, 18]
    store: ~
    form: true
```

| Option | Default | What it does |
|---|---|---|
| `thresholds` | `[14, 18]` | The ages the brackets are cut at, increasing whole years from 1 to 150: `[14, 18]` offers under 14, 14 to 17, 18 and over. A content item's minimum age is 0 or one of them. Adding a threshold can leave an answer already given undetermined until the session ends, and the form does not come back: the page must say so. |
| `store` | `null` | The application's service implementing `AgeSignalStore` of phil/age-gate, in place of the session. A store that outlives the visit makes the notice of the form untrue: replace `form.privacy`. |
| `form` | `true` | The neutral form and its answer; `false` registers neither, for an application that only accepts signals from elsewhere. |

Every bracket is shown whatever the page asks: choose thresholds that the site's content needs, no more, so that the
form stays short. `[13, 14, 16, 18]` serves content for 13, 14 (the age of consent in Quebec), 16 and 18 years and
over.
