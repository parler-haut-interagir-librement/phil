# Configuration

The bundle's configuration lives under `phil_commerce_storefront`:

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

| Option | Default | What it does |
|---|---|---|
| `channel` | `null` | The code of the channel the storefront sells through; the open channel answering on the request's host when null. |
| `payment_methods` | `[]` | The methods a buyer chooses among at checkout, each answered by a `PaymentGateway` of the core or paid offline; a method the core does not accept now is left out. |
| `page_size` | `24` | The products of a page of the list, 1 to 60. |
| `max_quantity` | `99` | The most units of one line of a cart. |
| `categories` | `{}` | The categories offered as a filter: the key of the catalogue's `ProductClassification` → its label, a translation key or a text. Without a classification, the filter is ignored. |
| `layout` | `@PhilCommerceStorefront/layout.html.twig` | The template the pages extend; it defines the blocks `title` and `storefront`. |
| `order_number_prefix` | `W-` | The prefix of the random numbers of new carts' orders. |
| `cookie.name` | `phil_cart` | The name of the cart's cookie. |
| `cookie.secure` | `true` | Whether the cookie is sent over HTTPS only; turn it off for a local server without TLS only. |
| `cart_idle_days` | `30` | How long a cart nobody touched, and never taken to checkout, is kept; also the cookie's lifetime. |
| `guest_retention_days` | `365` | How long after the placement the email and shipping addresses given at checkout are kept. |
| `tax_zones` | `{}` | The tax zone of a shipping address: `CA-QC` (country and region) first, then `CA` (country); an address the map does not name keeps the channel's zone. The keys are kept as written. |
| `customer_accounts` | `null` | The `CustomerAccounts` service; the user identifier as the customer, and no record made, when null. |
| `delivery_options` | `null` | The `DeliveryOptionSource` service; `phil/commerce-logistics-bundle`'s delivery methods when it is installed, none otherwise. |
| `login_route` | `null` | The route a claim link's page offers to a visitor who has to sign in. |
| `claims.enabled` | `false` | Offers guests the claim of their order afterwards; needs `phil/access-links` and Symfony Mailer. |
| `claims.page_url` | `null` | The absolute address of the route `phil_commerce_storefront_claim`, which the links point to. |
| `claims.key` | `null` | The secret key the tokens are hashed with, 32 bytes or more. |
| `claims.from` | `null` | The address the links are sent from. |
| `claims.connection` | `default` | The Doctrine connection of the tables of `phil/access-links`. |
| `claims.valid_days` | `7` | How long a link opens, 1 to 90 days. |
| `claims.bus` | `null` | The Messenger bus a `SendClaimLink` message goes to, so that a worker sends the link; the link is sent during the request when null. The message holds the order's number and the locale only; route it to the transport of your choice. |

The bundle also adds `phil_commerce_storefront` to FrameworkBundle's stateless CSRF token identifiers, maps its
entities for Doctrine, and gives AssetMapper its stylesheet.
