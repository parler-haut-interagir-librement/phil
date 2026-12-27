<!-- phil-dev source-sha256=0c713bedfb350774446907204e6e2b22ac4fdd56ae261b3bc86f373740c93302 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `StepUp` | Le service : `options()`, `confirm()`, `isConfirmed()` et `spend()`. |
| `SensitiveAction` | Une action à confirmer : son nom, ses paramètres, sa fraîcheur ; son condensé. |
| `RelyingParty` | L'identifiant de partie de confiance, les origines et le délai, vérifiés à la construction. |
| `StoredCredential` | Une clé d'accès que l'application garde : son identifiant, sa clé publique, son compteur, son identifiant d'utilisateur, sa possibilité d'être sauvegardée. |
| `Confirmation` | Une confirmation qui a tenu : qui, quelle action, quand, avec quelle clé d'accès, synchronisée ou non. |
| `Contract\CredentialSource` | Les clés d'accès de l'application, lues et informées de chaque usage. |
| `Contract\ChallengeStore` | Où un défi attend sa réponse, pris une seule fois. |
| `Contract\ConfirmationStore` | Où les confirmations sont gardées, une par personne et par action, et consommées d'un seul coup. |
| `Contract\StoreScope` | Ce qui sépare les connexions d'une personne dans un magasin que toutes les sessions partagent. |
| `Memory\InMemoryStore` | Les deux magasins en mémoire, pour les tests et les processus d'une seule personne. |
| `Symfony\SessionStore` | Les deux magasins dans la session de Symfony. |
| `Symfony\SessionScope` | Un `StoreScope` fait d'un secret aléatoire gardé dans la session de Symfony. |
| `Symfony\LockedStore` | Un magasin partagé placé sous un verrou symfony/lock par personne et par action. |
| `Cache\CacheStore` | Les deux magasins dans un pool de cache PSR-6 partagé par tous les serveurs. |
| `Symfony\PasskeyConfirmationVoter` | `PASSKEY_CONFIRMED` sur une `SensitiveAction`, avec une demande de nouvelle authentification au refus. |
| `Symfony\AuthenticationProofs` | Inscrit une confirmation comme preuves d'authentification du jeton. |
| `Exception\StepUpException` | Ce que toute exception du paquet implémente. |
| `Exception\Refused` | Une confirmation qui ne tient pas : `step_up.refused` ou `step_up.expired`. |
| `Exception\NoPasskey` | La personne n'a aucune clé d'accès pour confirmer. |

`Internal\AssertionResponse` est interne : la lecture de la réponse du navigateur. La clé publique d'un
`StoredCredential`, `Phil\Webauthn\PublicKey`, et les lecteurs et vérifications de la réponse sont ceux de
phil/webauthn ; son `Exception\MalformedInput` n'atteint l'application que par `PublicKey::fromCose()` et
`PublicKey::fromSpki()`.
