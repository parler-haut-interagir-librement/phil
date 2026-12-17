# Configuration

Every option of `phil_verification_marks`, with its default value:

```yaml
# config/packages/phil_verification_marks.yaml
phil_verification_marks:
    store: doctrine                 # or "memory" for tests
    connection: default
    subject_type: member
    policy: ~                       # a VerifierPolicyInterface; the two options below when null
    verifiers: []
    spokespeople: {}                # 'organization:o1': ['member-1']
    proof_name: verification-mark
    profile:
        service: ~                  # a ProfileAddressesInterface
        route: ~
        parameter: id
    http:
        timeout: 5.0
        max_duration: 10.0
        max_bytes: 1048576
        max_redirects: 3
        user_agent: PhilVerificationMarks/0.1
    dns:
        resolver: ~                 # a TxtRecordsInterface; dns_get_record() when null
    members: ~                      # a MemberDirectoryInterface; the Symfony user when null
    pages: true
    layout: '@PhilVerificationMarks/layout.html.twig'
    recheck:
        after: P30D
        grace: P14D
        batch: 100
        schedule:
            enabled: false
            every: 1 hour
            time: '03:00'
    organizations:
        names: ~                    # an OrganizationNamesInterface; phil/organizations-bundle when null and registered
        type: organization
    well_known:
        enabled: false
        name: ~                     # proof_name when null
        tokens: []                  # ['0123456789abcdef0123456789abcdef']
        hosts: {}                   # 'example.org': ['0123456789abcdef0123456789abcdef']
    privacy:
        enabled: true
```

| Option | Default | What it does |
|---|---|---|
| `store` | `doctrine` | Where the marks are kept: the Doctrine DBAL tables, or `memory` for the tests of an application. |
| `connection` | `default` | The Doctrine DBAL connection of the tables. |
| `subject_type` | `member` | The type of the subject the pages and the privacy requests give a member's marks to, 1 to 32 lowercase letters, digits, `_` or `-`. |
| `policy` | `null` | The service that says who may grant marks and speak for an organization. When null, `NamedVerifiers` on the two options below. |
| `verifiers` | `[]` | The members who grant marks, by their identifier. Nobody when empty. |
| `spokespeople` | `{}` | The members who recognize members of an organization, under the key of the organization, `type:id`. |
| `proof_name` | `verification-mark` | The name of a domain proof: the TXT record `_<name>.<domain>` and the file `/.well-known/<name>.txt`. |
| `profile.service` | `null` | The service that gives a subject's profile address. It comes before `route`. |
| `profile.route` | `null` | The route of the profile page; no site can be confirmed when neither is given. |
| `profile.parameter` | `id` | The route's parameter that takes the identifier. |
| `http.timeout` | `5.0` | The seconds a host may stay silent. |
| `http.max_duration` | `10.0` | The seconds a whole read may take, its redirects included. |
| `http.max_bytes` | `1048576` | The bytes of a page kept; the library reads the first mebibyte of a page and 64 KiB of a file. |
| `http.max_redirects` | `3` | The redirects followed, each checked as the first address. |
| `http.user_agent` | `PhilVerificationMarks/0.1` | The User-Agent of the reads. |
| `dns.resolver` | `null` | The service that reads the TXT records. |
| `members` | `null` | The service that names the member signed in and the member a verifier types. When null, the identifier of the Symfony user, and the member as typed. |
| `pages` | `true` | Registers the pages, when TwigBundle is installed. The Twig functions are registered with Twig either way. |
| `layout` | `@PhilVerificationMarks/layout.html.twig` | The template the pages extend; it defines the blocks `title` and `content`. |
| `recheck.after` | `P30D` | How long after its last check a link or a domain is checked again, an ISO 8601 duration from `PT1H` to `P366D`. |
| `recheck.grace` | `P14D` | How long past that a proof that cannot be read keeps its mark, an ISO 8601 duration of up to `P90D`. |
| `recheck.batch` | `100` | How many marks one round checks, 1 to 1000. |
| `recheck.schedule.enabled` | `false` | Checks the links and domains on a Symfony Scheduler schedule. The Flex recipe turns it on. |
| `recheck.schedule.every` | `1 hour` | The period of the rounds, a positive relative time. |
| `recheck.schedule.time` | `03:00` | The UTC time of day, `HH:MM`, the first round starts at. |
| `organizations.names` | `null` | The service that names the organization of a membership mark. When null, the organizations of phil/organizations-bundle when it is registered, else none: the mark shows the key. |
| `organizations.type` | `organization` | The subject type of the organizations of phil/organizations-bundle. |
| `well_known.enabled` | `false` | Serves `/.well-known/<name>.txt` through phil/well-known-bundle, which must be registered, with its routes imported. |
| `well_known.name` | `null` | The name of the proof the other site uses; `proof_name` when null. |
| `well_known.tokens` | `[]` | The tokens other sites gave this site, 32 lowercase hexadecimal characters each, served on every host `hosts` does not name. |
| `well_known.hosts` | `{}` | The tokens of each host, keyed by the host in its lowercase ASCII form. |
| `privacy.enabled` | `true` | Answers the export and the erasure of phil/privacy-bundle, when installed. |

A value the bundle does not take stops the build of the container with a message that names it: a verifier given by
email address, an organization without its type, limits phil/safe-http refuses, a period of thirty minutes, a token
in capitals. So does `well_known` without phil/well-known-bundle.

An application whose users sign in by email address gives its own `members` service: the library refuses an email
address as a member, and the default directory would name the member by it.
