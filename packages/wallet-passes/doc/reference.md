# Reference

Every public type of the package, with its role. The classes of `Phil\WalletPasses\Internal` and the methods marked
`@internal` may change at any version.

## Common

| Type | Role |
|---|---|
| `Barcode`, `BarcodeFormat` | A code the phone draws, and the formats both wallets know. |
| `LocalizedText` | A text by language, with a default one. |
| `Color` | A color, with `contrastWith()`. |

## Apple

These are in `Phil\WalletPasses\Apple`.

| Type | Role |
|---|---|
| `ApplePass`, `PassStyle` | What a pass says, and its style. |
| `Fields`, `Field` | The fields by zone; a text, a date or a link. |
| `Artwork` | The images, by the names Apple gives them. |
| `UpdateAddress` | Where the phone asks for a newer version, and its token. |
| `SigningIdentity` | The certificate, its key and the WWDR intermediate. |
| `PassPackager` | Makes the `.pkpass` file. |
| `AuthenticationTokens` | Makes the token of each pass, always the same. |
| `UpdateService` | Answers the requests of Apple Wallet. |
| `PassRegistry`, `ChangedPasses` | The passes and the devices, kept by the application. |
| `CurrentPasses`, `CurrentPass` | A pass as it is now, built by the application. |
| `PushSender`, `PushOutcome` | Notifies one device, and what became of it. |
| `UpdateNotifier`, `NotifiedDevices` | Notifies every device that holds a pass. |

## Google

These are in `Phil\WalletPasses\Google`.

| Type | Role |
|---|---|
| `ServiceAccount` | The account that signs, read from its JSON key. |
| `WalletApi` | Creates, replaces and cancels. |
| `SaveLinks` | Signs the link of the button. |
| `EventTicketClass`, `EventTicketObject` | An event on a date, and a ticket. |
| `GenericClass`, `GenericObject`, `TextModule` | A kind of pass, a pass, and a text on it. |
| `RemoteImage` | An image Google fetches, with its description. |
| `ObjectState`, `Holders` | Whether a pass can be used, and by how many people and devices. |

## Tests

| Type | Role |
|---|---|
| `Memory\InMemoryPassRegistry` | A registry in memory. |
| `Test\PassRegistryContract` | What every registry passes. |

## Exceptions

They are in `Phil\WalletPasses\Exception`.

| Type | When |
|---|---|
| `WalletPassException` | The interface of them all. |
| `PassRefused` | A value a wallet would not take. |
| `InvalidIdentity` | A certificate, a key, an account or a secret that cannot sign. |
| `SigningFailed` | The files of a pass could not be written or signed. |
| `Unreachable` | Google did not answer, or asks to come back later. |
| `ServiceRefused` | Google refused, with `$status` and `$reason`. |
