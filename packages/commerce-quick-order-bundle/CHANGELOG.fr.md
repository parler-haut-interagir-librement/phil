<!-- phil-dev source-sha256=4a0b25de6ed0ac0f27a1c2a774bc74ded4212d596f82b2d1b6a3b90a35f0c58a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-quick-order-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- Une ligne qui porterait le panier au-dessus des unités qu'une commande peut contenir d'un article,
  `Sellable::$maxQuantity`, est `QuantityRefused`, dans l'aperçu et à l'application du collage.
- `$minimum`, `$maximum` et `$step` sur `QuickOrderLine` et `AppliedLine` : les quantités qu'une ligne peut contenir de
  l'article, que l'aperçu dit avant tout ajout au panier. Un `QuickOrder` que vous construisez vous-même prend les
  `AllowedQuantities` du noyau en dernier argument.
- `AppliedLine::$asked`, les unités que la ligne demandait, et `AppliedLine::$messages`, ce que la règle dit à
  l'acheteur.

### Modifié

- Exige `phil/commerce-bundle` 0.9, qui pose cette limite.
- Refuse `phil/commerce-wholesale-bundle` avant la 0.3.1, dont les refus arrêtaient une commande rapide.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- **Rupture** : les `$choices` de `QuickOrder::apply()` ont pour clé `QuickOrderLine::$key`, nouvelle, au lieu du numéro
  de ligne. Une ligne ajoutée ou enlevée entre l'aperçu et l'application donnait à une ligne l'édition choisie pour une
  autre.

### Corrigé

- Une quantité refusée par les règles de `phil/commerce-wholesale-bundle` — sous le minimum, au-dessus du maximum, entre
  deux pas — arrêtait un collage, une lecture, une liste ou une commande passée par une exception, après que les lignes
  d'avant avaient changé le panier : la ligne est `QuantityRefused` et les autres passent. L'aperçu refuse déjà chacune
  de ces quantités.

## 0.2.0-alpha - 2026-12-29

### Sécurité

