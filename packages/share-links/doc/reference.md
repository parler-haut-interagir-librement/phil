# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `ShareLinks` | Creates links, opens them for their visitors, counts the visits, alerts past a threshold, revokes and lists them |
| `ShareLink` | A named link to a resource or its subtree, with the hash of its token, its expiry, password, threshold and revocation |
| `ShareLinkStatus` | `Active`, `Expired` or `Revoked` at a moment |
| `SharedResource` | What a link opens: the application's type and identifier |
| `IssuedLink` | A new link, with the only copy of its token |
| `Opening` | The link a visitor opened, or the refusal |
| `Refusal` | Why a link did not open, in the order the checks run |
| `TokenHasher` | Makes the tokens, tells a well-formed one, and gives the keyed hash they are looked up by |
| `Visitor` | The address and user agent of a visit, read only for its fingerprint |
| `VisitCount` | The openings of a link, in total and by distinct visitors of each day |
| `ResponseHeaders` | The headers of every page a link opens |
| `Contract\ShareLinkStore` | Where the links are kept, revoked and expired ones included |
| `Contract\MarksShareLinks` | A store that writes the alert and the revocation of a link each on its own |
| `Contract\RenewsPasswordHash` | A store that also renews the hash of a password, at an opening with the right one |
| `Contract\VisitStore` | Where the openings and the fingerprints of each day are counted |
| `Contract\DailySalts` | One random salt per day, forgotten once the day is over |
| `Contract\Hierarchy` | The containers above a resource |
| `Contract\SharingPolicy` | Whether links may open a resource |
| `Contract\ThresholdListener` | Told once when a link reaches its alert threshold |
| `InMemoryShareLinkStore`, `InMemoryVisitStore`, `InMemoryDailySalts` | Stores for tests and scripts |
| `NoHierarchy` | The hierarchy of resources without containers |
| `SharingAllowed` | The policy that never turns sharing off |
| `Exception\ShareLinksException` | Every exception of the package |
| `Exception\InvalidShareLink` | A link, a resource, a secret or a setting that breaks a rule of its form |
| `Exception\SharingRefused` | A link that cannot be created where sharing is off, or an unknown link to revoke |
