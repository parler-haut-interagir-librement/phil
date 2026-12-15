<!-- phil-dev source-sha256=2c14243048fff3cb215410e0ae579b3c1aa0540b55ea28189c219f0d9055d9cc -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `DelegatedAccounts` | Accorde et révoque les délégations, vérifie un droit, change le compte d'une session, répond aux questions de `act`, liste les délégations qui finissent pendant un quart et l'historique |
| `Delegation` | Un compte qui agit pour un autre, avec des droits exacts, d'un début à une fin, sans fin ou avec une fin inconnue |
| `DelegationKind` | `Guardian` pour le compte d'un mineur, `Assistant` pour tout autre |
| `DelegationStatus` | `Upcoming`, `Active`, `Expired`, `Revoked` ou `EndUnknown` à un moment |
| `ActingChain` | Les comptes pour lesquels une session agit, dans l'ordre où elle les a pris |
| `Rights` | Normalise les noms de droits, nomme ceux qui manquent à qui accorde, liste ceux qu'un motif désigne |
| `Contract\DelegationStore` | Où les délégations sont gardées, celles qui ont pris fin comprises |
| `Contract\ActingStore` | Où la chaîne de chaque session est gardée |
| `Contract\Minors` | Si un compte appartient à un mineur à un moment |
| `Contract\SwitchListener` | Averti de chaque changement, pour oublier ce qui était en cache du compte quitté |
| `InMemoryDelegationStore`, `InMemoryActingStore` | Magasins pour les tests et les scripts |
| `NoMinors` | La source d'une application qui ne connaît aucun âge : aucun tuteur n'agit |
| `Exception\DelegatedAccountsException` | Chaque exception du paquet |
| `Exception\InvalidDelegation` | Une délégation, un identifiant ou un droit qui enfreint une règle de forme |
| `Exception\DelegationRefused` | Une délégation qui ne peut être accordée, avec les droits qui manquent à qui accorde |
| `Exception\SwitchRefused` | Un changement de compte qu'aucune délégation ne permet, qui boucle ou qui dépasse la limite |
