<!-- phil-dev source-sha256=396a0c612b0df35c9ec22b98a5f4e8eb515be06cd924d483cf1d988b5419bab7 -->
# Promotions

Une promotion retranche quelque chose d'une commande : un pourcentage de chaque ligne admissible, plafonné ou non, un
montant réparti sur les lignes admissibles, N unités pour le prix de X, un prix pour chaque lot complet de groupes de
produits, un prix unitaire fixe, des unités d'une liste pour celles achetées d'une autre, ou les frais de livraison
annulés. Elle s'applique où, à qui et quand le disent ses conditions, et certaines exigent un code.

```php
use Phil\CommercePromotionsBundle\Domain\Model\Promotion;
use Phil\CommercePromotionsBundle\Domain\ValueObject\BundleGroup;

$promotions->add(Promotion::percentOff('black-friday', 'Vendredi fou −20 %', 200_000, Currency::of('CAD'))
    ->when(channels: ['web'], startsAt: $friday, endsAt: $monday, excludedSkus: ['GIFT-CARD']));

$promotions->add(Promotion::buyNPayX('dice-3-for-2', 'Dés : 3 pour 2', 3, 2, Currency::of('CAD'))
    ->when(skus: ['DICE-D6', 'DICE-D20'], after: ['black-friday']));

$promotions->add(Promotion::bundlePrice('starter', 'Boîte de départ', [
    BundleGroup::of(['RULEBOOK']),
    BundleGroup::of(['DICE-D6', 'DICE-D20'], 2),
], Money::of(5_000, Currency::of('CAD'))));

$promotions->add(Promotion::buyXGetY('dice-offered', 'Dés offerts',
    BundleGroup::of(['RULEBOOK'], 2), BundleGroup::of(['DICE-D6']), Currency::of('CAD'), maximumGifts: 3));

$promotions->add(Promotion::percentOff('fifth', '20 % jusqu’à 50 $', 200_000, Currency::of('CAD'), Money::of(5_000, Currency::of('CAD')))
    ->when(excludesOnSale: true));

$promotions->add(Promotion::fixedUnitPrice('maps', 'Cartes à 5 $', Money::of(500, Currency::of('CAD')))
    ->when(skus: ['MAP-NORTH', 'MAP-SOUTH']));

$promotions->add(Promotion::freeShipping('ship-free', 'Livraison offerte', Currency::of('CAD'))
    ->when(deliveryMethods: ['post'], minimumSubtotal: Money::of(7_500, Currency::of('CAD'))));

$coupon = Promotion::amountOff('welcome', 'Bienvenue −5 $', Money::of(500, Currency::of('CAD')))
    ->when(requiresCode: true, perCustomerLimit: 1, minimumSubtotal: Money::of(3_000, Currency::of('CAD')));
$promotions->add($coupon);
$codes = $promotionService->generateCodes($coupon, 500, 'WELCOME-'); // 500 codes of one use each
```

`$promotions` est le `PromotionRepository` ; `$promotionService` est le service public `Promotions`.

## Ce que donne une promotion

| Constructeur | Donne |
|---|---|
| `percentOff(code, label, ppm, currency, maximum)` | Un pourcentage de rabais sur chaque ligne admissible : `100_000` ppm valent 10 %, de 1 à 1 000 000 ppm ; avec un `maximum`, au-dessus de zéro et dans sa devise, la commande obtient au plus ce montant |
| `amountOff(code, label, amount)` | Un montant retranché de la commande, au plus ce que valent les lignes admissibles, réparti entre elles en proportion de ce que vaut chacune — pour que la taxe de chaque ligne suive son rabais |
| `buyNPayX(code, label, buy, pay, currency)` | Sur chaque ligne admissible, chaque groupe de `buy` unités a `buy − pay` unités gratuites ; jusqu'à 1 000 |
| `bundlePrice(code, label, groups, price)` | Un prix pour chaque lot complet : de 1 à 10 `BundleGroup`, chacun une liste de 1 à 100 produits et un nombre d'unités, de 1 à 1 000 ; aucun produit dans deux groupes |
| `fixedUnitPrice(code, label, price)` | Chaque unité admissible à ce prix, zéro ou plus ; une ligne déjà moins chère garde le sien |
| `buyXGetY(code, label, buy, get, currency, ppm, maximumGifts)` | Pour chaque `buy->quantity` unités de la liste `buy`, `get->quantity` unités de la liste `get` à un pourcentage de rabais — 1 000 000 ppm, la valeur par défaut, les offre —, jusqu'à `maximumGifts`, de 1 à 1 000, par commande ; aucun produit sur les deux listes |
| `freeShipping(code, label, currency)` | Les frais de livraison annulés, pour les modes listés ou pour tous les modes |

