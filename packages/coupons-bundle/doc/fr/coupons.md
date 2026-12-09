<!-- phil-dev source-sha256=88d8158162bc5df554ee896919fa38fe6c36df5f25b6a15c71d10453c61b6798 -->
# Coupons

## Les offres

Une offre est le rabais, gardé à part des codes qui le donnent. Son identifiant compte jusqu'à 64 lettres minuscules,
chiffres, `_`, `.` ou `-`, et une offre ne change jamais une fois définie : un autre rabais est une autre offre.

| Offre | Ce qu'elle donne |
|---|---|
| `Offer::percentage('members', 15, ['membership'])` | 15 % sur les articles qu'elle couvre, arrondi au cent inférieur |
| `Offer::amount('five-off', $fiveDollars, ['donation'])` | Un montant fixe sur les articles qu'elle couvre, jamais plus que leur total, dans sa devise seulement |
| `Offer::unlock('sponsors', ['ticket:sponsor'])` | Aucun rabais : les références des articles cachés que les codes débloquent, que l'application montre alors |

Les **portées** d'une offre nomment les articles qu'elle couvre, par les références de l'application : `ticket` couvre
`ticket` et chaque `ticket:…`, `membership:family` couvre `membership:family` et ce qui suit son deux-points ; aucune
portée couvre tous les articles. Une référence compte jusqu'à 128 lettres minuscules, chiffres, `_`, `.`, `:` ou `-`.

```php
$coupons->define(Offer::percentage('members', 15, ['membership', 'ticket']));
```

## Les codes et leurs conditions

Un code compte de 4 à 32 lettres majuscules et chiffres. Ce qu'une personne tape est lu avec indulgence : minuscules,
espaces, tabulations et traits d'union sont acceptés et laissés de côté, pour que `spring-26`, `SPRING 26` et
`SPRING26` trouvent le même coupon. `Code::grouped()` le récrit en groupes, `SPRI-NG26`, plus facile à lire à voix
haute.

```php
$coupons->create('BENEVOLES-2026', 'members', new Terms(
    maxUses: 50,                                   // purchases, all customers together
    customer: null,                                // or the stable identifier of the only customer allowed
    firstPurchaseOnly: false,
    startsAt: new DateTimeImmutable('2026-12-01'),
    endsAt: new DateTimeImmutable('2027-01-01'),   // excluded
    budget: Money::of(50_000, Currency::of('CAD')),// discount, all uses together
    label: 'Volunteers',
));
```

Un code n'est jamais pris deux fois, même une fois retiré : `Coupons::archive()` lui fait refuser tout achat et le
garde, pour qu'un vieux dépliant ne donne jamais une nouvelle offre.

## La vérification

Pendant que le client paie, `Coupons::check()` dit ce qu'un code donne à l'achat. L'achat nomme ses articles, dans une
seule devise, qui paie — `null` pour un invité — et s'il s'agit de son premier achat, ce que l'application sait :

```php
$purchase = new Purchase(Currency::of('CAD'), [
    new Item('ticket:gala', Money::of(8_000, Currency::of('CAD'))),
    new Item('donation', Money::of(2_000, Currency::of('CAD'))),
], customer: $customerId, firstPurchase: false);

$result = $coupons->check($typed, $purchase);

if ($result instanceof Refusal) {
    $message = $translator->trans($result->translationKey(), [], 'phil_coupons');
} else {
    // $result->discount, $result->unlocks, $result->coupon, $result->offer
}
```

Les conditions sont vérifiées d'abord, dans cet ordre, puis l'offre :

| Refus | Quand |
|---|---|
| `Unknown` | Aucun coupon n'a ce code, ou le texte tapé ne peut pas en être un |
| `Archived` | Le coupon a été retiré |
| `NotYetValid` | Avant `startsAt` |
| `Expired` | À partir de `endsAt` |
| `Exhausted` | `maxUses` achats l'ont utilisé |
| `OtherCustomer` | Il a été donné à un autre client, ou l'achat n'en a aucun |
| `FirstPurchaseOnly` | Il vaut pour un premier achat seulement |
| `NotApplicable` | L'offre ne couvre rien dans l'achat, son montant ou le budget est dans une autre devise, ou l'offre n'existe plus |
| `BudgetSpent` | Le budget a donné tout son rabais |

