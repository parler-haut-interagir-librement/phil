<!-- phil-dev source-sha256=8fca1a0817985316e24780f30a2f0f59df6300ddddd9df09ce2c7a92d8b1dbd6 -->
# Configuration

La configuration du module se trouve sous `phil_commerce_catalog`. Sans configuration, chaque produit est affiché sous
son propre nom, aucun flux n'est publié, et un produit sans maximum propre n'est pas vendu à un prix choisi.

```yaml
# config/packages/phil_commerce_catalog.yaml
phil_commerce_catalog:
    pay_what_you_want:
        default_maximum: 50000      # 500.00 in the product's currency
    rules:
        payment_methods:
            invoice: '{"version": 1, "condition": {"type": "fact.equals", "operands": {"fact": "customer_group", "value": "wholesale"}}}'
    struck_prices:
        minimum_days: 180
        window_days: 365
    quick_order:
        gtin_attributes: [gtin, isbn]
    redirects:
        product_path: '/products/{sku}'
    product_types:
        schema: product
    translations:
        locales:
            fr_CA: [fr]
            fr: [en]
            en: []
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `pay_what_you_want.default_maximum` | `null` | Le prix le plus haut qu'un acheteur peut choisir pour un produit sans maximum propre, en unités mineures de la devise du produit, 1 ou plus. Sans lui, un tel produit n'est pas vendu à un prix choisi — voyez [Règles de prix](price-rules.md). |
| `rules.payment_methods`, `rules.delivery_methods` | `{}` | La condition de `phil/rules` qui offre un mode de paiement ou de livraison, par le code du mode ; un mode sans condition est toujours offert — voyez [Règles de vente](sale-rules.md) |
| `struck_prices.minimum_days` | `180` | Combien de temps la boutique a demandé un prix de référence, au moins, dans la fenêtre, pour qu'une page le barre ; 1 ou plus — voyez [Prix barrés](struck-prices.md) |
| `struck_prices.window_days` | `365` | Combien de jours avant le prix montré comptent pour les jours minimaux ; `minimum_days` ou plus. Les défauts suivent le Bureau de la concurrence : six mois dans les douze qui précèdent |
| `quick_order.gtin_attributes` | `[gtin]` | Les attributs d'un produit qui contiennent son GTIN, UPC, EAN ou ISBN, lus par l'index des GTIN de `phil/commerce-quick-order-bundle` quand il est enregistré ; un au moins. Lancez `phil:commerce-catalog:rebuild-gtin-index` après les avoir changés — voyez [Produits](products.md#trouver-un-produit-par-son-code-barres) |
| `redirects.product_path` | `null` | Le chemin de la page d'un produit, `{sku}` tenant lieu de son *SKU*, commençant par `/` : les anciennes pages des produits retirés pour de bon renvoient vers leur successeur, ou répondent `410 Gone`, par `phil/redirects-bundle`, qui doit alors être enregistré ; listez `WithdrawnProductRedirects` dans ses `providers` — voyez [Ventes réservées et produits retirés](reserved-sales.md#un-produit-retiré-pour-de-bon) |
| `product_types.schema` | `product` | Le schéma de `phil/custom-fields-bundle` dont les trousses sont les types de produit, quand ce bundle est enregistré ; pas vide — voyez [Variantes et produits composés](variants-and-composites.md#types-de-produit) |
| `translations.locales` | `{}` | Les locales dans lesquelles les noms des produits sont affichés, chacune avec les locales essayées après elle. Une locale que `phil/locale-dimensions` ne sait pas lire fait échouer la construction du conteneur. |

Quand des locales sont déclarées, `ProductTexts` lit chaque nom dans la locale de la requête — celle du traducteur,
lue à chaque appel, si bien qu'un *worker* sert chaque requête dans la sienne —, et une ligne de commande prend le nom
dans cette locale comme description. Une locale non déclarée, ou une traduction dont le nom n'est pas encore écrit,
retombe sur le nom propre du produit. Voyez [Noms et classement](names-and-classification.md).

## `product_feeds`

Les flux que `phil/product-feeds` écrit à partir du catalogue, par nom ; en déclarer un sans que la bibliothèque soit
installée fait échouer la construction du conteneur. Voyez [Flux de produits](product-feeds.md).

```yaml
phil_commerce_catalog:
    product_feeds:
        google:
            path: '%kernel.project_dir%/public/feeds/google.xml'
            title: 'The Dice Shop'
            link: 'https://shop.example/'
            description: 'Dice, games and accessories.'
            product_link: 'https://shop.example/products/{sku}'
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `path` | obligatoire | L'endroit où le fichier est écrit, dans un répertoire existant et accessible en écriture : un que sert le serveur Web, ou tout autre que sert la route de `config/routes.php` |
| `format` | `xml` | `xml`, RSS 2.0 avec l'espace de noms `g:`, ou `tsv` |
| `title`, `link`, `description` | obligatoires | Le nom, l'adresse et la description de la boutique, écrits dans le canal RSS ; le lien est vérifié par `phil/url` à la construction du conteneur |
| `channel` | `null` | Le canal dont la sélection est publiée et dont les grilles de prix donnent les prix soldés ; `null` publie ce que vendent tous les canaux |
| `locale` | `null` | La locale des noms, le long de la chaîne de `translations.locales` ; le nom propre de chaque produit sinon |
| `product_link` | obligatoire | L'adresse de la page d'un produit ; elle nomme `{sku}`, `{family}` ou les deux, sinon la construction du conteneur échoue |
| `image_link` | `null` | L'adresse de l'image d'un produit, construite de la même façon ; un attribut `image` qui contient une adresse l'emporte |
| `attributes` | `{}` | L'attribut, ou l'axe de variante, qu'un champ lit quand ce n'est pas son propre nom : `description`, `image`, `brand`, `gtin`, `mpn`, `condition`, `availability`, `color`, `size`, `material`, `pattern`, `product_type` ; un autre champ fait échouer la construction du conteneur |
| `allow_localhost` | `false` | Si les adresses peuvent être sur `localhost` ou sous `.localhost`, en développement et dans les tests |
| `max_age` | `3600` | La durée, en secondes, pendant laquelle un cache garde le fichier que sert la route de `config/routes.php` ; zéro ou plus |
