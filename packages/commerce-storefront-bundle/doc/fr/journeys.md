<!-- phil-dev source-sha256=4c6a2d90424acd70856ec69cc261f8f60c1df48064c12a7da0db726ac5c88da6 -->
# Parcours

Chaque page de la vitrine, sous le préfixe avec lequel l'application importe les routes. Une page GET ne change rien ;
chaque changement est un POST qui porte le jeton CSRF et répond par un 303 vers une page GET, de sorte qu'un
rechargement répète le GET. Les pages d'une personne — panier, passage à la caisse, compte, revendication — sont
envoyées avec `Cache-Control: no-store, private`, `Referrer-Policy: same-origin` (`no-referrer` sur la page de
revendication) et `X-Robots-Tag: noindex`.

## Liste — `GET /`

Les produits que le canal affiche, par SKU (UGS), avec le `ProductListing` du catalogue : les familles et les produits
à part entière, jamais les variantes, que la page de leur famille offre, ni ce que le canal réserve à son lien direct
ou cache.

La chaîne de requête porte les filtres et le curseur, de sorte qu'une page filtrée est un lien à partager :

| Paramètre | Ce qu'il retient |
|---|---|
| `category` | Les produits d'une catégorie du `ProductClassification` du catalogue, toute sa branche comprise. |
| `available=1` | Seulement ce qui peut être commandé maintenant. |
| `min`, `max` | Une plage de prix de base, en unités mineures. |
| `after` | Le curseur de la page suivante, que donne le lien « Page suivante » de la page. |

Une valeur qui ne peut pas en être une est écartée plutôt que refusée. Le `ProductListing` n'a aucun filtre propre : la
liste le lit donc par tranches de 100 et garde ce qui passe ; cinq tranches au plus sont lues pour une page, et une
page qui a trouvé moins de produits que demandé donne tout de même le curseur où la lecture s'est arrêtée.

## Page de produit — `GET /products/{sku}`

Le nom du produit dans la locale de la page, ses attributs, son prix selon les résolveurs de prix unitaire du noyau —
dont les listes de prix du canal, comme le panier le fixera —, sauf si le canal le cache, et le formulaire qui
l'ajoute au panier tant qu'il peut être commandé. Une famille offre en liste ses variantes encore vendues. Un produit
retiré ou caché répond 404 ; celui que le canal réserve à son lien direct a sa page.

Quand une règle refuse une seule unité, comme peuvent le faire celles de `phil/commerce-wholesale-bundle`, le prix est
celui de la plus petite quantité permise, selon le port `SmallestQuantity` du noyau. La page donne cette quantité et ce
qu'elle coûte, le formulaire commence à elle, et une variante nomme la sienne dans la liste. La page est la même pour
tous : une règle propre à un groupe de clients n'y est pas.