Le libellé est ce que montre le reçu ; `relabel()` le change, et ses traductions vivent sur `PromotionTranslation`. Les
rabais sont des ajustements `Promotion` sur les lignes, jamais un prix négatif.

### Les lots

Un lot est complet quand chacun de ses groupes tient son nombre d'unités ; une commande contient autant de lots que son
groupe le plus rare le permet. Chaque groupe prend ses unités d'abord sur ses lignes les moins chères, la plus
ancienne ligne d'abord en cas d'égalité. Le rabais est ce que valent ces unités, après les promotions précédentes,
moins le prix du lot multiplié par le nombre de lots ; il est réparti sur les lignes qui ont donné des unités, en
proportion de ce que chacune a donné.

**Chaque produit garde sa propre ligne** : une promotion entre deux produits donne deux lignes réduites, chacune portant
sa part du rabais. Un produit retourné seul rompt la promotion : il est remboursé à sa propre valeur moins tout le rabais
de la promotion, jamais sous zéro, et les produits gardés sont payés en entier. Un produit vendu en entier comme
un ensemble — une boîte assemblée une fois et stockée sous un seul *SKU* — est plutôt un produit composé du catalogue,
une seule ligne taxée en bloc.

### Un pourcentage plafonné

Chaque ligne obtient sa part ; quand les parts dépassent le maximum, c'est le maximum qui est réparti sur les lignes,
au prorata de ce qu'il reste de chacune. 20 % jusqu'à 50,00 sur 300,00 et 60,00 de produits : 41,67 et 8,33 de rabais.

### Des unités offertes pour d'autres achetées

Ses deux `BundleGroup` sont les listes : les unités achetées de la première, divisées par sa quantité, donnent autant
de fois la quantité de la seconde, jusqu'à `maximumGifts`. Les unités données sont prises sur les lignes de la
commande qui sont dans la seconde liste, les moins chères d'abord, la plus ancienne ligne d'abord en cas d'égalité ;
chaque ligne obtient le pourcentage de la promotion sur les unités qu'elle donne, jamais plus que ce que les
promotions précédentes en ont laissé. N pour X, avec des unités du même produit, c'est `buyNPayX()`.

**La ligne offerte, plafonnée par le stock.** La promotion ne remise que ce que contient le panier.
`PromotionGifts::offers(order)` dit ce qu'elle donne encore : un `GiftOffer` pour chaque produit de la seconde liste,
avec les unités dues (`owed`) au-delà de celles du panier et les unités disponibles (`available`), le plus que couvre
chaque `SellableStock` du noyau en plus d'elles. L'application ajoute la ligne par `OrderModifier`, au prix du produit,
et la promotion la remise au changement suivant. `isShort()` sert à avertir l'acheteur quand le stock donne moins que
la promotion ; la commande n'est jamais retenue. Une promotion dont la seconde liste compte plusieurs produits offre
chacun, au choix de l'acheteur.

```php
// Une promotion dont la seconde liste compte un seul produit : la ligne offerte est ajoutée tant que le stock le permet.
foreach ($promotionGifts->offers($order) as $offer) {
    if ($offer->available > 0) {
        $modifier->add($order, SellableReference::of('product', $offer->sku), $offer->available, $context);
    }

    if ($offer->isShort()) {
        $notices[] = $offer;   // moins d'unités que n'en donne la promotion : avertir l'acheteur
    }
}
```

`PromotionEvaluator::owedGifts()` pèse les promotions comme `evaluate()` : dans leur ordre, sans celles qu'une
promotion incompatible a écartées, une exclusive seule. Une ligne offerte que la promotion ne donne plus — un livre
retiré — garde son prix : la retirer est le choix de l'application, comme pour toute ligne.

### Les produits en solde

`when(excludesOnSale: true)` laisse de côté chaque produit vendu sous son prix de base au catalogue — une grille de
prix, un prix soldé — : il n'est ni remisé ni compté pour un minimum, un lot ou un achetez X, obtenez Y. Un produit que
le catalogue ne connaît pas, ou chiffre dans une autre devise, peut être en solde et est aussi laissé de côté.
L'évaluateur lit le `ProductRepository` du catalogue ; construit sans lui, une telle promotion ne remise aucun produit.

