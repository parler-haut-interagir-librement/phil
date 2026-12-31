# Configuration

The bundle's configuration lives under `phil_guardian_consent`:

```yaml
# config/packages/phil_guardian_consent.yaml
phil_guardian_consent:
    token_keys: ['%env(GUARDIAN_CONSENT_TOKEN_KEY)%', '%env(GUARDIAN_CONSENT_TOKEN_KEY_FORMER)%']
    guardian_key: '%env(GUARDIAN_CONSENT_GUARDIAN_KEY)%'
    features:
        messages: Private messages
        public-profile: Public profile
        classifieds: Classifieds
    notice:
        version: '2026-01'
        url: 'https://example.org/privacy/{version}#minors'
    request_lifetime_days: 7
    retention_days: 30
    default_jurisdiction: CA-QC
    jurisdictions:
        CA-QC: { consent_age: 14, majority_age: 18, time_zone: America/Toronto }
        FR: { consent_age: 15, majority_age: 18, time_zone: Europe/Paris, leap_day: march-1 }
    layout: 'base.html.twig'
    mailer:
        from: 'no-reply@example.org'
        public_origin: 'https://example.org'
    notifier: ~
    guardian_link: ~
    member_directory: App\Consent\Members
    current_member: ~
```

| Option | Default | What it does |
|---|---|---|
| `token_keys` | required | The keys that hash the confirmation tokens, 32 bytes at least: the active one first, then up to seven it replaced. |
| `guardian_key` | required | The key that names a guardian from their address, 32 bytes at least; never changed. |
| `features` | required | The features a guardian consents to one by one, 1 to 64, by name, each with the label the pages and emails show. |
| `notice.version` | required | The version of the text the consent is given on, kept in every proof: letters, digits, `.`, `_`, `+`, `-`. |
| `notice.url` | `null` | Where the pages link to that text; none when null. `{version}` stands for the version shown. |
| `request_lifetime_days` | `7` | The days a request may be answered, 1 to 30. |
| `retention_days` | `30` | The days an unanswered request is kept after it expires, 0 to 365, before the sweep erases it. |
| `default_jurisdiction` | `CA-QC` | The jurisdiction of a member registered without one; it must be one of `jurisdictions`. |
| `jurisdictions` | Québec alone | The jurisdictions served, by ISO 3166 code: the age of consent, the age of majority, the time zone the days are counted in, and `leap_day`, `march-1` or `february-28`, the birthday of a person born on 29 February. |
| `layout` | `@PhilGuardianConsent/layout.html.twig` | The template the pages extend; it defines the blocks `title` and `content`. |
| `mailer.from` | none | The address the emails are sent from. Unset `mailer` when `notifier` names the application's own. |
| `mailer.public_origin` | `null` | The canonical address of the site, such as `https://example.org`, that the links of the emails point to, whatever host the request named. Null takes the host of the request, which `framework.trusted_hosts` must then bound: in the `prod` environment, the bundle refuses to boot when neither is set. `localhost` only in debug mode. |
| `notifier` | `null` | The service id of a `Notifier` of the application, in place of the Mailer one. |
| `guardian_link` | `null` | The service id of a `GuardianLink`, naming the adults who manage a member's account and may withdraw. |
| `member_directory` | `null` | The service id of a `MemberDirectory`, giving a member's name to the guardian and their address for the handover notice. |
| `current_member` | `null` | The service id of a `CurrentMember`; by default, the identifier of the Symfony user signed in. |

Keep every version online and use `{version}` in the address, so that a guardian reads the text they are asked about.
Without it, a request sent on a former version shows that version without a link, and says the text has changed; it may
still be answered.

A feature's name is 1 to 64 lowercase letters, digits, `.`, `_` or `-`, beginning with a letter or a digit, and is
kept as written: `public-profile` stays `public-profile`. A label is shown through the translator, in the domain
`phil_guardian_consent`: give a plain label, or a key the application's translations hold.

The container does not build when a feature, the version of the text or a jurisdiction is one the library refuses,
or when neither `mailer` nor `notifier` sends the confirmation. The keys come from the environment: they are checked
when the services are built, at the first request that needs them.