Un produit dont la vente est réservée répond 404, comme un produit qui n'existe pas, à un acheteur que son audience
n'admet pas : le client de `CustomerAccounts` dans les groupes de `CustomerGroups`. Quand son audience est annoncée, sa
page a le prix sans le formulaire. Une famille omet les variantes réservées à d'autres. Une telle page varie selon
l'acheteur : elle part avec `Cache-Control: private, no-store`. Voyez
[Ventes réservées](https://github.com/parler-haut-interagir-librement/commerce-catalog-bundle/blob/main/doc/fr/reserved-sales.md).

La page porte le `Product` de schema.org du produit dans un `<script type="application/ld+json">`, sans jeton et sans
offre quand le prix est caché ou que le produit est une famille. Une quantité minimale est le `eligibleQuantity` de son
offre. Un produit que le canal ne laisse pas commander est `OutOfStock`.

## Panier — `GET /cart`, `POST /cart/add`, `POST /cart/update`

Le premier produit ajouté ouvre un panier : une commande du canal à l'état de panier, numérotée par `OrderNumbers`, et
un jeton aléatoire de 192 bits dans le témoin de connexion, dont seul le SHA-256 est stocké. Les produits suivants vont
dans le même panier ; une fois sa commande passée, le produit suivant en ouvre un nouveau.

- `POST /cart/add` prend `sku` et `quantity` ; le prix est toujours celui du serveur.
- `POST /cart/update` prend `lines[]` et `quantities[]`, une quantité de 0 retirant la ligne, ou `remove`, la référence
  de la ligne.
- La page du panier affiche le Live Component `PhilStorefrontCart`, un simple formulaire qui envoie à `/cart/update`,
  dont le composant reprend les boutons quand JavaScript s'exécute. Chaque action nomme sa ligne, jamais sa position :
  quand le panier a changé dans un autre onglet et qu'une ligne affichée n'y est plus, rien ne change et la page le dit.

Une ligne contient de 1 à `max_quantity` unités. Un produit que le canal ne laisse pas commander ou réservé à d'autres,
un SKU inconnu ou une quantité hors des bornes répond 422 avec une page qui le dit. Une quantité qu'une règle refuse — le
minimum de `phil/commerce-wholesale-bundle`, par exemple — répond par le message de la règle, et le composant du panier
garde les quantités saisies.

## Passage à la caisse — `/checkout`, `/checkout/delivery`, `/checkout/review`, `POST /checkout/place`

1. **Coordonnées** (`/checkout`) : le courriel et l'adresse de livraison, copiés dans le passage à la caisse à côté de
   la commande, et, quand la boutique crée des fiches de client et que l'acheteur est déconnecté, la case qui en
   demande une. L'adresse fixe la zone de taxation de la commande par `TaxZones`, et les processeurs du noyau la
   taxent.
2. **Livraison** (`/checkout/delivery`) : les méthodes de `DeliveryOptionSource`, avec ce que chacune coûte à la
   commande. S'il n'y en a aucune, l'étape est sautée. Une méthode choisie qui n'est plus offerte — le panier,
   l'adresse ou la boutique a changé — ramène ici l'acheteur depuis la révision et depuis la passation, même quand il ne
   reste aucune autre méthode : la page mène alors aux coordonnées et au panier.
3. **Révision** (`/checkout/review`) : les lignes, les taxes et le total, l'adresse, la méthode de paiement parmi les
   `payment_methods` que le noyau accepte en ce moment — une méthode qu'aucun *gateway* ne sert est écartée —, et une
   clé d'idempotence de 192 bits aléatoires dans le formulaire, avec l'empreinte de ce que la page montre : le numéro de
   la commande, ses lignes, ses frais et son total, la livraison et les adresses. Les problèmes que le noyau garde sur
   le panier sont énumérés au-dessus : un prix changé, avec le prix que l'acheteur a vu et le nouveau, et le formulaire
   `POST /checkout/acknowledge` qui accepte les nouveaux prix ; une ligne qui n'est plus vendue, avec le retour au
   panier ; un mode de paiement retiré, qu'un autre choix règle.
4. **Passation** (`POST /checkout/place`) : le `OrderModifier` du noyau revoit le panier selon ce qui est vendu en ce
   moment et le passe, puis son paiement est lancé par les `Payments` du noyau pour ce qui reste à payer. Une revue qui
   trouve un problème ne passe rien : le problème est enregistré avec le panier et l'acheteur retourne à la révision. De
   même quand la commande n'est plus celle qui a été relue, parce qu'un autre onglet l'a changée ou qu'une promotion est
   terminée : la révision le dit et montre la commande telle qu'elle est. La même clé sur une commande déjà passée
   répond par un 303 vers la confirmation et ne lance aucun second paiement ; une autre clé est refusée. Quand la
   première soumission s'est arrêtée avant d'enregistrer un paiement, la même clé lance ce paiement, par la méthode avec
   laquelle la commande a été passée, à partir de 90 secondes après la passation : plus tôt, la première soumission
   attend peut-être encore le processeur, et l'acheteur arrive à la confirmation, qui offre de payer.

   Avec `phil/commerce-logistics-bundle`, la passation réserve les unités de la commande dans la même transaction. Les
   acheteurs d'un même produit qui passent leur commande au même moment sont servis l'un après l'autre, et une ligne que
   les tablettes ne couvrent plus devient un problème de la révision. Les unités reviennent quand la commande est
   annulée ou expire sans paiement : l'application appelle `OrderExpiry::sweep()` du noyau à intervalle
   régulier.

   - Un *gateway* qui donne une redirection envoie l'acheteur à la page https du processeur.
   - Celui qui donne un secret client affiche `checkout/pay.html.twig`, qu'une application dont le processeur exécute
     un script dans la page remplace : la vitrine ne charge aucun script tiers.
   - Sinon, l'acheteur arrive à la confirmation.
   - Un paiement qui ne démarre pas — le noyau le refuse, ou le processeur ne répond pas — laisse la commande passée,
     et l'acheteur arrive à la confirmation, qui offre de la payer de nouveau.

## Confirmation — `GET /checkout/complete`

Le numéro, les lignes et les totaux de la commande, lus par le témoin de connexion du panier : ni pixel, ni script, ni
paramètre de campagne. Pour la commande d'un invité, avec les revendications activées, un formulaire offre d'envoyer un
lien de revendication. Une commande qui doit encore, sans paiement en cours, offre un formulaire pour la payer de
nouveau.

## Payer de nouveau — `POST /checkout/pay-again`, `GET|POST /pay?token=…`

`POST /checkout/pay-again` crée un lien de paiement des `PaymentLinks` du noyau pour la commande du panier du
navigateur, révoque ses liens encore ouverts et envoie l'acheteur à `/pay?token=…`. Le lien ouvre la commande telle
qu'elle a été passée, ses lignes et ses prix gardés, pendant les `payment_links.default_hours` du noyau (72 par
défaut), et jamais une fois la commande payée, annulée ou expirée. Sa page montre le numéro, les lignes et les totaux
de la commande, jamais le courriel ni l'adresse de l'acheteur, et le formulaire qui paie ce qui reste par une méthode
offerte ; un lien remplacé, utilisé, expiré ou inconnu ouvre la même page fermée, avec un 404.
`Application\PaymentRetries::link()` donne le jeton à une application qui envoie le lien elle-même, par courriel après
un paiement échoué par exemple.

