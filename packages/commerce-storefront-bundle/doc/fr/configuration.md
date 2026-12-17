<!-- phil-dev source-sha256=a86fcc3bde9033258ebbb03d13540cde9fdbbb97b9e927e0c0e361d123bb01c2 -->
<!-- phil-dev source-sha256=x -->
# Configuration

La configuration du bundle se trouve sous `phil_commerce_storefront` :

```yaml
# config/packages/phil_commerce_storefront.yaml
phil_commerce_storefront:
    channel: null
    payment_methods: [card, interac]
    page_size: 24
    max_quantity: 99
    categories: { dice: 'Dice', books: 'Books' }
    layout: 'shop/storefront.html.twig'
    order_number_prefix: 'W-'
    cookie: { name: phil_cart, secure: true }
    cart_idle_days: 30
    guest_retention_days: 365
    tax_zones: { CA-QC: QC, CA-ON: ON, CA: CA }
    customer_accounts: App\Shop\Accounts
    delivery_options: null
    login_route: app_login
    claims:
        enabled: true
        page_url: 'https://shop.example/shop/claim'
        key: '%env(STOREFRONT_CLAIM_KEY)%'
        from: 'shop@example.com'
        connection: default
        valid_days: 7
        bus: messenger.bus.default
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `channel` | `null` | Le code du canal par lequel la vitrine vend ; si `null`, le canal ouvert qui répond sur l'hôte de la requête. |
| `payment_methods` | `[]` | Les méthodes parmi lesquelles l'acheteur choisit au passage à la caisse, chacune servie par un `PaymentGateway` du noyau ou payée hors ligne ; une méthode que le noyau n'accepte pas en ce moment est écartée. |
| `page_size` | `24` | Les produits d'une page de la liste, de 1 à 60. |
| `max_quantity` | `99` | Le plus grand nombre d'unités d'une ligne de panier. |
| `categories` | `{}` | Les catégories offertes comme filtre : la clé du `ProductClassification` du catalogue → son libellé, une clé de traduction ou un texte. Sans classification, le filtre est ignoré. |
| `layout` | `@PhilCommerceStorefront/layout.html.twig` | Le gabarit que les pages étendent ; il définit les blocs `title` et `storefront`. |
| `order_number_prefix` | `W-` | Le préfixe des numéros aléatoires des commandes des nouveaux paniers. |
| `cookie.name` | `phil_cart` | Le nom du témoin de connexion du panier. |
| `cookie.secure` | `true` | Si le témoin n'est envoyé qu'en HTTPS ; ne le désactivez que pour un serveur local sans TLS. |
| `cart_idle_days` | `30` | Combien de temps un panier que personne n'a touché, et jamais amené au passage à la caisse, est conservé ; c'est aussi la durée de vie du témoin. |
| `guest_retention_days` | `365` | Combien de temps après la passation le courriel et les adresses de livraison donnés au passage à la caisse sont conservés. |
| `tax_zones` | `{}` | La zone de taxation d'une adresse de livraison : `CA-QC` (pays et région) d'abord, puis `CA` (pays) ; une adresse que la table ne nomme pas garde la zone du canal. Les clés sont conservées telles qu'écrites. |
| `customer_accounts` | `null` | Le service `CustomerAccounts` ; si `null`, l'identifiant de l'utilisateur tient lieu de client, et aucune fiche n'est créée. |
| `delivery_options` | `null` | Le service `DeliveryOptionSource` ; les méthodes de livraison de `phil/commerce-logistics-bundle` quand il est installé, aucune sinon. |
| `login_route` | `null` | La route que la page d'un lien de revendication propose à un visiteur qui doit se connecter. |
| `claims.enabled` | `false` | Offre aux invités de revendiquer leur commande ensuite ; exige `phil/access-links` et Symfony Mailer. |
| `claims.page_url` | `null` | L'adresse absolue de la route `phil_commerce_storefront_claim`, vers laquelle les liens mènent. |
| `claims.key` | `null` | La clé secrète dont on calcule l'empreinte des jetons, de 32 octets ou plus. |
| `claims.from` | `null` | L'adresse d'où les liens sont envoyés. |
| `claims.connection` | `default` | La connexion Doctrine des tables de `phil/access-links`. |
| `claims.valid_days` | `7` | Combien de temps un lien s'ouvre, de 1 à 90 jours. |
| `claims.bus` | `null` | Le bus de Messenger auquel va un message `SendClaimLink`, pour qu'un *worker* envoie le lien ; si `null`, le lien est envoyé pendant la requête. Le message ne porte que le numéro de la commande et la locale ; acheminez-le vers le transport de votre choix. |

Le bundle ajoute aussi `phil_commerce_storefront` aux identifiants de jeton CSRF sans état de FrameworkBundle, mappe
ses entités pour Doctrine et donne à AssetMapper sa feuille de style.
