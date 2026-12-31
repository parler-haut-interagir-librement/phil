<!-- phil-dev source-sha256=5e46559850a662c514e1123f5711f59a42560feca543969ddda34cb299e05001 -->
# Google Wallet

## Classes et objets

Une classe contient ce que les passes partagent, un objet est un passe. Google garde les deux, et met lui-même les
téléphones à jour.

```php
use Phil\SafeHttp\SafeHttpClient;
use Phil\WalletPasses\Google\EventTicketClass;
use Phil\WalletPasses\Google\EventTicketObject;
use Phil\WalletPasses\Google\ServiceAccount;
use Phil\WalletPasses\Google\WalletApi;

$account = ServiceAccount::fromJson($json);
$api = new WalletApi(new SafeHttpClient(limits: WalletApi::limits()), $account, $clock);

$api->putClass(new EventTicketClass('3388000000012345678.'.$eventAndDate, 'Example Hall', $eventName, $venueName, $venueAddress, $startsAt));
$api->putObject(new EventTicketObject('3388000000012345678.'.$ticket, '3388000000012345678.'.$eventAndDate, $barcode));
```

- **Les identifiants** commencent par le numéro du compte d'émetteur et un point. Faites une classe par événement **et
  par date**, à partir d'un identifiant : deux événements peuvent avoir le même nom.
- **`putClass()` et `putObject()`** créent, ou remplacent le tout. Ce qui n'est plus donné est retiré chez Google.
- **Les dates** s'écrivent en secondes entières, avec le décalage que vous donnez : une fenêtre qui commence et finit
  dans la même seconde est refusée.
- **`GenericClass` et `GenericObject`** servent à ce qui n'est pas un billet d'événement : une carte, une inscription.
- **`Unreachable`** veut dire que le même appel peut réussir plus tard : envoyez-le depuis une file.
  **`ServiceRefused`** veut dire que non, et donne l'état HTTP et le code de Google.

## Le lien

`SaveLinks` signe le lien du bouton, pour un objet qui existe déjà :

```php
use Phil\WalletPasses\Google\SaveLinks;

$link = new SaveLinks($account, ['https://example.org'], $clock)->linkTo($object);
```

Le lien contient des identifiants, jamais un nom ni le message du code-barres. Mais quiconque l'a peut ajouter le
passe : montrez-le seulement au titulaire, et envoyez-le comme vous enverriez le billet.

## Le nom du titulaire

Il n'est **pas** envoyé, sauf si l'application donne `holderName` à `EventTicketObject`. Tout ce qui est sur un objet
reste sur les serveurs de Google : dites-le à la personne avant, à côté du bouton.

## Mettre à jour et annuler

Appelez de nouveau `putObject()` ou `putClass()`. Avec `notify: true`, Google avertit la personne : gardez-le pour une
nouvelle date, heure ou porte, car Google limite le nombre de notifications.

`setState()` change seulement l'état, par exemple pour annuler avec `ObjectState::Inactive`. Google n'a aucun moyen de
supprimer un objet : voir [Vie privée et limites](privacy.md#effacer) pour effacer les données d'une personne.
