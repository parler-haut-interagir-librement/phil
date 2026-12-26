<!-- phil-dev source-sha256=22ae3adea2f4589d7ec3a5216ec006ce7164a9c4c78bd82806346c6db6c27fe7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/delegated-accounts` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `DelegatedAccounts::SIGN_IN_RIGHT`, `identity.sign-in` : le droit de se connecter au nom du sujet par un fournisseur
  d'identité.

### Modifié

- **Rupture.** `WITHHELD_RIGHTS` contient aussi `identity.sign-in` : `defaultRights()` l'écarte, et il n'est accordé
  qu'avec `allowWithheldRights: true`. Une application qui donne sa propre liste l'y ajoute. Voir
  [Mise à niveau](doc/fr/upgrading.md#de-la-01-à-la-02).

### Corrigé

- `revoke()` avance une révocation prévue pour plus tard : la plus proche des deux l'emporte, alors que la première
  écrite restait et que l'accès durait jusqu'à sa date. `handOver()` met fin à la délégation d'un tuteur dont la
  révocation est encore à venir.

### Sécurité

- **Rupture.** `grant()` refuse une délégation qui ne nomme aucun droit, et une délégation déjà gardée ainsi ne tient
  plus : n'importe qui pouvait en accorder une sur n'importe quel compte, et elle suffisait pour y basculer.
- L'adaptateur de la revendication `act` montré dans la documentation demande `identity.sign-in` : il acceptait toute
  délégation, et une bénévole qui peut seulement lire des billets se connectait partout au nom du compte représenté.
- Une délégation ne tient que pour l'acteur exact qu'elle nomme, même quand la base de données du stockage confond la
  casse ou les accents.

## 0.1.0-alpha - 2026-12-15

### Ajouté

- `Delegation` : un compte qui agit pour un autre, avec des droits exacts, d'un début à une fin, sans fin, ou avec une
  fin que sa source n'a pas donnée, qui ne tient jamais ; semi-ouverte ; un compte n'agit jamais pour lui-même.
- `DelegationKind` (`Guardian`, `Assistant`) et `DelegationStatus` (`Upcoming`, `Active`, `Expired`, `Revoked`,
  `EndUnknown`).
- `DelegatedAccounts` : `grant()` refuse un droit que n'a pas qui accorde et le nomme, et retient `payment` et
  `account.erase` sauf demande ; `revoke()` ; `may()` vérifie un droit exact, dans le contexte de la délégation ;
  `rightsOf()` ; `allows()` et `actingFor()`, les deux questions de la revendication `act` ; `switchTo()`,
  `actingAs()` et `switchBack()`, chaque maillon de la chaîne revérifié à chaque appel, jusqu'à 5 maillons ; un tuteur
  n'agit que pour un mineur, et `handOver()` met fin à ses délégations le jour de la majorité de l'enfant ;
  `endingDuring()` liste les délégations qui s'arrêtent pendant un quart, `history()` celles qui ont pris fin.
- `Rights` : noms en minuscules reliés par des points, droits qui manquent à qui accorde, motifs avec `*` pour
  l'affichage seulement.
- `ActingChain`, `Contract\DelegationStore`, `Contract\ActingStore`, `Contract\Minors`, `Contract\SwitchListener`,
  `InMemoryDelegationStore`, `InMemoryActingStore` et `NoMinors`.
- `DelegatedAccountsException`, `InvalidDelegation`, `DelegationRefused` et `SwitchRefused`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