## Revendication — `POST /checkout/claim`, `GET|POST /claim?token=…`

`POST /checkout/claim` envoie un lien à usage unique à l'adresse avec laquelle la commande a été passée, une fois par
commande, et répond de la même façon qu'un lien soit parti ou non. Avec `claims.bus`, la requête envoie un message
`SendClaimLink`, qui porte le numéro de la commande et la locale, et le *worker* qui le traite émet le lien et envoie
le courriel. Quand le serveur de courriel le refuse, la panne est levée, afin que le message soit repris, et l'essai
suivant envoie un autre lien de la même revendication ; sans bus, l'acheteur redemande le lien. Un courriel dont l'envoi
est suivi d'une panne peut partir deux fois : les deux liens s'ouvrent, pour une seule revendication. Un *worker* arrêté
entre le lien qu'il a émis et le passage à la caisse qu'il enregistre laisse une revendication qu'aucune reprise ne
termine. Le lien ouvre une page qui nomme la commande et ne change rien ; un client connecté la confirme par un
formulaire, qui lui rattache la commande, puis utilise le lien. La page ne s'ouvre ensuite plus ; le même client qui
confirme de nouveau est envoyé à la commande, afin qu'une revendication interrompue par une panne se termine avec le
même lien, jusqu'à son expiration.

## Compte — `GET /account/orders`, `GET /account/orders/{number}`, `POST /account/orders/{number}/pay-again`

Les commandes du client connecté — celui pour qui elles ont été passées, ou qui les a revendiquées —, la plus récemment
passée d'abord, vingt par page. Un visiteur qui n'est pas client est envoyé se connecter par Symfony Security ; la
commande d'un autre client est refusée par le *voter* `phil_commerce_storefront.view_order`. La page d'une commande qui
doit encore quelque chose, sans paiement en cours, offre le formulaire qui la paie de nouveau :
`POST /account/orders/{number}/pay-again` crée un lien de paiement comme le fait la confirmation et envoie le client à
`/pay?token=…` ; une commande qui ne doit rien revient à sa page.
