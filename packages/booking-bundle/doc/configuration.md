# Configuration

The bundle's configuration lives under `phil_booking`:

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    enabled: true
    charges: App\Booking\StripeAppointmentCharges
    appointment_types:
        consultation:
            resource: 0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b
            durations: [30, 60]
            step: 15
            cancellation:
                notice: 1440
                late_fee: '25.00'
                no_show_fee: '40.00'
                currency: CAD
                reschedulable: true
        visite:
            resource: 0193a0c4-8a2b-7c66-8b9f-4d2e3f5a6b7c
            durations: [60]
```

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. |
| `charges` | `null` | The service that charges the fees, an implementation of `AppointmentCharges`. Without one, `cancel()` and `noShow()` return the fee and nothing is charged. |
| `appointment_types` | `{}` | The types offered, by identifier. |
| `appointment_types.*.resource` | required | The identifier of the `phil/reservation-bundle` resource the appointments take. |
| `appointment_types.*.durations` | required | The lengths offered, in minutes, from 1 to 1440, each once; the first is taken when none is asked. |
| `appointment_types.*.step` | `null` | The minutes between two starts `slots()` lists, from 1 to 1440, counted from midnight on the resource's clock; the length asked when left out. A day lists its first 1000 starts at most. |
| `appointment_types.*.cancellation.notice` | `0` | How many minutes before the start a cancellation or a move is still on time; on the last second it still is. |
| `appointment_types.*.cancellation.late_fee` | `null` | The fee of a booked appointment cancelled by its holder past the notice, as a decimal of the currency. |
| `appointment_types.*.cancellation.no_show_fee` | `null` | The fee of a booked appointment its holder missed, as a decimal of the currency. |
| `appointment_types.*.cancellation.currency` | `CAD` | The ISO 4217 code of both fees. |
| `appointment_types.*.cancellation.reschedulable` | `true` | Whether a booked appointment may be moved before the notice. |
| `away_periods` | `null` | The service that gives the absences, an implementation of `AwayPeriods`. |
| `packages` | `false` | Packages of sessions, on `phil/commerce-stored-value-bundle`; needs that bundle. |
| `analytics_site` | `null` | The site of `phil/analytics-bundle` that counts the cancellations of the page; needs that bundle. |
| `page.enabled` | `false` | Turns the [page](page.md) on; any option under `page` does too. |
| `page.secret` | `%kernel.secret%` | The secret of the signed addresses and of the limit, of at least 16 bytes. |
| `page.layout` | `@PhilBooking/layout.html.twig` | The template the pages extend. |
| `page.embed_origins` | `[]` | The sites that may frame the page, each a scheme and a host, with its port if any; `https://*.example.org` names every site under a domain. |
| `page.retention_days` | `90` | The days after which `phil:booking:purge` deletes an ended appointment's personal data, from 1 to 3650. |
| `page.deposits` | `null` | The service that takes the deposits, an implementation of `AppointmentDeposits`; required once a type has one. |
| `page.holder` | `null` | The service that knows who is signed in, an implementation of `CurrentHolder`. |
| `page.rate_limit.enabled` | `true` | Limits the bookings of one network; `rate_limit: false` turns it off. |
| `page.rate_limit.limit` | `10` | The bookings allowed in the interval. |
| `page.rate_limit.interval` | `10 minutes` | The interval. |
| `page.rate_limit.cache_pool` | `cache.app` | The pool that keeps the count, on a store the servers share. |
| `page.rate_limit.single_server` | `false` | Accepts a pool local to the server in production. |
| `page.types` | `{}` | The types that have a page, by the identifier of `appointment_types`. |
| `page.types.*.label` | `null` | The name, or its translation key; the identifier when left out. |
| `page.types.*.description` | `null` | The text under the name, or its translation key. |
| `page.types.*.deposit` | `null` | The deposit, as a decimal of the currency. |
| `page.types.*.currency` | `CAD` | The ISO 4217 code of the deposit. |
| `page.types.*.form` | `null` | The key of the `phil/forms-bundle` form whose questions are asked. |
| `page.types.*.private` | `false` | Opens the type by a private link or a proposal only. |
| `page.types.*.cancellable` | `true` | Whether the visitor may cancel on the page. |
| `page.types.*.continue_url` | `null` | Where the confirmation leads next: an `http` or `https` address, or a path. |

A fee or a deposit is written in quotes, `'25.00'`: a bare number is refused. A fee that is not above zero, a currency
that is not one, or two types with one identifier stop the first use of the `AppointmentTypes` service. The resource
keeps everything else: its hours, its buffers, its minimum notice for a new booking, its own grid of starts, which still
refuses a start of the type's step that is off it, and its reminders, set on the `BookableResource` of
`phil/reservation-bundle`.
