# Privacy requests

With `phil/privacy-bundle` installed, the bundle answers its access and erasure requests, as Québec's Law 25 asks of a
business that keeps personal information: `Infrastructure\Privacy\AbandonedCartPrivacy` is registered as the module
`abandoned_cart`, tagged `phil_privacy.exporter` and `phil_privacy.eraser`. Set `privacy: false` to leave it out.

## Who the person is

The package keeps its records by email address, and a request names a person by an opaque identifier. The
`Application\Port\SubjectAddresses` port turns one into the other:

| Method | Contract |
|---|---|
| `addressesOf(string $subject): list<EmailAddress>` | The addresses the person is known by here, none when the identifier names nobody |

The default, `Infrastructure\Privacy\SubjectIsAddress`, reads the identifier as the address itself, as
`phil/privacy-bundle` names a person who wrote without an account. An application whose accounts have identifiers of
their own aliases the port to a service that gives the addresses of the account, every address the customer verified
included:

```yaml
# config/services.yaml
services:
    Phil\AbandonedCartBundle\Application\Port\SubjectAddresses: '@App\Customer\CustomerAddresses'
```

## The export

For each address of the person, the section `abandoned_cart` lists:

| Key | Holds |
|---|---|
| `consents` | Every change of consent, the oldest first: `address`, `choice` (`given` or `withdrawn`), `at`, `source` and the `wording` the customer agreed to |
| `carts` | Every cart watched, by order number: `order`, `address`, `language`, `last_activity_at`, `reminded_at`, `reopen_link_until`, `unsubscribe_link_until`, `end` and `ended_at` |

Dates are in ISO 8601 with their offset. The hashes of the links stay out: they identify no one and would serve no one.
A person with nothing here gets an empty section.

## The erasure

The erasure deletes the watched carts of every address of the person, reported as `Deleted`, and withdraws a consent
that still holds, recorded as `ConsentSource::Erasure`: the address is never reminded again. The consent history is
reported as `Survives`. CASL puts on the sender the proof of consent for every message it sent (s. 13), and a proceeding
may be brought for three years: the history is kept that long after its withdrawal, as Law 25 allows of what a legal
obligation requires. Running the erasure again adds nothing and reports the same, as `phil/privacy-bundle` asks of every
eraser.

`AbandonedCarts::purgeConsents()`, which `phil:abandoned-cart:purge` runs, deletes the histories whose last record is a
withdrawal older than `consent_proof_years`, 3 by default and 10 at most, an erasure's or any other. A history whose
consent still holds is kept: it is the proof of the reminders to come.

A cart that the application watches again after the erasure is not kept: its address no longer has a consent.
