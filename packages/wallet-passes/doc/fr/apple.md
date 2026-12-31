<!-- phil-dev source-sha256=641519287e61e12e1d53e18610d78d47dcbf634aad620a3a76f58f7a15cea5ea -->
# Apple Wallet

## Fabriquer un passe

`ApplePass` dit ce que le passe montre, et `PassPackager::package()` rend les octets du fichier `.pkpass` : voir
l'exemple du [README](../../README.fr.md#démarrage-rapide). Une valeur que Wallet n'accepterait pas lance `PassRefused`.

- **Numéro de série** : un UUID, jamais un numéro de commande. La liste des passes changés le montre à qui connaît
  l'identifiant de l'appareil.
- **Textes** : un `LocalizedText` contient chaque langue, dix au plus. Un téléphone dans une autre langue montre celle
  par défaut.
- **Champs** : `Fields` les place dans la zone d'en-tête, principale, secondaire, auxiliaire ou au dos.
  `Field::dateTime()` montre l'heure du lieu, quel que soit le fuseau du téléphone.
- **Codes-barres** : un code QR est obligatoire. Depuis iOS 27, Wallet dessine le premier code qu'il peut : le code QR
  vient en premier, sauf si `qrFirst` est faux.
- **Dates pertinentes** : `relevantFrom` et `relevantUntil` disent quand le téléphone propose le passe, en secondes
  entières.
- **Couleurs** : le fond et le texte se donnent ensemble, avec un contraste d'au moins 4,5:1.

## Images

Des fichiers PNG, de 1 Mio chacun au plus, sous les noms qu'Apple leur donne, avec `@2x` et `@3x` pour les écrans plus
fins. `icon.png` est obligatoire.

| Style | Images en plus de `icon` et `logo` |
|---|---|
| `EventTicket` | `strip`, ou `background` et `thumbnail` |
| `Coupon`, `StoreCard` | `strip` |
| `Generic` | `thumbnail` |

Le fichier fait 5 Mio au plus, textes et signature compris.

## Garder un passe à jour

Un passe qui a une `UpdateAddress` dit au téléphone où demander sa prochaine version, et avec quel jeton. Chaque version
doit contenir le **même** jeton. `AuthenticationTokens` le refait à partir d'un secret dont vous gardez le nom à côté du
passe :

```php
use Phil\WalletPasses\Apple\AuthenticationTokens;
use Phil\WalletPasses\Apple\UpdateAddress;

$tokens = new AuthenticationTokens(['k2027' => $currentSecret, 'k2026' => $formerSecret]);
$updates = new UpdateAddress('https://example.org/wallet', $tokens->tokenFor('pass.org.example.ticket', $serial, $keyKeptWithThePass));
```

Un nouveau passe reçoit `$tokens->currentKey()`. Gardez un ancien secret tant que ses passes servent. Un secret qui a
fui se retire : ses passes ne se mettent plus à jour, et il faut en remettre de nouveaux.

L'application implémente deux interfaces : `PassRegistry`, ses tables de passes et d'appareils, et `CurrentPasses`, qui
construit un passe tel qu'il est maintenant. `UpdateService` répond à Apple Wallet avec elles. [Dans une application
Symfony](symfony.md) et [Un registre dans une base de données](registry.md) donnent les deux, prêtes à copier.

## Les routes

L'application les déclare sous l'adresse du passe, et chacune appelle une méthode d'`UpdateService` :

| Méthode | Chemin | `UpdateService` |
|---|---|---|
| `POST` | `/v1/devices/{device}/registrations/{passType}/{serial}` | `register()` |
| `DELETE` | `/v1/devices/{device}/registrations/{passType}/{serial}` | `unregister()` |
| `GET` | `/v1/devices/{device}/registrations/{passType}` | `changed()` |
| `GET` | `/v1/passes/{passType}/{serial}` | `pass()` |
| `POST` | `/v1/log` | `log()` |

Elles ne demandent ni session, ni jeton CSRF, ni personne connectée : le jeton du passe les protège. **Limitez le
débit** des cinq. Un passe inconnu et un mauvais jeton reçoivent le même `401`.

## Avertir les téléphones

Enregistrez d'abord le changement, puis avertissez. `UpdateNotifier` avertit chaque appareil, et oublie ceux qu'Apple ne
connaît plus :

```php
use Phil\WalletPasses\Apple\PushSender;
use Phil\WalletPasses\Apple\UpdateNotifier;

$sender = PushSender::withIdentity($identity, $logger);
$result = new UpdateNotifier($registry, $sender)->notify('pass.org.example.ticket', $serial);
```

`$result->toRetry` contient les jetons de notification à reprendre plus tard. `$result->refused` au-dessus de 0 veut
dire le plus souvent un mauvais réglage, par exemple le certificat d'un autre type de passe : les appareils sont gardés,
et la raison est au journal.

Un champ avec un message de changement le montre sur l'écran verrouillé quand sa valeur change : gardez-le pour ce qui
compte, une nouvelle heure ou une nouvelle porte.

## Annuler un passe

Donnez une nouvelle version avec `voided: true`, et avertissez. Le passe reste sur le téléphone, montré comme n'étant
plus valide.
