<!-- phil-dev source-sha256=5d423fc1dc670791648fdf4f013262bafbc0fd9d23e323d28229d5f3bc298c14 -->
# Signaux

Une évaluation lit une `Submission`, fait tourner chaque signal du `FraudAssessor` dessus, additionne les poids de ce
qu'ils trouvent et laisse la `Policy` décider. Ce document décrit chaque partie.

## La soumission

`Submission::order()` et `Submission::signUp()` prennent les faits par leur nom ; chaque fait est facultatif, et un
signal dont les faits manquent ne trouve rien.

| Fait | Commande | Inscription | Vérifié |
|---|---|---|---|
| `email` | oui | oui | `local@domaine`, sans espace, 254 caractères au plus |
| `ip` | oui | oui | une adresse IPv4 ou IPv6 |
| `declaredCountry`, `ipCountry` | oui | oui | ISO 3166-1 alpha-2, en toute casse |
| `billingCountry`, `shippingCountry`, `cardCountry` | oui | non | ISO 3166-1 alpha-2, en toute casse |
| `shippingAddress` | oui | non | 1 000 caractères au plus |
| `paymentFingerprint` | oui | non | 255 caractères au plus, tel que le donne le fournisseur de paiement |
| `cardAttempts` | oui | non | 0 à 1 000, l'essai réussi compris |

Les faits sont rognés, un fait vide est inconnu, et un fait malformé est refusé par `InvalidSubmission`, dont le message
nomme le fait et jamais sa valeur. Le paquet ne géolocalise pas : `ipCountry` vient de l'application, comme
`cardCountry` du fournisseur de paiement.

## Les signaux

Chaque signal a un nom stable, unique dans son service, et un poids de 1 à 100.

| Signal | Nom | Trouve |
|---|---|---|
| `CountryMismatch($first, $second, $weight)` | `country.<first>-<second>` | les deux pays connus et différents, comme les pays de facturation et de livraison, ou le pays de l'IP et le pays déclaré |
| `CardAttempts($threshold, $weight)` | `card.attempts` | `threshold` essais de carte ou plus sur la commande, de 2 à 1 000 |
| `Velocity($key, $digester, $store, $limit, $windowSeconds, $weight)` | `velocity.<key>` | plus de `limit` soumissions partageant le fait dans la fenêtre, d'une seconde à 30 jours |
| `ListedIp($list, $ranges, $weight)` | `ip.<list>` | l'adresse IP sur la liste |
| `ListedEmailDomain($list, $domains, $weight)` | `email.<list>` | le domaine de l'adresse courriel, ou l'un de ses parents, sur la liste |

Un constat porte le nom de son signal, un code de raison stable `reason` (`country.mismatch`, `card.attempts`,
`velocity.exceeded`, `ip.listed`, `email.domain-listed`), la raison en une phrase anglaise, les `parameters` que la
phrase nomme, pour une traduction, et son poids. Un constat ne contient jamais l'adresse courriel, l'adresse postale ni
l'adresse IP : il peut être journalisé, montré sur un écran de revue ou gardé à côté de la commande.

### Vélocité

`Velocity` compte les soumissions par `VelocityKey` : `Email`, `ShippingAddress`, `IpNetwork` ou `PaymentFingerprint`.
Chaque soumission qui contient le fait est comptée, trouvée ou non, et le compte de sa fenêtre est comparé à la limite.
Une fenêtre s'ouvre à la première soumission sous une clé et dure ses secondes.

Le fait est normalisé, puis changé en condensé à clé par `Digester`, et seul le condensé atteint le magasin :

- une adresse courriel passe en minuscules et perd le `+étiquette` de sa partie locale, de sorte que
  `Ana+shop@Example.org` compte comme `ana@example.org` ;
- une adresse de livraison passe en minuscules et chaque suite d'espaces et de ponctuation devient une espace, de sorte
  que `12, Rue  Ste-Anne` compte comme `12 rue ste anne` ;
