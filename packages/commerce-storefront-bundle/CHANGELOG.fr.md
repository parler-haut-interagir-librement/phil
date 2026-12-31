<!-- phil-dev source-sha256=2ee484aace59f67d30f2e0f6935009266ecf7cc62c7a32aad14742cb4bf963d5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-storefront-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Ajouté

- La revue d'un panier qui contient plus d'unités d'un article qu'une commande ne le permet le dit, et mène au panier.
- Un produit ou une variante vendu à partir d'une quantité minimale le dit sur sa page, avec le prix de cette quantité ;
  le formulaire commence à elle, et le schéma la donne dans `eligibleQuantity`.
- Une quantité qu'une règle refuse, à l'ajout d'un produit ou au changement du panier, est expliquée par les mots de la
  règle, avec le minimum ; le composant du panier garde les quantités saisies.

### Modifié

- Exige `phil/commerce-bundle` 0.8.1, qui trouve ce problème et donne la plus petite quantité d'un article.
- Refuse `phil/commerce-wholesale-bundle` avant la 0.3.1, dont les règles de quantité faisaient échouer une page de
  produit.
- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.

### Corrigé

- La page d'un produit dont la règle de quantité refuse une seule unité, ou celle de sa famille, répondait par une
  erreur 500 : le prix demandé est celui de la plus petite quantité permise.
- Le client qui réclame la commande d'un invité est compté en caractères, comme la colonne le compte : 200 lettres
  accentuées étaient refusées.
- L'erreur de la page des coordonnées dit la longueur permise d'un champ de l'adresse.

## 0.4.0-alpha - 2026-12-29

Les [notes de mise à niveau](UPGRADE.fr.md) donnent les étapes.

### Sécurité

- La page d'un produit dont la vente est réservée ne s'ouvre qu'à son audience : elle s'ouvrait à tout le monde, avec son
  prix et ses données schema.org. Les autres reçoivent la réponse d'un produit qui n'existe pas, sur la page comme de
  `POST /cart/add`, qui prenait le produit et montrait son nom et son prix dans le panier. La page d'une famille ne
  montre plus ses variantes réservées, ni leurs valeurs parmi `ProductView::$choices`. La page d'un produit réservé part
  avec `Cache-Control: private, no-store`. Une vente réservée à un groupe demande le nouveau port `CustomerGroups` :
  voyez les notes de mise à niveau.
- **Migration.** Sur MySQL et MariaDB, le passage à la caisse et le panier de la commande `A-1` ne sont plus trouvés
  pour `a-1`, et la commande `a-1` a son propre passage à la caisse : `BinaryKeysListener` donne à `order_number` la
  collation `utf8mb4_bin` dans les deux tables.
- **Migration.** Sur MySQL et MariaDB, les commandes de la page de compte de `ann` ne sont plus mêlées à celles de
  `Ann`, ni à celles qu'un client nommé `ánn` a revendiquées : `claimed_by` prend la collation `utf8mb4_bin` dans la
  même migration, comme les clients de `phil/commerce-bundle` 0.8, et `DoctrineCustomerOrders` compare aussi les
  longueurs, qui distinguent deux identifiants qui ne diffèrent que par une espace finale.
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une
  pour l'autre deux commandes dont les numéros diffèrent par la casse. Les commandes d'un client sont jointes à leur
  passage à la caisse par le numéro de commande : exécutez les deux migrations ensemble.
- Refuse `phil/commerce-logistics-bundle` avant la 0.7 : sur MySQL et MariaDB, les réservations et les envois de la
  commande `A-1` étaient pris pour ceux de `a-1`. Exécutez sa migration sur MySQL et MariaDB.
