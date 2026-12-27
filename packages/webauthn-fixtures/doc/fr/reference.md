<!-- phil-dev source-sha256=9e6e389b2d442746842f3b209b8110be6c650a8e00b488906fc5ca0b5a5b3965 -->
# Référence

Chaque type public du paquet, avec son rôle. Tous sont des classes finales, faites pour les tests.

| Type | Rôle |
|---|---|
| `Authenticator` | Une clé d'un algorithme — `Authenticator::ES256`, `RS256` ou `EdDSA`, ou une énumération adossée à son identifiant COSE comme `Phil\Webauthn\Algorithm` —, partagée, faite une fois par algorithme et par processus, ou la sienne avec `shared: false`. `cose()` et `spki()` écrivent sa clé publique ; `sign()` signe des octets ; `assert()` répond à une connexion comme l'écrit `PublicKeyCredential.toJSON()`, et en donne le JSON, les données client et les données d'authentificateur. Chaque partie de la réponse a son argument : l'identifiant du justificatif, la partie de confiance, les drapeaux, le compteur, des membres des données client, l'identifiant d'utilisateur, les extensions, et un appelable qui change la réponse décodée avant qu'elle soit écrite. `encode()` écrit du base64url sans remplissage ; `der()` lit une clé PEM en DER. |
| `Device` | Une clé d'accès P-256 à lui, avec sa partie de confiance, son origine, l'identifiant de son justificatif (`credentialId`, 16 octets au hasard par défaut), son compteur (`counter`) et ses drapeaux. `register()` et `registerAttested()` répondent à une inscription, la seconde avec une déclaration d'attestation faite par une fermeture à partir des octets qu'elle signe et de l'appareil ; `sign()` répond à une connexion, avec ou sans identifiant d'utilisateur ; `assertion()` donne les données client, les données d'authentificateur et la signature brutes. Chaque connexion fait avancer le compteur, sauf si `counts` est faux. `coseKey()`, `authenticatorData()`, `clientData()` et `signature()` donnent les parties. |
| `CborEncoder` | `encode()` écrit des valeurs PHP en CBOR : entiers, textes, listes, tables, booléens, null, et chaînes d'octets enveloppées par `bytes()`. Chaque en-tête prend sa forme la plus courte. |
| `CborWriter` | Écrit les éléments un à un : `int()`, `bytes()`, `text()`, `array()` d'éléments encodés, `map()` à clés entières ou textes, et `head()` pour un en-tête seul. Les éléments s'emboîtent par concaténation, pour qu'un test écrive un compte qui ment ou une longueur qui dépasse la fin. |
| `W3cExample` | Une inscription et une connexion des [vecteurs de test de WebAuthn Level 3](https://www.w3.org/TR/2026/REC-webauthn-3-20260825/#sctn-test-vectors), pour `W3cExample::RP_ID` et `W3cExample::ORIGIN` : les défis en base64url, le reste en octets bruts. `all()` donne les quinze par nom, comme `none-es256` ; `attestationRoot()` le certificat, en DER, auquel remontent leurs attestations. Certains ne vérifient pas l'utilisateur, et chaque compteur est à zéro. |

## Valeurs par défaut

| Partie | `Authenticator::assert()` | `Device` |
|---|---|---|
| Partie de confiance | `example.com` | `example.com` |
| Origine | `https://example.com` | `https://example.com` |
| Identifiant du justificatif | `credential-1` | 16 octets au hasard |
| Drapeaux | `0x05` : utilisateur présent et vérifié | `0x05` ; une inscription ajoute `0x40`, données de justificatif attesté |
| Compteur | `1` | `0`, puis un de plus à chaque connexion |
| Identifiant d'utilisateur | `user-1` | aucun, sauf s'il est donné à `sign()` |
