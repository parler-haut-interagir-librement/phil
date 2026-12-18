# Configuration

The bundle's configuration lives under `phil_membership`:

```yaml
# config/packages/phil_membership.yaml
phil_membership:
    timezone: America/Toronto
    levels:
        individual:
            term: anniversary
            months: 12
            grace_days: 30
            quotas: { guest-tickets: 1 }
            offers: [individual-yearly]
            products: [members-tee]
        family:
            term: fixed
            months: 12
            anchor: '09-01'
            grace_days: 30
            attached_members: 4
            quotas: { guest-tickets: 2 }
            offers: [family-yearly, family-monthly]
        pass:
            term: anniversary
            months: 6
            uses: 10
            parallel_use: false
            transferable: true
        honorary:
            term: lifetime
    default_quotas:
        guest-tickets: 0
    reminders:
        days_before: 30
        batch: 500
    organizations: false
```

| Option | Default | What it does |
|---|---|---|
| `timezone` | PHP's default time zone | The organization's time zone, where fixed periods end at midnight. |
| `levels` | none | The levels of membership, by code: 1 to 64 lowercase letters, digits, dots, dashes or underscores. |
| `levels.*.term` | `anniversary` | `anniversary`: from the day of joining or renewing; `fixed`: on the organization's calendar, from the anchor; `lifetime`: never ends. |
| `levels.*.months` | `12` | How many months a period lasts: 1 to 120; a fixed one lasts 1, 2, 3, 4, 6 or 12, so that every year has the same boundaries. |
| `levels.*.anchor` | `01-01` | Where fixed periods start, as `MM-DD` with a day up to 28: `01-01` for the calendar year, `09-01` for a year from September. |
| `levels.*.grace_days` | `0` | How many days, 0 to 366, a membership stays in good standing after its end and renews without a break. |
| `levels.*.uses` | `null` | How many uses a membership serves; `null` for no limit. |
| `levels.*.parallel_use` | `true` | Whether a membership serves two uses over the same time. |
| `levels.*.transferable` | `false` | Whether a membership serves someone other than its holder and attached members. |
| `levels.*.attached_members` | `0` | How many members a holder attaches: a family, an organization's staff. |
| `levels.*.quotas` | none | The quantity of each quota the level grants, by key. |
| `levels.*.offers` | none | The codes of the subscription offers of phil/commerce-subscription-bundle that pay the level; an offer pays one level at most. |
| `levels.*.products` | none | The products the level opens to its members, as the application names them. |
| `default_quotas` | none | The quantity of each quota for someone no level grants it to; zero for a key not listed. |
| `reminders.days_before` | `30` | How many days, 1 to 366, before its end a membership is reminded. |
| `reminders.batch` | `500` | How many reminders one run dispatches at most, 1 to 10,000. |
| `organizations` | `false` | Whether phil/commerce-subscription-bundle reads its organizations from the memberships: a member attached to a membership uses the holder's subscriptions. |

A wrong level — a fixed term of five months, an anchor on the 30th, an offer named by two levels — fails when the
container is built, not when a member joins.