- Demande `phil/commerce-catalog-bundle` 0.4, et n'accepte plus les versions antérieures, qui vendaient à tout le monde
  les variantes d'une sous-famille réservée et où, sur MySQL et MariaDB, l'exemplaire communautaire de `Ann` était pris
  pour celui de `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Ajouté

- Le port `Application\Contract\CustomerGroups` donne les groupes de qui regarde la boutique, pour les ventes réservées
  à un groupe ; `NoCustomerGroups`, la valeur par défaut, n'en donne aucun. `StorefrontContext::shopper()` donne
  l'acheteur.
- Le contrat `OrderStock`, que `LogisticsOrderStock` réalise pour `phil/commerce-logistics-bundle` ; un service de ce
  nom dans l'application le remplace.

### Modifié

- **Rupture.** `ProductDetails` prend `ProductAccess` à la place de `ProductAvailability`, et `Carts` prend le
  `ProductRepository` et `ProductAccess` après `OrderNumbers`. `ProductDetails::of()` et `Carts::add()` prennent
  l'acheteur en dernier, un invité s'il est omis. Une application qui ne construit ni l'un ni l'autre ne change rien.
- Demande `doctrine/dbal` 4.6 par son nom, qui venait jusqu'ici avec l'ORM.
- Les commandes d'un compte sont trouvées par des requêtes qui emploient chacune un index, avec celui qu'ajoute
  `phil/commerce-bundle` 0.8, au lieu d'une seule qui lisait toute la table.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- **Rupture.** `UnitOfWork` gagne `transactional()` : une application qui a sa propre implémentation l'ajoute.

### Corrigé

- Les données schema.org d'un produit qu'on ne peut pas commander disent `OutOfStock`, comme le flux marchand : elles
  disaient `InStock`.
- Un client connecté qu'une audience nomme peut passer sa commande : la revue avait lieu avant que la commande ait son
  client, et refusait toujours la ligne réservée.
- Une boutique qui a aussi `phil/commerce-logistics-bundle` ne vend plus au-delà de ce que ses tablettes contiennent :
  une commande passée réserve ses unités dans la transaction qui l'enregistre, sans réglage. Les acheteurs qui passent
  au même moment une commande du même produit s'attendent l'un l'autre, et celui qui n'a plus de stock retourne à la
  page de révision, où la ligne le dit. Les ventes sans stock permises et les produits sans stock suivi se vendent comme
  avant, de même que tout ce que vend une boutique sans le module de logistique.

## 0.3.0-alpha - 2026-12-26

Les [notes de mise à niveau](UPGRADE.fr.md) donnent les étapes.

### Modifié

- **Rupture.** `CheckoutFlow::place()` prend l'empreinte de ce que l'acheteur a relu, avant le client, et la page de
  révision l'envoie dans `reviewed` : une application qui remplace `checkout/review.html.twig` ajoute le champ, sans
  lequel aucune commande n'est passée. `CheckoutFlow::fingerprint()` la donne, et `needsDelivery()` dit s'il reste une
  livraison à choisir.
- **Rupture.** `ClaimLinks::issue()` rend un `ClaimLink`, l'adresse et l'identifiant de la revendication, et `reissue()`
  donne un autre lien de la même revendication. `AccessLinksClaimLinks` prend une horloge.
- **Rupture.** Le Live Component `PhilStorefrontCart` nomme une ligne par sa référence : `remove` prend `line` au lieu
  d'`index`, et `quantities` a pour clés `lineKey()`. Une application qui remplace `components/Cart.html.twig` suit.
- **Migration.** `phil_storefront_checkout` a deux colonnes de plus, `claim_link` et `claim_sent_at`.

- Les exigences de développement acceptent `phil/access-links` 0.3, ainsi que 0.2.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Exige au moins `phil/commerce-catalog-bundle` 0.3.2-alpha, sa dernière version de sécurité ; les versions antérieures,
  qui acceptent un `phil/redirects-bundle` dont l'export CSV pouvait exécuter une cellule comme une formule, ne sont
  plus acceptées.

### Corrigé

- Un mode de livraison choisi qui n'est plus offert, parce que le panier, l'adresse ou la boutique a changé, renvoie
  l'acheteur à l'étape de livraison, qui le dit, même quand il ne reste aucun autre mode. La commande était passée sans
  ses frais de livraison.
- Une commande qui a changé depuis l'affichage de la révision — une ligne, un prix, l'adresse, la livraison, une
  promotion terminée — n'est pas passée : la révision est montrée de nouveau, avec la commande telle qu'elle est. Une
  révision restée ouverte dans un onglet passait des articles et un total que l'acheteur n'avait pas vus.
- Le lien de revendication d'une commande part avec la reprise de son message quand le serveur de courriel l'a refusé.
  La reprise n'envoyait rien et comptait comme une réussite. Le courriel peut partir deux fois quand une panne le suit :
  les deux liens s'ouvrent, pour une seule revendication.
- « Retirer » et les quantités du Live Component du panier vont à la ligne pour laquelle ils étaient affichés. Quand un
  autre onglet avait changé le panier, ils allaient à la ligne qui avait pris sa position ; maintenant rien ne change,
  et la page dit que le panier a changé.

- Un lien de revendication est utilisé une fois que la commande a son client. Il l'était avant : une panne à
  l'enregistrement laissait alors la commande sans client, et aucun autre lien n'était jamais envoyé. Le même client peut
  confirmer de nouveau jusqu'à l'expiration du lien, et un lien perdu par cette panne s'ouvre de nouveau. Un adaptateur
  de `ClaimLinks` rend la commande par `orderOf()` jusqu'à l'expiration du lien, même une fois utilisé.
- La même soumission du passage à la caisse lance le paiement avant lequel la première s'est arrêtée, à partir de 90
  secondes après la passation. L'acheteur arrivait à la confirmation, et devait demander à payer de nouveau.

## 0.2.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les commandes d'un compte sont lues en une requête, pour l'affichage seulement : la page lisait chaque
  commande à part. Le port `CustomerOrders` les donne par `ordersOf()`, qui remplace `numbersOf()` ; une application
  qui a son propre adaptateur rend les commandes au lieu de leurs numéros.
- Un test tient la liste des produits et les commandes d'un compte à leur nombre de requêtes, afin qu'aucune requête
  ne s'ajoute pour chaque ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les
  compte.

### Corrigé

- Le corps du courriel qui porte le lien de rattachement est traduit : il affichait les clés de traduction
  `storefront.claim.email.body` et `storefront.claim.email.ignore` à la place du texte, dans toutes les langues.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- La liste des produits d'un canal, page par page avec le curseur du catalogue, filtrée par catégorie, disponibilité et
  prix dans un lien à partager, lue par blocs bornés.
- La page de produit : les variantes d'une famille, le prix des résolveurs de prix unitaire du noyau, la disponibilité,
  le formulaire d'ajout au panier, et le `Product` de schema.org en JSON-LD, sans offre quand le prix est masqué.
- Le panier : une commande à l'état de panier, retrouvée par un jeton aléatoire dans un témoin de connexion `HttpOnly`,
  `Secure`, `SameSite=Lax` et stockée sous forme de son SHA-256 ; des quantités bornées ; le Live Component
  `PhilStorefrontCart` par-dessus un formulaire simple, sur `symfony/ux-live-component` 3.8.1 ou ultérieur et Twig
  3.31.1 ou ultérieur : servi par son nom seulement, jamais par sa classe, rien de rendu pour une action refusée avant
  son exécution, et le panier jamais écrit dans la barre d'adresse.
- Le passage à la caisse : les coordonnées de l'acheteur copiées dans `phil_storefront_checkout`, la zone fiscale de
  l'adresse, les modes de livraison de `DeliveryOptionSource`, la commande passée une seule fois par clé d'idempotence,
  le paiement par les `Payments` du noyau, et une confirmation sans pistage.
- L'API du noyau employée là où la vitrine gardait la sienne : les méthodes offertes sont les `payment_methods` que les
  `PaymentMethods` du noyau acceptent en ce moment, la méthode choisie est gardée sur la commande, et la révision
  énumère les problèmes que le `OrderModifier` du noyau garde sur le panier — un prix changé, accepté par
  `POST /checkout/acknowledge` ; une ligne qui n'est plus vendue ; un mode retiré — qui bloquent la passation jusqu'à ce
  qu'ils soient réglés.
- Payer de nouveau : un paiement qui ne démarre pas laisse la commande passée ; la confirmation d'une commande qui doit
  encore offre `POST /checkout/pay-again`, qui crée un lien de paiement des `PaymentLinks` du noyau et révoque ceux
  encore ouverts ; `/pay?token=…` montre la commande telle que passée, jamais le courriel ni l'adresse de l'acheteur, et
  paie ce qui reste ; `Application\PaymentRetries` pour une application qui envoie le lien elle-même.
- Le passage à la caisse en invité : aucune fiche de client à moins que l'acheteur en demande une, et la commande
  réclamée ensuite par un lien à usage unique de `phil/access-links` envoyé à l'adresse de la commande, par les
  transports de Mailer pour qu'aucune file d'attente ne garde l'adresse ni le lien ; avec `claims.bus`, un *worker*
  l'envoie à partir d'un message `SendClaimLink` qui ne contient que le numéro de la commande et la locale.
- Le compte : les commandes du client connecté par `CustomerAccounts`, le *voter*
  `phil_commerce_storefront.view_order`, et `POST /account/orders/{number}/pay-again`, qui paie de nouveau depuis sa
  page une commande qui doit encore quelque chose.
- Les ports `CustomerAccounts`, `CustomerOrders`, `DeliveryOptionSource`, `TaxZones`, `OrderNumbers`, `ClaimLinks`,
  `ClaimLinkSender`, `ClaimLinkRequests` et `UnitOfWork`, avec leurs valeurs par défaut et leurs adaptateurs, dont celui
  de `phil/commerce-logistics-bundle`.
- La commande `phil:storefront:sweep` : les paniers inactifs abandonnés, les coordonnées des invités oubliées après leur
  durée de conservation.
- Le CSRF sans état sur chaque formulaire, les pages privées jamais mises en cache, des gabarits Twig remplaçables en
  anglais et en français — dont la page de paiement que le script d'un processeur termine —, une feuille de style pour
  AssetMapper, et la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-logistics-bundle` 0.6, la version mineure qui sort avec lui,
  et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.
- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
