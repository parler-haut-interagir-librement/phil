<!-- phil-dev source-sha256=39048150133f1741bde673e66c7b098f898852c25c2896a7686530e8bc27b776 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `StepUp` | Le service : `options()`, `confirm()`, `isConfirmed()` et `spend()`. |
| `SensitiveAction` | Une action à confirmer : son nom, ses paramètres, sa fraîcheur ; son condensé. |
| `RelyingParty` | L'identifiant de partie de confiance, les origines et le délai, vérifiés à la construction. |
| `StoredCredential` | Une clé d'accès que l'application garde : son identifiant, sa clé publique, son compteur, son identifiant d'utilisateur. |
| `PublicKey` | La clé publique d'une clé d'accès, lue en COSE ou en SPKI ; vérifie les signatures. |
| `Algorithm` | ES256, RS256 et EdDSA, par leurs identifiants COSE. |
| `Confirmation` | Une confirmation qui a tenu : qui, quelle action, quand, avec quelle clé d'accès, synchronisée ou non. |
| `Contract\CredentialSource` | Les clés d'accès de l'application, lues et informées de chaque usage. |
| `Contract\ChallengeStore` | Où un défi attend sa réponse, pris une seule fois. |
| `Contract\ConfirmationStore` | Où les confirmations sont gardées, une par personne et par action, et consommées d'un seul coup. |
| `Memory\InMemoryStore` | Les deux magasins en mémoire, pour les tests et les processus d'une seule personne. |
| `Symfony\SessionStore` | Les deux magasins dans la session de Symfony. |
| `Symfony\LockedStore` | Un magasin partagé placé sous un verrou symfony/lock par personne et par action. |
| `Symfony\PasskeyConfirmationVoter` | `PASSKEY_CONFIRMED` sur une `SensitiveAction`, avec une demande de nouvelle authentification au refus. |
| `Symfony\AuthenticationProofs` | Inscrit une confirmation comme preuves d'authentification du jeton. |
| `Exception\StepUpException` | Ce que toute exception du paquet implémente. |
| `Exception\Refused` | Une confirmation qui ne tient pas : `step_up.refused` ou `step_up.expired`. |
| `Exception\NoPasskey` | La personne n'a aucune clé d'accès pour confirmer. |
| `Exception\MalformedInput` | Des octets qui ne se lisent pas comme ce qu'ils prétendent être. |

Les classes sous `Internal` sont internes : la lecture du base64url, du CBOR, de la réponse du navigateur, des données
client et des données d'authentificateur.