- une adresse IP compte par son réseau : son /24 en IPv4, son /64 en IPv6, une adresse IPv4 mappée selon sa forme IPv4 ;
- une empreinte de paiement est prise telle que le fournisseur la donne.

Le condensé est un HMAC-SHA256 sous une clé dérivée du secret de l'application par `hash_hkdf()`, sous le libellé
`phil_fraud_signals.velocity`, et préfixé du genre de fait. Le secret compte au moins 32 octets ; personne sans lui ne
peut éprouver une supposition contre un condensé gardé, et un condensé fait ici ne correspond jamais à un condensé fait
avec le même secret pour un autre usage.

## Le score et la décision

Les poids des constats comptés s'additionnent en `score`, 100 au plus. `Policy::of()` le change en `Decision` :

| Score | Décision |
|---|---|
| sous `review` (30 par défaut) | `Accept` : la soumission continue |
| à partir de `review` | `Review` : elle continue, et une personne la regarde après coup |
| à partir de `hold` (70 par défaut) | `Hold` : elle attend une personne avant de continuer |

`review` va de 1 à 100 et `hold` de `review` à 100 ; ils peuvent être égaux, pour une politique qui ne fait qu'accepter
ou retenir. L'`Assessment` donne la `decision`, le `score`, les `findings` dans l'ordre des signaux, `reasons()` en
phrases anglaises et `signals()`, les noms des signaux qui ont trouvé quelque chose.

## L'observation

Une politique observe avant de retenir qui que ce soit, comme l'option `observe` d'un limiteur compte avant de refuser :

- `Policy::of(observe: true)` : chaque signal tourne et compte comme d'habitude, chaque constat est marqué `observed`,
  et la décision reste `Accept` ;
- `Policy::of(observing: ['ip.tor'])` : seuls ces signaux sont observés, pendant que les autres décident. Un nom
  qu'aucun signal ne porte est refusé à la construction du service, de sorte qu'un nom mal écrit ne laisse jamais un
  signal appliqué par erreur.

L'évaluation garde ce que l'application des règles déciderait dans `wouldBe`, et le score de tous les constats dans
`observedScore` ; `isObserved()` dit si l'observation a épargné la soumission. Quand c'est le cas, le service
journalise un avertissement par son journal PSR-3, qui nomme le genre de soumission, les signaux observés et les deux
décisions — jamais un fait de la soumission. Les raisons des constats observés viennent après celles des constats
comptés, marquées `(observed)`.

## Les listes

Le paquet ne distribue aucune liste. L'application télécharge chacune sous sa licence — les nœuds de sortie de Tor, les
réseaux des hébergeurs et des VPN, les services de courriel jetables —, garde son texte, le rafraîchit à son propre
rythme et le lit une fois par worker :

- `IpRangeList::fromText()` lit une adresse IPv4 ou IPv6, ou un réseau CIDR, par ligne, comme premier mot ; `#` et `;`
  ouvrent un commentaire. Les réseaux sont fusionnés et triés, de sorte qu'une recherche est une dichotomie, quelle que
  soit la longueur de la liste. Les bits d'hôte d'un réseau sont ignorés, et un réseau IPv6 mappé IPv4 de /96 ou plus
  long est lu comme le réseau IPv4 qu'il représente. 4 Mio et 200 000 plages au plus ; un second argument abaisse la
  borne des plages.
- `DomainList::fromText()` lit un domaine ASCII par ligne, un domaine internationalisé sous sa forme `xn--` ; `#` ouvre
  un commentaire. Un domaine couvre ses sous-domaines. 4 Mio, 200 000 domaines et 253 caractères par domaine au plus ;
  un second argument abaisse la borne des domaines.

Une ligne qui ne contient ni l'un ni l'autre est refusée par `InvalidList`, qui la nomme dans `$listLine`, de sorte
qu'une liste qui a changé de format se remarque au lieu d'être lue comme vide. Une adresse sur une liste Tor ou VPN est
souvent une personne qui protège sa vie privée : un tel signal pèse peu à lui seul, et c'est un bon premier candidat
pour `observing`.