### La livraison gratuite

Une livraison gratuite s'applique quand le mode de livraison de la commande en est un qu'elle annule, et que ses lignes
admissibles atteignent son minimum. `PromotionEvaluator` laisse alors sur la commande un ajustement neutre de zéro,
libellé et portant l'origine de la promotion. `FreeShippingProcessor`, un processeur de commande étiqueté après le
`ShippingProcessor` du module de logistique et avant les taxes du noyau, ajoute un ajustement de livraison qui reprend
ce que coûte la livraison : le reçu montre les frais et leur annulation. Seule la première livraison gratuite annule ;
des frais de livraison neutres — déjà inclus — ne sont jamais annulés. Sans le module de logistique, la commande n'a
aucuns frais de livraison et rien n'est annulé.

## Quand elle s'applique

`when()` fixe les conditions avant que la promotion soit stockée ; chaque argument omis garde la condition actuelle.
Chaque liste contient jusqu'à 500 noms de 1 à 64 caractères ASCII visibles, sans répétition.

| Condition | Vide signifie |
|---|---|
| `skus` | Tous les produits ; seuls les produits ont un rabais, jamais les offres ni les autres articles que vend le noyau |
| `excludedSkus` | Rien d'exclu ; un produit exclu n'a jamais de rabais de la promotion, même quand `skus` le liste |
| `channels` | Tous les canaux : en ligne, en magasin ou les deux, c'est une liste de canaux |
| `customerGroups` | Tout le monde |
| `deliveryMethods` | Tous les modes de livraison, pour une livraison gratuite |
| `ownedSkus` | Aucune condition ; sinon, le client possède l'un de ces produits, selon le `CustomerOwnership` de l'application |
| `requiresCode` | Aucun code exigé |
| `startsAt`, `endsAt` | Toujours ; le début compris, la fin exclue |
| `usageLimit` | Aucune limite au total |
| `perCustomerLimit` | Aucune limite par client ; sinon chaque client obtient ce nombre d'utilisations, et un invité aucune |
| `minimumSubtotal` | Aucun minimum : ce que valent les lignes admissibles, après les promotions précédentes, doit l'atteindre |
| `after` | Essayée par code ; sinon après les promotions listées, quand elles sont actives aussi |
| `incompatibleWith` | Se combine avec toutes les promotions ; sinon jamais avec celles listées, quelle que soit celle des deux listes qui nomme l'autre |
| `exclusive` | Non exclusive |
| `excludesOnSale` | Les produits en solde remisés comme les autres |

Le canal et le groupe de clients sont ceux de la commande (`OrderModifier::changeAudience()`), le client est celui de
son `assignCustomer()`, le mode de livraison celui de son `chooseDeliveryMethod()`, le code est celui que l'acheteur a
saisi (`OrderModifier::enterCode()`), et le moment est celui de l'horloge. Les codes sont stockés en majuscules et
reconnus quelle que soit la casse tapée par l'acheteur : `welcome-7kq4m2xa` débloque `WELCOME-7KQ4M2XA`.

## Comment les promotions s'additionnent

`PromotionProcessor` est un processeur de commande du noyau, étiqueté avant son `TaxOrderProcessor`, son
`ManualDiscountProcessor` et le `ShippingProcessor` du module de logistique, pour que chaque ligne soit taxée une fois
le rabais appliqué et que le seuil de livraison lise les lignes réduites. Chaque fois que la commande change :

1. les promotions non retirées dont le canal, le groupe, la devise, la période et la limite tiennent sont triées par
   code, puis chacune est déplacée après les promotions que nomme sa liste `after`, en profondeur d'abord, par le
   `BeforeAfterSorter` de Symfony ; un nom qui n'est celui d'aucune promotion est ignoré, et les listes qui bouclent
   sont écartées au profit de l'ordre par code ;
2. une promotion s'applique quand son code a été saisi et reste utilisable si elle en exige un, que le client a encore
   des utilisations et possède ce qu'elle demande, qu'aucune promotion avec laquelle elle est incompatible ne s'est
   appliquée avant elle, et que ses lignes admissibles atteignent son minimum ;
3. **chaque rabais se retranche de ce qu'ont laissé les promotions précédentes**, et ne fait jamais passer une ligne
   sous zéro ;
