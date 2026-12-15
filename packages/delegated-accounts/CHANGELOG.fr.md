<!-- phil-dev source-sha256=c2c41c3e2b90e36a5c26ddc1e9483be23457fba471710571e4db36f7ef37e81e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/delegated-accounts` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
