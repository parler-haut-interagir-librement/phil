<!-- phil-dev source-sha256=ce747f5b9d73088af7e7f52566e452fdcb3bce7b516a146bbf247a12f9b6d55b -->
# Livraison

Un mode de livraison est une façon dont une commande parvient à son acheteur : l'expédition par un transporteur, la
livraison locale ou le ramassage à un emplacement. Il dessert des zones, coûte un prix, peut devenir gratuit à partir
d'un seuil et prend un certain nombre de jours.

```php
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryKind;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

$methods->addMethod(DeliveryMethod::of('post', 'Postes Canada', DeliveryKind::Shipping,
    Money::of(1_200, $cad), freeFrom: Money::of(7_500, $cad), zones: ['QC', 'ON'], minDays: 2, maxDays: 5));
$methods->addMethod(DeliveryMethod::of('pickup-mtl', 'Ramassage au magasin', DeliveryKind::Pickup,
    Money::zero($cad), pickupLocation: 'store-mtl', priority: 10));

$options->for($order);                              // the methods serving the order, by priority
$modifier->chooseDeliveryMethod($order, 'post');    // the core's OrderModifier; the cost follows
```

| Argument de `DeliveryMethod::of()` | Règle |
|---|---|
| `code`, `label` | Jusqu'à 64 lettres minuscules, chiffres, `_`, `.` ou `-` ; un libellé que montre le reçu |
| `kind` | `Shipping`, `LocalDelivery`, `Pickup` |
| `price`, `freeFrom` | Zéro ou plus ; le seuil dans la même devise |
| `zones` | Nommées comme la zone de taxe de la commande ; toutes les zones quand la liste est vide |
| `minDays`, `maxDays` | De 0 à 365, le minimum avant le maximum |
| `pickupLocation` | Exigé pour un ramassage, refusé sinon |
| `priority` | L'ordre dans lequel les modes sont offerts |

## Les modes qu'un article écarte

Une figurine qui exige une boîte retire l'enveloppe. `DeliveryOptions` demande aux services `DeliveryEligibility`,
étiquetés `phil_commerce_logistics.delivery_eligibility`, si une ligne écarte un mode, et n'offre un mode que si aucune
des lignes de la commande qui s'expédient ne l'écarte ; sans aucun, tous les modes qui desservent la commande sont
offerts.

```php
$options->for($order);          // ['parcel', 'pickup']: the envelope is gone
$exclusions = $options->exclusions($order);
$exclusions[0]->method->code;   // 'envelope'
$exclusions[0]->lines;          // the OrderLine of the figurine: what the cart names
```

- **Nommé au panier** : `exclusions()` donne, par priorité, chaque mode qui dessert la commande mais que des lignes
  écartent, avec ces lignes, pour que le panier explique quel article impose le colis.
- **De retour quand l'article part** : rien n'est stocké ; une fois la dernière ligne qui l'écarte retirée de la
  commande, le mode est offert de nouveau.
- **Seul ce qui s'expédie compte** : une ligne qui ne s'expédie pas — un atelier, un téléchargement — n'écarte rien.
- **Le mode choisi suit** : `chosen()` lit les modes offerts, donc un mode qu'un article écarte n'ajoute plus ses
  frais. Le port est décrit dans [extension-points.md](extension-points.md#deliveryeligibility).

## Ce que paie une commande

`ShippingProcessor` est un processeur de commande du noyau, étiqueté après le `PromotionProcessor` du catalogue et
avant le `TaxOrderProcessor` du noyau. Pour le mode que la commande a choisi
(`OrderModifier::chooseDeliveryMethod()`), s'il dessert toujours la zone de taxe de la commande dans sa devise, il
ajoute un ajustement `Shipping` libellé comme le mode : son prix, ou zéro une fois que les lignes, **après leurs
promotions**, atteignent son seuil. Un mode retiré, d'une autre zone ou inconnu n'ajoute rien ; l'application vérifie
`DeliveryOptions::chosen()` avant de passer la commande.

`ShippingTaxProcessor` taxe ces frais, étiqueté après le `TaxOrderProcessor` du noyau : la TPS et la TVQ s'appliquent
à la livraison que le vendeur facture comme elles s'appliquent aux biens qu'elle transporte. Les frais sont partagés
entre les catégories de taxe des lignes expédiées (le `LineShipping` de [shipments.md](shipments.md)), au prorata de
leurs bases après options, promotions et répartition ; les cents restants vont aux plus grands restes, pour que les
parts fassent les frais. Chaque part est taxée aux taux de sa catégorie dans la zone de la commande, un ajustement
`Tax` par taux sans ligne, libellé du code du taux, d'origine `shipping` (`ShippingTaxProcessor::ORIGIN`). Livraison
d'un livre de 30,00 et d'un jeu de 10,00 pour 8,00 au Québec : 6,00 paient la TPS, 2,00 la TPS et la TVQ. Quand toutes
les lignes expédiées sont gratuites, les frais suivent la catégorie de la première ; une commande sans ligne expédiée,
sans zone de taxe ou sans frais ne paie aucune taxe de livraison. Des prix taxes comprises en voient les taxes
retirées, en ajustements neutres, comme pour les lignes.

## Stockage

Avec DoctrineBundle, un mode de livraison est une rangée de `phil_commerce_logistics_delivery_method` : `code` (clé
primaire), `label`, `kind`, `price`, `currency`, `free_from`, `zones` (JSON), `min_days`, `max_days`,
`pickup_location`, `priority`, `active`.