4. **une promotion exclusive qui donne quelque chose est la seule que reçoit la commande** : la première de ce genre
   écarte les promotions essayées avant elle comme celles qui la suivent, et elle est pesée seule, sur les lignes
   d'avant toute promotion — son minimum atteint et son rabais pris sur ce qu'elles valent, sans qu'une promotion
   écartée entre en conflit avec elle.

Une promotion qui ne s'applique plus — retirée, terminée, son code enlevé — tombe au changement suivant.

Chaque rabais garde son origine sur la commande : `promotion:<code>`, et `promotion:<code>:<promotion code>` quand un
code l'a débloqué. Les origines sont figées avec la commande quand elle est passée, et c'est à partir d'elles que les
utilisations sont comptées. Chaque code saisi est consulté une seule fois par évaluation, et les libellés sont lus une
seule fois, en une requête, pour toutes les promotions essayées.

## Le plancher de marge

Un plancher (LS-08) empêche la marge d'une ligne de passer sous le minimum de la boutique une fois ses promotions
cumulées. La marge se compte sur le prix, comme une boutique la lit : un plancher de 20 % sur des unités qui coûtent
8,00 est de 10,00 — `coût / (1 − marge)`, arrondi au cent supérieur —, et le plancher d'une ligne est celui de toutes
ses unités. Seule une ligne de produit dont le catalogue connaît le coût, dans la devise de la commande, en a un : sans
coût, on ne sait rien de sa marge.

- **`refuse`** : `PromotionProcessor` ramène les rabais de chaque ligne, dans l'ordre où ils ont été donnés, de sorte
  que chacun garde ce que les précédents ont laissé au-dessus du plancher et que les derniers cèdent d'abord ; un
  rabais à qui il ne reste rien est retiré. Un livre de règles de 30,00 qui coûte 20,00, avec 10 % puis 5,00 de rabais,
  garde 3,00 et 2,00 à un plancher de 20 % : 25,00. Une ligne déjà vendue sous son plancher n'a aucun rabais.
- **`warn`** : les rabais restent. `MarginFloor::breaches(order)` nomme chaque ligne que les promotions font passer sous
  son plancher — un `MarginBreach` avec la ligne, ce qu'elle vaut, son plancher et son coût —, pour que la caisse le
  montre avant la vente ou que l'administration le revoie.

Une livraison gratuite, portée par la commande plutôt que par une ligne, n'est jamais réduite. Les rabais manuels du
noyau viennent après les promotions et ne sont pas tenus au plancher.

## Codes et utilisations

- `PromotionCode::of(code, promotion, usageLimit)` : de 3 à 64 lettres majuscules, chiffres, `_` ou `-` ; `1`
  utilisation pour un code donné à un seul acheteur, `null` pour un code que tous peuvent utiliser.
- `Promotions::generateCodes(promotion, count, prefix, usageLimit = 1)` tire un lot de 1 à 10 000 codes de huit
  caractères qu'une personne relit sans les confondre — aucun `0`, `O`, `1`, `I` ni `L` —, chacun différent des autres
  et des codes stockés.
- **Les utilisations sont comptées dans la transaction qui passe la commande** : `Promotions::redeem(order)` compte
  une utilisation de chaque promotion qu'a obtenue la commande passée, lue dans les origines de ses rabais — jamais en
  évaluant de nouveau les promotions, qui peuvent avoir changé depuis —, du code qui l'a débloquée, et du client quand
  la promotion limite ses utilisations par client. Une promotion retirée après que la commande a été passée est quand
  même comptée ; une promotion commencée après ne l'est pas.

  ```php
  $entityManager->wrapInTransaction(function () use ($modifier, $order, $promotionService, $at): void {
      $modifier->place($order, $at);
      $promotionService->redeem($order);
  });
  ```

- **Chaque promotion est comptée une seule fois par commande** : une rangée d'utilisation l'enregistre, avec le code et
  le client, si bien qu'une tâche relancée, ou une commande rouverte et passée de nouveau, ne compte rien deux fois ;
  `redeem()` retourne les utilisations qu'il a ajoutées.
- **Une utilisation est réclamée contre sa limite immédiatement** : l'adaptateur Doctrine en ajoute une par un
  `UPDATE` qui ne s'applique que tant que la rangée est sous sa limite. Deux commandes qui ont pris la dernière
  utilisation d'un code avant que l'une ou l'autre soit passée ne la comptent donc jamais toutes les deux. La première
  utilisation d'un client insère sa rangée ; deux premières utilisations simultanées entrent en collision sur sa clé
  primaire. Le `redeem()` de la seconde commande lève `PromotionRefused` — ou la base de données refuse la rangée en
  double —, et son passage est annulé avec les utilisations déjà réclamées ; rouverte et recalculée, la commande
  n'obtient plus la promotion. Hors d'une transaction, l'adaptateur lève une `LogicException`.
