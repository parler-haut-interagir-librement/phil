<!-- phil-dev source-sha256=31873b8dad8dd20b7002e3829d671a735c115efd084236c9b0092371726cc07f -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/commerce-storefront-bundle` à la suivante, et ce qu'une application en
fait. Le [journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.3 à la 0.4

### Un produit réservé ne s'ouvre qu'à son audience

La page d'un produit réservé par `Product::reserveFor()` répond maintenant 404 à un acheteur que son audience n'admet pas,
et le panier le lui refuse. Un client nommé par l'audience ne demande rien : c'est le client que donne
`CustomerAccounts`. Pour une audience qui nomme un **groupe**, dites à la vitrine les groupes de qui regarde, sans quoi
aucune page de ces produits ne s'ouvre :

```php
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups;

final readonly class ShopGroups implements CustomerGroups
{
    public function __construct(private Members $members)
    {
    }

    public function groupsOf(?string $customer): array
    {
        return null === $customer ? [] : $this->members->groupsOf($customer);
    }
}
```

```yaml
services:
    Phil\CommerceStorefrontBundle\Application\Contract\CustomerGroups: '@App\Shop\ShopGroups'
```

La commande est toujours passée pour le groupe qu'elle porte : continuez d'appeler `OrderModifier::changeAudience()` sur
le panier, comme avant.

### Les numéros de commande et les clients se comparent octet par octet

Sur MySQL et MariaDB, `order_number` prend la collation `utf8mb4_bin` dans `phil_storefront_checkout` et
`phil_storefront_cart`, et `claimed_by` la prend aussi dans `phil_storefront_checkout`, comme les numéros de commande
et les clients de `phil/commerce-bundle` 0.8. `doctrine:migrations:diff` écrit une seule migration pour les deux
paquets ; exécutez-la avec `doctrine:migrations:migrate`. Chaque ligne est gardée. Sur PostgreSQL et SQLite, elle
ajoute seulement un index de `phil/commerce-bundle`.

L'ancienne collation prenait `a-1` pour `A-1` : un passage à la caisse ou un panier écrit sous une autre casse que sa
commande était trouvé avec elle, et ne l'est plus après la migration. Listez-les **avant** la migration, et écrivez le
numéro exact de la commande dans ceux qui sont les siens :

```sql
SELECT 'checkout' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_storefront_checkout x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY)
UNION ALL SELECT 'cart' AS source, o.number, x.order_number FROM phil_commerce_order o
    JOIN phil_storefront_cart x ON x.order_number = o.number AND CAST(x.order_number AS BINARY) <> CAST(o.number AS BINARY);
