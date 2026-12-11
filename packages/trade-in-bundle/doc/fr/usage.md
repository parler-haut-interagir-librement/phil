<!-- phil-dev source-sha256=e1c0dba0b643e5c99009d8ab3dea8f266bb2375dbf5aaf18bbde72b24e56c917 -->
# Utilisation

Trois services font le travail : `Buylist` pour les prix, `TradeInDesk` pour les reprises et `PurchaseRegister` pour le
registre. Un vendeur, le `holder` de la reprise, est nommé par l'identifiant propre à l'application, celui sous lequel
son crédit en magasin est gardé.

## La liste de rachat

```php
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;

$cad = Currency::of('CAD');
$buylist->set('BOX-7', Condition::LikeNew, Money::of(2_000, $cad), limit: 2);
$buylist->set('BOX-7', Condition::Good, Money::of(1_500, $cad));

$buylist->offerFor('BOX-7', Condition::Good); // Offer: 15.00 in cash, 18.75 in credit with a bonus of 25 %
$buylist->pricesOf('BOX-7');                  // from the best condition to the worst
$buylist->remove('BOX-7', Condition::Good);    // the shop no longer buys it in that condition
```

Un prix est au-dessus de zéro : un article que la boutique ne rachète pas dans un état reste hors de la liste. La
limite borne les unités de l'article qu'une reprise peut apporter dans cet état.

## Une offre

```php
use Phil\TradeInBundle\Domain\ValueObject\Item;

$tradeIn = $desk->quote('customer-42', $cad, [
    Item::of('BOX-7', 'Starter box', Condition::LikeNew, 1),
    Item::of('CARD-123', 'A card', Condition::Good, 3),
]);
$tradeIn->quotedCash(); // the estimate
$tradeIn->validUntil;   // the quote's end, after quote_validity_days
```

Chaque article doit être sur la liste de rachat dans l'état déclaré et la devise de la reprise, dans sa limite ;
sinon l'offre est refusée par `InvalidTradeIn`. Une reprise compte de 1 à 200 lignes de 1 à 10 000 unités chacune.

## L'inspection

```php
use Phil\TradeInBundle\Domain\ValueObject\Inspection;

$desk->inspect($tradeIn->id, [
    Inspection::of(0, Condition::Good, 1), // found good, not like new
    Inspection::of(1, Condition::Good, 2), // one card kept by the seller
]);
$offer = $desk->offer($tradeIn->id); // Offer: cash and credit
```

Une inspection par ligne, désignée par son indice. Le prix de chaque ligne :

| L'offre | L'état trouvé | Le prix unitaire |
|---|---|---|
| Valide | Celui déclaré | Le prix offert |
| Valide | Un autre | Le prix de rachat de cet état, jamais plus que l'offre |
| Expirée | N'importe lequel | Le prix de rachat de cet état |
| — | — | Zéro pour une ligne dont aucune unité n'est acceptée |

Un état trouvé absent de la liste de rachat, ou plus d'unités que sa limite, fait refuser l'inspection. Une inspection
peut être refaite tant que la reprise n'est ni payée ni refusée.

## Le paiement

```php
use Phil\TradeInBundle\Domain\ValueObject\SellerIdentity;

$desk->payInCredit($tradeIn->id);

$seller = SellerIdentity::of('Ann Example', 'Driving licence', 'E1234-…', 'staff-7', $checkedAt);
$desk->payInCash($tradeIn->id, $seller);
```

Le crédit accorde le crédit de l'offre par phil/commerce-stored-value-bundle sous la clé `trade-in:<id>`, avec la note
`Trade-in <id>`, puis consigne le paiement ; repris après un échec, il n'accorde pas deux fois. Avec
`identity_required: always`, `payInCredit()` prend aussi l'identité du vendeur. L'argent consigne le montant en argent
de l'offre : la boutique le remet. Une reprise dont rien n'est accepté est refusée, jamais payée.

Ne gardez d'une pièce d'identité que ce que la loi demande : son type, et la part de son numéro qu'elle exige.

Une fois payée, la reprise passe au service `TradedInStock`, s'il est nommé, dans la même transaction.

## Un refus

```php
$desk->decline($tradeIn->id, 'The seller kept the items');
```

Une reprise offerte ou inspectée peut être refusée, avec sa raison.

## Le registre des achats

```php
$register->entries(new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2027-01-01'));
```

Chaque reprise payée dans la période dont l'identité du vendeur a été vérifiée, dans l'ordre des paiements : ses
articles, leur état, ce qui a été payé et à qui. Combien de temps le registre est gardé, et qui le lit, relève de la
boutique : vérifiez la loi qui s'applique là où elle achète.
