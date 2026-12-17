<!-- phil-dev source-sha256=cc0d16e90ae555c4a58970548690bdf5c35be6699c0a3ee594b0a6d368a27e09 -->
# Règles de vente

Une grille de prix, un mode de paiement ou un mode de livraison peut être restreint par une condition enregistrée de
[`phil/rules`](../../../rules/README.fr.md) : un arbre de `all`, `any`, `not` et de comparaisons typées, lu
strictement, avec la trace de ce qui l'a fait passer ou échouer. Les mêmes faits portent partout les mêmes noms : une
promotion de `phil/commerce-promotions-bundle` lit les règles comme une grille.

## Les faits d'une vente

`SaleFacts` construit les faits qu'une règle lit. Un fait que la vente ne connaît pas est omis : `fact.present`
distingue un invité d'un client, et toute autre condition sur lui échoue avec la raison `fact.missing`.

| Fait | Constante | Valeur |
|---|---|---|
| `moment` | `SaleFacts::MOMENT` | Le moment de la vente, pour `date.compare` |
| `customer_group` | `CUSTOMER_GROUP` | Le groupe de clients pour lequel la vente est tarifée |
| `channel` | `CHANNEL` | Un site, un point de vente |
| `customer` | `CUSTOMER` | L'identifiant stable du client ; absent pour un invité |
| `groups` | `GROUPS` | Tous les groupes du `Shopper`, pour `fact.contains` |
| `quantity` | `QUANTITY` | La quantité de la ligne tarifée, ou du panier |
| `subtotal`, `currency` | `SUBTOTAL`, `CURRENCY` | Le sous-total du panier en unités mineures, et son code ISO 4217 |
| `country` | `COUNTRY` | Le pays de livraison, ISO 3166-1 alpha-2, en majuscules |

```php
use Phil\CommerceCatalogBundle\Application\Rules\SaleFacts;

$line = SaleFacts::ofPricing($pricingContext, $shopper);           // ce que lit une grille
$cart = SaleFacts::of($now, 'retail', 'web', $shopper, quantity: 3, subtotal: $subtotal, country: 'CA',
    extra: ['loyalty_points' => static fn (): int => $points->of($customer)]);   // calculé seulement si une règle le lit
```

Les faits propres à l'application vont dans `extra`, sous d'autres noms : un fait de vente qui y est donné est
remplacé.

**Un sous-total se compare avec sa devise.** Une règle sur `subtotal` nomme aussi la devise —
`{"all": [{"type": "fact.equals", "operands": {"fact": "currency", "value": "CAD"}}, {"type": "fact.compare", …}]}` —,
sinon 5000 cents et 5000 yens passeraient pareil.

## Lire les conditions

`SaleConditions` lit et écrit les conditions, avec les types intégrés de `phil/rules` ou les `ConditionTypes` que
l'application passe, dans ses `Limits`. Une condition enregistrée est lue une fois jusqu'à `reset()`, et le cache
repart à zéro au-delà de 1 000 conditions.

| Membre | Règle |
|---|---|
| `read(json)` | La `Rule` ; un type inconnu, un opérande mal écrit ou une limite dépassée lève une `RulesException` |
| `canonical(json)` | Vérifie une condition soumise et la rend canonique, prête à enregistrer |
| `write(rule)` | Le JSON canonique : la même règle écrit toujours les mêmes octets |

## Grilles de prix

`PriceBook::restrictTo(json)` enregistre une condition, `restrictTo(null)` la retire, `rule()` la lit. Une grille
s'applique quand son groupe, son canal et sa période s'appliquent **et** que sa règle passe sur
`SaleFacts::ofPricing()` de la ligne. Une grille dont la règle échoue est sautée : la grille suivante tarife la ligne.

```php
$bulk = PriceBook::create('bulk', 'Volume', Currency::of('CAD'));
$bulk->restrictTo($conditions->canonical('{"version": 1, "condition":
    {"type": "fact.compare", "operands": {"fact": "quantity", "operator": "gte", "value": 10}}}'));
```

Enregistrez ce que rend `canonical()` : une condition est vérifiée à l'enregistrement, jamais trouvée fautive pendant
qu'un panier est tarifé.

## Aperçu avant et après

`PriceRulePreview::compare(proposed, lines)` montre ce qu'une grille changerait avant d'être enregistrée : pour chaque
ligne — un `Sellable` de produit et le `PricingContext` pour lequel il est tarifé —, le prix unitaire actuel et celui
avec la grille proposée. La grille proposée remplace celle de son code, ou rejoint les autres ; retirée, elle les
quitte.

```php
$rows = $preview->compare($editedBook, [[$dice, PricingContext::of(1, $now, 'retail', 'web')], [$dice, PricingContext::of(12, $now)]]);
// [['sku' => 'DICE', 'quantity' => 1, 'before' => 9.00 CAD, 'after' => 10.00 CAD, 'changed' => true], …]
```

Les deux prix passent par `PriceBookPrices::withBook()`, ordre des grilles et règles compris : l'aperçu ne diffère
jamais de ce que le panier facture ensuite. Une ligne qu'aucune grille ne tarife montre le prix de base que porte le
vendable. Rien n'est écrit ; un aperçu compare 500 lignes au plus.

**Proposez une grille à part.** Les grilles tarifées sont les entités que gère Doctrine : une grille changée sur place
avant l'aperçu tarife déjà comme changée, avant comme après. Construisez la proposition comme un nouveau `PriceBook`
du même code.

## Modes de paiement et de livraison

`rules.payment_methods` et `rules.delivery_methods` donnent une condition à un mode, par son code
([Configuration](configuration.md)). Les services `PhilCommerceCatalogBundle::PAYMENT_CHOICES` et
`DELIVERY_CHOICES` sont des `RuledChoices` :

| Membre | Règle |
|---|---|
| `eligible(codes, facts)` | Les modes parmi ceux-ci que la vente peut choisir, dans l'ordre donné |
| `allows(code, facts)` | Un mode sans condition est toujours offert |
| `why(code, facts)` | Le `Result` de la condition du mode, avec les feuilles qui ont décidé ; `null` sans condition |

Les conditions sont lues à la construction du service : une condition mal écrite lève là, jamais n'offre ni ne cache
un mode par erreur.

## Stockage

La condition d'une grille est la colonne `TEXT` nullable `sale_rule` de `phil_commerce_catalog_price_book` ; une
migration Doctrine de l'application l'ajoute (`doctrine:migrations:diff`), et les grilles sans condition gardent leur
comportement.