```

Une commande dont le passage à la caisse était refusé parce que son numéro ne diffère d'un autre que par la casse n'en a
aucun : son acheteur le recommence.

L'ancienne collation prenait aussi `ann` pour `Ann` : la page de compte de l'un listait les commandes de l'autre.
Chaque client ne voit maintenant que les siennes. Si l'application écrivait la même personne de deux façons, ses
commandes se séparent : listez ces clients **avant** la migration, et écrivez l'identifiant que l'application emploie
aujourd'hui dans `customer` et `claimed_by` de ceux qui ne sont qu'une personne. Deux personnes ne demandent rien.

```sql
SELECT p.customer, GROUP_CONCAT(DISTINCT CONVERT(p.customer USING utf8mb4) COLLATE utf8mb4_bin) AS spellings FROM (
    SELECT customer FROM phil_commerce_order WHERE customer IS NOT NULL
    UNION ALL SELECT claimed_by FROM phil_storefront_checkout WHERE claimed_by IS NOT NULL
) p GROUP BY p.customer HAVING COUNT(DISTINCT CONVERT(p.customer USING utf8mb4) COLLATE utf8mb4_bin) > 1;
```

`utf8mb4_bin` ignore les espaces finales : la liste des commandes d'un client compare donc aussi les longueurs. Une
requête de l'application sur `claimed_by` fait de même si ses identifiants peuvent finir par une espace.
### Le stock d'une commande est réservé

Avec `phil/commerce-logistics-bundle` 0.7 ou plus récent dans le noyau, une commande passée réserve ses unités, et les
rend quand elle est annulée ou qu'elle expire. Il n'y a rien à configurer, mais trois choses à vérifier :

- **Une application qui réservait le stock elle-même** peut retirer ce code ; laissé en place, il ne réserve rien deux
  fois.
- **Une commande que personne ne paie tient ses unités jusqu'à son expiration**, 24 heures par défaut : appelez
  `OrderExpiry::sweep()` du noyau à intervalle régulier.
- **Les commandes passées avant la mise à jour ne tiennent rien.** Réservez celles qui restent à expédier, une fois
  chacune, par `Stock::reserve($order, $now)` ; celle qui lève `StockRefused` a été vendue au-delà du stock.

Une application qui tient son stock ailleurs déclare son propre `Application\Contract\OrderStock`.

### `UnitOfWork::transactional()`

Une application qui a son propre `UnitOfWork` ajoute la méthode : elle exécute l'appelable dans une transaction,
enregistre ce qu'il a changé et rend ce qu'il a retourné.

## De la 0.2 à la 0.3

### Deux colonnes au passage à la caisse

`phil_storefront_checkout` garde l'identifiant du lien de revendication émis pour une commande et le moment où son
courriel est parti. Créez-les par une migration (`doctrine:migrations:diff`) ; sur MySQL :

```sql
ALTER TABLE phil_storefront_checkout ADD claim_link VARCHAR(255) DEFAULT NULL, ADD claim_sent_at DATETIME DEFAULT NULL;
```

Une commande dont le courriel de revendication a été refusé avant la 0.3 a une invitation et aucun identifiant : elle
n'obtient toujours aucun autre lien. Là où les tables de `phil/access-links` sont sur la même connexion, cette étape
facultative permet à l'acheteur de redemander le sien. Un acheteur qui avait reçu un lien peut alors en recevoir un
second, qui ouvre la même revendication :

```sql
UPDATE phil_storefront_checkout SET claim_link = (
    SELECT i.id FROM phil_access_link_invitation i
    WHERE i.campaign = 'phil_storefront_claim' AND i.recipient = phil_storefront_checkout.order_number
) WHERE claimed_by IS NULL;
```

### La page de révision envoie ce qu'elle a montré

Une application qui remplace `checkout/review.html.twig` ajoute le champ au formulaire qui passe la commande. **Sans lui,
aucune commande n'est passée** : l'acheteur revient chaque fois à la révision.

```twig
<input type="hidden" name="reviewed" value="{{ reviewed }}">
```

Le gabarit reçoit aussi `changed`, vrai quand la commande a changé depuis qu'elle a été relue. Une page de révision
ouverte pendant le déploiement de la nouvelle version est montrée une fois de plus.

Le code qui appelle `CheckoutFlow::place()` passe `CheckoutFlow::fingerprint()`, lue quand l'acheteur relit la commande,
en quatrième argument ; le client est maintenant le cinquième. Un client laissé en quatrième place est lu comme
l'empreinte, et la commande est refusée par `ReviewOutdated`.

### L'étape de livraison peut n'avoir rien à offrir

`checkout/delivery.html.twig` reçoit `withdrawn`, vrai quand la méthode choisie n'est plus offerte, et s'affiche aussi
avec une liste `options` vide : une application qui le remplace le dit au lieu de dessiner un formulaire vide.

Un `DeliveryOptionSource` de l'application qui rend une liste vide pendant qu'une méthode reste choisie arrête maintenant
la commande à cette étape. Quand il ne reste rien à livrer, retirez la méthode par
`OrderModifier::chooseDeliveryMethod($order, null)`.

### Le panier nomme ses lignes

Une application qui remplace `components/Cart.html.twig` met la référence de la ligne à la place de la position :

- `data-live-index-param="{{ index }}"` devient `data-live-line-param="{{ line.reference.value }}"` ;
- `quantities[{{ index }}]`, dans `data-model`, devient `quantities[{{ this.lineKey(line) }}]`, et la valeur est lue par
  la même clé. Les attributs `name` du formulaire simple ne changent pas.

Une page de panier ouverte pendant le déploiement de la nouvelle version est rechargée avant que ses boutons servent de
nouveau.

### Vos propres liens de revendication

Un adaptateur de `ClaimLinks` rend un `ClaimLink` par `issue()`, avec un identifiant d'au plus 255 caractères, et
implémente `reissue()` : un autre lien de la même revendication, ou `null` une fois qu'elle est utilisée ou expirée. Le
code qui construit lui-même `AccessLinksClaimLinks` passe une horloge PSR-20.
