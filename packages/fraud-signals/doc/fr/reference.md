<!-- phil-dev source-sha256=5d270125828a7b6b28de346950c1811dff62b64079e868ba893dff5bca51e114 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `FraudAssessor` | Fait tourner les signaux sur une soumission, additionne leurs poids et laisse la politique décider ; journalise les avertissements de l'observation. |
| `Submission` | Les faits d'une commande ou d'une inscription, vérifiés et bornés ; `country()` rend un pays selon sa source. |
| `SubjectKind` | `Order` ou `SignUp`. |
| `CountrySource` | `Declared`, `Billing`, `Shipping`, `Card` ou `Ip` : d'où vient un pays d'une soumission. |
| `Policy` | Les scores `review` et `hold`, `observe` et les signaux `observing` ; `decisionFor()` et `observes()`. |
| `Decision` | `Accept`, `Review` ou `Hold` ; jamais un refus. |
| `Assessment` | La décision, ce que l'application des règles déciderait, les deux scores et les constats ; `isObserved()`, `reasons()` et `signals()`. |
| `Finding` | Ce qu'un signal a trouvé : son nom, son code de raison, sa phrase anglaise, ses paramètres, son poids et s'il est observé. |
| `Signal\CountryMismatch` | Deux pays connus d'une soumission qui diffèrent. |
| `Signal\CardAttempts` | Des essais de carte sur une commande à partir d'un seuil. |
| `Signal\Velocity` | Plus de soumissions partageant un fait dans une fenêtre qu'une limite, comptées par condensé à clé. |
| `Signal\ListedIp` | L'adresse IP sur une liste de plages IP. |
| `Signal\ListedEmailDomain` | Le domaine de l'adresse courriel, ou un parent, sur une liste de domaines. |
| `VelocityKey` | `Email`, `ShippingAddress`, `IpNetwork` ou `PaymentFingerprint` : le fait par lequel une vélocité compte. |
| `Digester` | Le condensé à clé d'un fait normalisé, un HMAC-SHA256 sous une clé dérivée du secret par `hash_hkdf()`. |
| `InMemoryCounterStore` | Les compteurs en mémoire, bornés, pour les tests, les scripts et un seul processus. |
| `IpRangeList` | Une liste d'adresses et de réseaux IPv4 et IPv6, fusionnés et cherchés par dichotomie. |
| `DomainList` | Une liste de domaines de courriel, chacun couvrant ses sous-domaines. |
| `Contract\SignalInterface` | Un signal : son nom et ce qu'il trouve dans une soumission. |
| `Contract\CounterStoreInterface` | Là où les signaux de vélocité comptent, par condensé à clé. |
| `Exception\FraudSignalsExceptionInterface` | Toutes les exceptions du paquet. |
| `Exception\InvalidConfiguration` | Un signal, une politique, un magasin, une borne de liste ou un secret hors de ses bornes. |
| `Exception\InvalidSubmission` | Un fait d'une soumission malformé ou trop long, nommé sans sa valeur. |
| `Exception\InvalidList` | Une liste trop longue ou une ligne qui ne contient ni adresse ni domaine, avec `$listLine`. |

`IpAddress` et `Weight` sont internes : les formes binaires d'une adresse, et les vérifications des nombres avec lesquels
un signal ou une politique est construit.
