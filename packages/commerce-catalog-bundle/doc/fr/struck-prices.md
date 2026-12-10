<!-- phil-dev source-sha256=78440c8c022f5498b7c2dc03de653eb6bb449e0147b026a953b0955aa1aab968 -->
# Prix barrés

Une page qui montre un prix réduit peut barrer le prix qu'il remplace — mais seulement un prix que la boutique a
vraiment demandé. La Loi sur la protection du consommateur du Québec et la Loi sur la concurrence du Canada interdisent
une réduction mesurée depuis un prix que personne n'a payé : un prix de détail suggéré, un prix annoncé pour plus tard,
un prix demandé une journée pour gonfler l'économie. `StruckPrices` répond, pour le prix qu'une page montre, quel prix
barrer à côté, ou aucun.

```php
use Phil\CommerceCatalogBundle\Application\StruckPrices;

$struck = $struckPrices->of($product, $priceShown, $clock->now(), reducedSince: $blackFriday->startsAt);

if (null !== $struck) {
    // show $struck->price struck through, charged from $struck->chargedFrom until $struck->chargedUntil
}
```

## Le prix de référence

Un `ReferencePrice` est un prix que la boutique a demandé et la période où elle l'a demandé : `price`, plus que zéro ;
`chargedFrom`, compris ; `chargedUntil`, exclu, après `chargedFrom`. Un produit en tient de deux sortes.

| Source | Comment le produit l'apprend |
|---|---|
| Son prix de base, jusqu'au début d'une réduction | `basePriceUntil($reducedSince)` : le prix de base, demandé depuis `pricedSince()` jusqu'au début de la réduction — une grille de prix, une promotion. `null` quand le début du prix de base est inconnu ou n'est pas avant la réduction |
| Le dernier prix avant son prix de base | `referencePrice()` : gardé par `reprice($price, $at)`, daté, à partir du prix qu'il remplace ; ou repris des registres de la boutique par `recordReferencePrice(ReferencePrice)` |

| Membre de `Product` | Règle |
|---|---|
| `create(..., ?DateTimeImmutable $pricedSince)` | Depuis quand le prix est demandé ; `null` quand on l'ignore |
| `reprice(Money, ?DateTimeImmutable $at)` | Daté, garde le prix qu'il remplace comme prix de référence, demandé depuis `pricedSince()` jusqu'à `$at`, et date le nouveau prix de `$at` ; un moment avant `pricedSince()` est refusé. Le même prix, daté, ne fait que dater un prix dont le début était inconnu. Non daté, le début du nouveau prix est inconnu, et le prix de référence déjà gardé reste |
| `pricedSince()` | Depuis quand le prix de base est demandé ; `null` quand on l'ignore |
| `referencePrice()`, `recordReferencePrice(?ReferencePrice)` | Le dernier prix demandé avant le prix de base ; dans la devise du produit ; `null` l'oublie |
| `basePriceUntil(DateTimeImmutable $reducedSince)` | Le prix de base comme prix de référence, jusqu'au début de la réduction |

Un prix demandé pendant aucun temps — changé au moment même où il a été fixé —, ou un prix gratuit, n'est pas une
référence : celle gardée avant reste. **Un prix de détail suggéré n'est jamais une référence** : personne ne l'a payé à
la boutique.

## Quel prix est barré

`strike(Money $shown, ?ReferencePrice $reference, DateTimeImmutable $at)` ne barre la référence que si chaque règle
tient ; sinon la page montre son prix seul.

| Règle | Pourquoi |
|---|---|
| Plus haut que le prix montré, dans sa devise | Un prix barré qui n'est pas au-dessus ne dit rien de vrai |
| Demandé jusqu'à `$at` au plus tard | Un prix encore à venir n'a jamais été demandé |
| Demandé pendant `minimum_days` au moins, 180 par défaut, dans les `window_days` avant `$at`, 365 par défaut | Un prix demandé une journée ne fait que gonfler l'économie, et un prix quitté depuis longtemps n'est plus le prix ordinaire |

`of(Product|ListedProduct, Money $shown, DateTimeImmutable $at, ?DateTimeImmutable $reducedSince)` essaie le prix de
base jusqu'au début de la réduction, quand la page donne ce début, puis le prix de référence gardé : le premier que
`strike()` garde. Une liste donne le `ListedProduct` que `ProductListing` a lu : il porte `pricedSince` et
`referencePrice` depuis la rangée du produit, et `basePriceUntil()`, si bien que le même prix est barré à côté de lui
sans charger l'entité.
Les jours viennent de la configuration ([configuration.md](configuration.md)) : 1 ou plus, et la fenêtre au moins aussi
longue que le minimum. Les défauts sont le critère de temps des lignes directrices du Bureau de la concurrence sur les
prix de vente ordinaires : un prix demandé de bonne foi pendant six mois dans les douze qui précèdent le prix montré.
Une boutique qui suit une règle plus stricte règle ses propres jours.

## schema.org

`ProductSchema::of(..., struck: $struck)` ajoute le prix barré à l'`Offer` comme une `UnitPriceSpecification` de type
`https://schema.org/StrikethroughPrice`. Ne lui donnez que ce que `StruckPrices` a rendu : les moteurs de recherche qui
le lisent tiennent la boutique aux mêmes règles.

## Stockage

Quatre colonnes nullables de `phil_commerce_catalog_product` : `priced_since`, `reference_charged_from` et
`reference_charged_until`, de type `datetime_utc_immutable`, et `reference_price`, un `BIGINT` en unités mineures de la
devise du produit. Une table créée avant la 0.1.4-alpha les gagne, nulles pour les rangées existantes : ses produits ne
barrent rien tant qu'un changement de prix daté, ou une référence des registres de la boutique, ne leur donne pas un
prix vraiment demandé.