- Une promotion ou un code qui a atteint sa limite ne s'applique plus ; un client qui a atteint la sienne ne l'obtient
  plus.

## Ce que lit un retour

Les rabais restent sur leurs lignes, avec leurs origines, dans la commande passée. `phil/commerce-returns-bundle` les
lit : un produit d'un lot retourné seul est remboursé à sa valeur moins tout le rabais du lot, jamais sous zéro, les
produits gardés étant payés en entier ; tout autre rabais est repris comme la part que sa ligne porte. Un produit
composé se retourne en entier, jamais une de ses parties.

## Stockage

Avec DoctrineBundle :

| Colonne de `phil_commerce_promotion` | Type | Contient |
|---|---|---|
| `code` | `VARCHAR(64)`, clé primaire | Le code de la promotion |
| `label` | `VARCHAR(255)` | Ce que montre le reçu, dans le texte propre de la promotion |
| `exclusive` | `BOOLEAN` | Si, une fois qu'elle donne quelque chose, elle est la seule |
| `action` | `VARCHAR(16)` | `percent_off`, `amount_off`, `buy_n_pay_x`, `bundle_price`, `fixed_unit_price`, `buy_x_get_y` ou `free_shipping` |
| `parts_per_million`, `amount`, `buy_quantity`, `pay_quantity` | `INTEGER`, `BIGINT`, `SMALLINT` | Ce qu'elle donne ; `amount` est le prix d'un lot ou un prix unitaire fixe ; zéro pour ce que son action n'utilise pas |
| `maximum_discount`, `maximum_gifts` | `BIGINT`, `INTEGER`, acceptent NULL | Le plus qu'un pourcentage retranche, le plus d'unités que donne un achetez X, obtenez Y |
| `bundle_groups` | JSON | Les groupes d'un lot, ou les listes achetée et donnée d'un achetez X, obtenez Y : leurs produits et leurs unités |
| `excludes_on_sale` | `BOOLEAN`, `false` par défaut | Si les produits en solde sont laissés de côté |
| `currency`, `minimum_subtotal` | `CHAR(3)`, `BIGINT` | Sa devise et son minimum |
| `skus`, `excluded_skus`, `channels`, `customer_groups`, `delivery_methods`, `owned_skus` | JSON | Ses conditions |
| `after_promotions`, `incompatible_with` | JSON | Son ordre et ses incompatibilités |
| `requires_code`, `starts_at`, `ends_at`, `usage_limit`, `per_customer_limit` | `BOOLEAN`, `DATETIME` en UTC (`datetime_utc_immutable`), `INTEGER` | Ses conditions |
| `uses`, `active` | `INTEGER`, `BOOLEAN` indexé | Ses utilisations, et `false` une fois retirée |

| Colonne de `phil_commerce_promotion_translation` | Type | Contient |
|---|---|---|
| `id` | `INTEGER`, clé primaire | La rangée |
| `promotion`, `locale` | `VARCHAR(64)` avec une clé étrangère, `VARCHAR(12)` ; uniques ensemble | La promotion, supprimée avec elle, et la locale |
| `label` | `VARCHAR(255)` | Le libellé dans cette locale ; vide tant qu'il n'est pas écrit |

| Colonne de `phil_commerce_promotion_code` | Type | Contient |
|---|---|---|
| `code` | `VARCHAR(64)`, clé primaire | Le code |
| `promotion` | `VARCHAR(64)`, indexé | La promotion qu'il débloque |
| `usage_limit`, `uses` | `INTEGER` | Sa limite et ses utilisations |

| Colonne de `phil_commerce_promotion_redemption` | Type | Contient |
|---|---|---|
| `order_number`, `promotion` | `VARCHAR(64)` chacune, clé primaire ensemble ; `promotion` indexé | La commande passée, et une promotion comptée pour elle |
| `code`, `customer` | `VARCHAR(64)`, nullable | Le code qui l'a débloquée, et le client qui a acheté |

| Colonne de `phil_commerce_promotion_customer_use` | Type | Contient |
|---|---|---|
| `promotion`, `customer` | `VARCHAR(64)` chacune, clé primaire ensemble | La promotion et le client |
| `uses` | `INTEGER` | Les utilisations que le client en a faites |