Un budget plafonne le rabais : un code à qui il reste 3 dollars de budget donne 3 dollars, quoi que donnerait son
offre.

## Les usages

Un usage est compté **une fois la commande passée**, jamais à la vérification : un panier abandonné n'utilise rien.

```php
// once the order is placed
$redemption = $coupons->redeem($typed, $orderNumber, $purchase);   // ->discount is the discount to apply

// when the order is cancelled
$coupons->release($orderNumber);
```

`redeem()` vérifie le code de nouveau, puis compte l'usage et son rabais en une seule étape atomique : un seul `UPDATE`
conditionnel, qui ne compte rien si le code a été retiré, a atteint sa limite ou dépasserait son budget depuis sa
vérification. Il lance alors `CouponRefused`, avec le motif, `Exhausted` quand une autre commande a pris le dernier
usage ou le reste du budget entre les deux. La même commande et le même code ne sont comptés qu'une fois : un second
appel rend l'usage déjà compté. `release()` rend chaque usage que la commande a compté, et le code peut servir de
nouveau.

## Les lots

```php
$batch = $batches->generate('members', 500, new CodeFormat(prefix: 'GALA', length: 8), new Terms(maxUses: 1, label: 'Gala 2026'));
```

```sh
bin/console phil:coupons:generate members 500 --prefix=GALA --length=8 --max-uses=1 --ends-at=2027-01-01T00:00:00-05:00 --label="Gala 2026" > codes.txt
```

La commande écrit les codes un par ligne sur la sortie standard, et combien de codes le format permet sur la sortie
d'erreur. `--max-uses=0` ne fixe aucune limite.

L'alphabet par défaut, `CodeFormat::DICTATION_ALPHABET`, écarte 0 et O, 1, I et L, 2 et Z, 5 et S, 8 et B : il reste 25
caractères, et 8 d'entre eux permettent environ 150 milliards de codes. `CodeFormat::capacity()` dit combien, avant une
impression. Un lot compte de 1 à 10 000 codes et jamais plus du centième de la capacité : au-delà, on pourrait trouver
un code en en essayant d'autres. Chaque code est tiré au hasard, par un générateur cryptographiquement sûr, et tiré de
nouveau quand il est pris ; dix tirages pris de suite arrêtent le lot.

## Les liens

Un lien comme `https://example.com/donate?coupon=SPRING-26` garde le code dans la session du visiteur ; le code survit
à la connexion, puisque Symfony déplace les valeurs de la session dans la nouvelle session. Le paiement le lit,
l'applique, puis l'oublie :

```php
$code = $pendingCoupon->get();      // ?Code
// ... check it against the purchase
$pendingCoupon->forget();
```

Le lien ne vérifie jamais le code : un texte qui ne peut pas en être un est ignoré, et l'existence du code comme ce
qu'il donne sont vérifiés à l'achat.

## Le coupon de la prochaine commande

Une fois une commande confirmée, l'application appelle `NextOrderCoupons::issue()` depuis ce qui écoute ses commandes
confirmées — avec `phil/commerce-bundle`, son événement `OrderPurchased` :

```php
#[AsEventListener]
public function __invoke(OrderPurchased $event): void
{
    $coupon = $this->nextOrder->issue($event->orderNumber, $event->customer);
    // send $coupon?->code->grouped() to the customer
}
```

Le coupon donne `next_order.offer`, une fois, au même client, pendant `next_order.valid_days` jours. Appelé de nouveau
pour la même commande, l'émetteur rend le coupon déjà émis. Le coupon d'un invité, `customer: null`, peut servir à
quiconque le détient. Sans offre configurée, `issue()` rend `null`.
