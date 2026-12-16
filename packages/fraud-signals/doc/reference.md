# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `FraudAssessor` | Runs the signals on a submission, adds up their weights and lets the policy decide; logs the warnings of observation. |
| `Submission` | The facts of an order or a sign-up, checked and bounded; `country()` gives a country by its source. |
| `SubjectKind` | `Order` or `SignUp`. |
| `CountrySource` | `Declared`, `Billing`, `Shipping`, `Card` or `Ip`: where a country of a submission comes from. |
| `Policy` | The `review` and `hold` scores, `observe` and the signals `observing`; `decisionFor()` and `observes()`. |
| `Decision` | `Accept`, `Review` or `Hold`; never a refusal. |
| `Assessment` | The decision, what enforcement would decide, both scores and the findings; `isObserved()`, `reasons()` and `signals()`. |
| `Finding` | What one signal found: its name, reason code, English sentence, parameters, weight and whether it is observed. |
| `Signal\CountryMismatch` | Two known countries of a submission that differ. |
| `Signal\CardAttempts` | Card attempts on an order from a threshold. |
| `Signal\Velocity` | More submissions sharing a fact within a window than a limit, counted by keyed digest. |
| `Signal\ListedIp` | The IP address on a list of IP ranges. |
| `Signal\ListedEmailDomain` | The domain of the email address, or a parent, on a list of domains. |
| `VelocityKey` | `Email`, `ShippingAddress`, `IpNetwork` or `PaymentFingerprint`: the fact a velocity counts by. |
| `Digester` | The keyed digest of a normalized fact, an HMAC-SHA256 under a key derived from the secret by `hash_hkdf()`. |
| `InMemoryCounterStore` | The counters in memory, bounded, for tests, scripts and one process. |
| `IpRangeList` | A list of IPv4 and IPv6 addresses and networks, merged and binary-searched. |
| `DomainList` | A list of email domains, each covering its subdomains. |
| `Contract\SignalInterface` | One signal: its name and what it finds in a submission. |
| `Contract\CounterStoreInterface` | Where the velocity signals count, by keyed digest. |
| `Exception\FraudSignalsExceptionInterface` | Every exception of the package. |
| `Exception\InvalidConfiguration` | A signal, a policy, a store, a bound of a list or a secret out of its bounds. |
| `Exception\InvalidSubmission` | A fact of a submission malformed or too long, named without its value. |
| `Exception\InvalidList` | A list too long or a line that holds no address or domain, with `$listLine`. |

`IpAddress` and `Weight` are internal: the binary forms of an address, and the checks of the numbers a signal or a policy
is built with.
