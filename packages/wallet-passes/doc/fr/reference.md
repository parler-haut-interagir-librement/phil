<!-- phil-dev source-sha256=3b5189b3f96f738de15c39bc8bdbed2608a0ef2f6918c4b319b273721a9a6620 -->
# Référence

Chaque type public du paquet, avec son rôle. Les classes de `Phil\WalletPasses\Internal` et les méthodes marquées
`@internal` peuvent changer à toute version.

## Commun

| Type | Rôle |
|---|---|
| `Barcode`, `BarcodeFormat` | Un code que le téléphone dessine, et les formats que les deux portefeuilles connaissent. |
| `LocalizedText` | Un texte par langue, avec une langue par défaut. |
| `Color` | Une couleur, avec `contrastWith()`. |

## Apple

Ces types sont dans `Phil\WalletPasses\Apple`.

| Type | Rôle |
|---|---|
| `ApplePass`, `PassStyle` | Ce que dit un passe, et son style. |
| `Fields`, `Field` | Les champs par zone ; un texte, une date ou un lien. |
| `Artwork` | Les images, par les noms qu'Apple leur donne. |
| `UpdateAddress` | Où le téléphone demande une version plus récente, et son jeton. |
| `SigningIdentity` | Le certificat, sa clé et l'intermédiaire WWDR. |
| `PassPackager` | Fabrique le fichier `.pkpass`. |
| `AuthenticationTokens` | Fabrique le jeton de chaque passe, toujours le même. |
| `UpdateService` | Répond aux requêtes d'Apple Wallet. |
| `PassRegistry`, `ChangedPasses` | Les passes et les appareils, gardés par l'application. |
| `CurrentPasses`, `CurrentPass` | Un passe tel qu'il est maintenant, construit par l'application. |
| `PushSender`, `PushOutcome` | Avertit un appareil, et ce qu'il en est advenu. |
| `UpdateNotifier`, `NotifiedDevices` | Avertit chaque appareil qui a un passe. |

## Google

Ces types sont dans `Phil\WalletPasses\Google`.

| Type | Rôle |
|---|---|
| `ServiceAccount` | Le compte qui signe, lu depuis sa clé JSON. |
| `WalletApi` | Crée, remplace et annule. |
| `SaveLinks` | Signe le lien du bouton. |
| `EventTicketClass`, `EventTicketObject` | Un événement à une date, et un billet. |
| `GenericClass`, `GenericObject`, `TextModule` | Une sorte de passe, un passe, et un texte dessus. |
| `RemoteImage` | Une image que Google va chercher, avec sa description. |
| `ObjectState`, `Holders` | Si un passe peut servir, et à combien de personnes et d'appareils. |

## Tests

| Type | Rôle |
|---|---|
| `Memory\InMemoryPassRegistry` | Un registre en mémoire. |
| `Test\PassRegistryContract` | Ce que tout registre réussit. |

## Exceptions

Elles sont dans `Phil\WalletPasses\Exception`.

| Type | Quand |
|---|---|
| `WalletPassException` | L'interface de toutes. |
| `PassRefused` | Une valeur qu'un portefeuille n'accepterait pas. |
| `InvalidIdentity` | Un certificat, une clé, un compte ou un secret qui ne peut pas signer. |
| `SigningFailed` | Les fichiers d'un passe n'ont pas pu être écrits ou signés. |
| `Unreachable` | Google n'a pas répondu, ou demande de revenir plus tard. |
| `ServiceRefused` | Google a refusé, avec `$status` et `$reason`. |