- Un produit dont la vente est réservée à d'autres est refusé dès la recherche de son SKU ou de son code-barres, avec
  exactement la réponse d'un code inconnu : un collage, une lecture, une liste et une commande passée le trouvaient,
  montraient sa description et le mettaient au panier, et seule la revue du panier le refusait. `BuyerAdmission`
  interroge les ventes réservées du catalogue pour le client et le groupe de clients du panier. Voir [Produits
  réservés](doc/fr/quick-order.md#produits-réservés).
- `ShoppingLists::copy()` signale un produit dont la vente est réservée à d'autres comme `NotFound`, exactement comme un
  produit que le catalogue ne vend pas : `Added` et `AlreadyPresent` disaient à un acheteur qu'il existe. Voir [Copier
  des lignes entre listes](doc/fr/shopping-lists.md#copier-des-lignes-entre-listes).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Demande `phil/commerce-catalog-bundle` 0.4, et n'accepte plus les versions antérieures, où, sur MySQL et MariaDB,
  l'exemplaire communautaire de `Ann` était pris pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- `CodeLookup::candidatesFor()` reçoit le panier en second argument, et `CatalogCodeLookup` un `BuyerAdmission` avant
  son `GtinIndex` : une application qui a sa propre recherche ajoute le paramètre, et celle qui construit les services à
  la main leur donne un `CatalogAdmission`.
- `ShoppingLists::copy()` reçoit le panier de l'acheteur qui demande, avant la date, et `ShoppingLists` un
  `BuyerAdmission` en dernier argument : chaque appel à `copy()` ajoute le panier, et une application qui construit le
  service à la main lui donne le même `CatalogAdmission` qu'à `QuickOrder` ; sans lui, rien n'est réservé.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.3.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- Exige au moins `phil/commerce-catalog-bundle` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures,
  qui acceptent un `phil/redirects-bundle` dont l'export CSV pouvait exécuter une cellule comme une formule, ne sont
  plus acceptées.

## 0.1.0-alpha - 2026-12-22

### Ajouté

- Les collages et les lectures tenus au débit de chaque acheteur : `QuickOrder` prend un
  `Application\Port\QuickOrderThrottle`, qui compte chaque collage, aperçu ou appliqué, et chaque lecture, comme une
  `Domain\ThrottledAction`, avant toute recherche ; les listes d'achat et les commandes passées ne sont pas comptées.
  Un collage pèse ses lignes non vides, une au moins, et il est lu avant d'être compté, de sorte qu'un collage trop
  long est refusé sans être compté. `Infrastructure\RateLimit\RateLimitThrottle` consomme les limiteurs de
  `phil/rate-limit-bundle` pour la requête principale, son refus étant le `TooManyRequests` de ce bundle (429 avec
  `Retry-After`) ; rien n'est compté hors d'une requête.
- Le bundle déclare deux limiteurs dans la configuration de `phil/rate-limit-bundle`, sur une minute glissante, par
  acheteur connecté ou sinon par adresse : `phil_commerce_quick_order.paste`, 15 000 lignes — 30 collages de 500
  lignes —, et `phil_commerce_quick_order.scan`, 120 lectures. Les options `rate_limits.paste` et `rate_limits.scan`
  les nomment par défaut ; un autre limiteur, ou `~` pour aucun, peut être nommé à la place, et un limiteur du même nom
  déclaré par l'application est fusionné par-dessus celui du bundle. Un limiteur nommé doit être l'un de ceux que
  déclare `PhilRateLimitBundle`, sinon la construction s'arrête (`QuickOrderRateLimitPass`).
- `QuickOrder`, le service : `preview()` lit un collage — un `code` ou `code quantité` par ligne, séparés par une
  tabulation, un point-virgule, une virgule ou des espaces — et dit, ligne par ligne, ce qu'il ferait au panier, sans
  rien écrire ; `apply()` recherche tout de nouveau et change le panier par l'`OrderModifier` du noyau, aux prix que
  donnent ses résolveurs, une ligne refusée n'arrêtant jamais les autres ; un choix parmi les candidats d'un code
  ambigu doit être l'un d'eux.
- `PasteMode` : « porter à », où coller deux fois la même liste laisse le panier comme le premier collage l'a laissé,
  ou « ajouter » ; les lignes d'un même article comptent ensemble.
- `QuickOrder::scan()`, une unité d'un code lu ; `previewReorder()` et `reorder()`, une commande passée ou annulée du
  client achetée de nouveau aux prix du jour ; `previewList()` et `load()`, une liste d'achat chargée dans le panier,
  ses collisions avec le panier montrées d'abord et les autres lignes du panier gardées.
- `PastedText` et `PastedLine` : un collage refusé en entier au-delà de 500 lignes ou de 64 Kio par défaut, les lignes
  vides sautées mais comptées, les lignes illisibles signalées par leur numéro sans leur texte.
- `LineStatus`, `LineOutcome`, `QuickOrderPreview`, `QuickOrderLine`, `AppliedLine` et `Quantity` (de 1 à 9 999 unités).
- `ShoppingLists` : des listes nommées par propriétaire, un client ou un compte, 100 par propriétaire et 500 lignes par
  liste par défaut ; faites vides, du panier, d'une commande passée ou d'un aperçu, avec ce qui a été laissé de côté
  (`CreatedList`) ; renommées, changées, dupliquées, retirées ; des lignes copiées d'une liste à une autre avec le sort
  de chacune (`CopiedLine`, `CopyOutcome`), la source laissée intacte. Une liste se trouve par son identifiant et son
  propriétaire, jamais par son nom.
- `ShoppingList` et `ShoppingListLine`, versionnées pour qu'un enregistrement par-dessus une copie plus récente soit
  refusé.
- `Application\Port\CodeLookup` et `CatalogCodeLookup` : le SKU d'un produit tel que tapé, puis en majuscules, puis un
  GTIN ou un ISBN par `Application\Port\GtinIndex`, dont `InMemoryGtinIndex` garde les codes en mémoire.
- `Domain\Contract\ShoppingListRepository` ; des magasins en mémoire et par Doctrine DBAL, avec `QuickOrderTables` et
  l'écouteur de schéma qui ajoute la table à celui de l'ORM.
- `QuickOrderRefused` et `QuickOrderExceptionInterface`.
- `PhilCommerceQuickOrderBundle` : la configuration `phil_commerce_quick_order` (magasin, connexion, recherche des codes,
  index des GTIN, limites d'un collage et des listes d'un propriétaire) et ses services.
- La cible de fuzz `quick-order-paste` et le banc `QuickOrderBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- `phil/rate-limit-bundle` et `symfony/http-foundation` sont requis : les collages et les lectures sont limités par
  défaut, et sans `PhilRateLimitBundle` enregistré la construction du conteneur s'arrête, à moins que
  `rate_limits.paste` et `rate_limits.scan` soient tous deux `~`.

- Sans `gtin_index`, la recherche du catalogue lit le service `GtinIndex` quand il existe : le `DbalGtinIndex` que
  déclare `phil/commerce-catalog-bundle` 0.1.5-alpha, de sorte que les GTIN et les ISBN sont trouvés sans configuration.
- Accepte `phil/rate-limit-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Exige `phil/barcode` 0.2 et `phil/commerce-catalog-bundle` 0.2, les versions mineures publiées le 2026-12-15, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/ddd-bundle` 0.4 et `phil/money` 0.2, les versions mineures publiées le
  2026-12-15, et aucune plus ancienne.
- Les tests exigent `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs du domaine qu'ils emploient viennent de
  `Phil\Ddd\…` au lieu de `Phil\DddBundle\Domain\…`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
