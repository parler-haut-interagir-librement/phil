<!-- phil-dev source-sha256=81cc10ba13461f1cdf0920a035ee031a25dcc7931b69e10743ca754e46c265d5 -->
# Référence

Chaque type public du paquet, avec son rôle. Les espaces de noms se trouvent sous `Phil\CommerceStorefrontBundle`.

## Domaine

| Type | Rôle |
|---|---|
| `Domain\Model\Cart` | Le panier d'un navigateur : le SHA-256 de son jeton, le numéro de sa commande, son canal, ses moments. Table `phil_storefront_cart`. |
| `Domain\Model\Checkout` | Ce qu'un acheteur a donné au passage à la caisse, à côté de la commande : adresses, demande de compte, clé d'idempotence, passation, revendication et son lien, oubli. Table `phil_storefront_checkout`. |
| `Domain\Repository\CartRepository`, `Domain\Repository\CheckoutRepository` | Leurs contrats de persistance. |
| `Domain\ValueObject\ShippingAddress` | Une adresse de livraison, nettoyée et bornée, avec sa subdivision (`CA-QC`). |
| `Domain\ValueObject\EmailAddress` | Une adresse courriel, de 254 caractères au plus. |
| `Domain\ValueObject\CatalogueFilter` | Les filtres de la liste, lus d'une chaîne de requête et écrits dans une chaîne de requête. |
| `Domain\ValueObject\DeliveryOption` | Une méthode de livraison offerte au passage à la caisse et son coût. |
| `Domain\Exception\ReviewOutdated` | La commande n'est pas celle que l'acheteur a relue : rien n'est passé. |
| `Domain\Exception\StorefrontRefused` | Une étape refusée, par une règle qui ne nomme aucune valeur. |

## Application

| Type | Rôle |
|---|---|
| `Application\Catalogue`, `Application\CataloguePage` | La liste d'un canal, page par page, filtrée. |
| `Application\ProductDetails`, `Application\ProductView`, `Application\VariantView` | La page d'un produit. |
| `Application\DisplayPrices` | Le prix unitaire qu'une page affiche, d'après les résolveurs du noyau, et la plus petite quantité pour laquelle il est demandé. |
| `Application\Carts`, `Application\ActiveCart` | Les paniers : ouvrir, trouver, ajouter, changer, retirer. |
| `Application\CheckoutFlow`, `Application\Placement` | Le passage à la caisse : coordonnées, livraison et s'il en reste une à choisir, modes que le noyau accepte en ce moment, nouveaux prix acceptés, passation et paiement. |
| `Application\PaymentRetries` | Payer de nouveau une commande dont le paiement a échoué ou a été abandonné, par les liens de paiement du noyau. |
| `Application\ReviewFingerprint` | Le SHA-256 de ce que la révision montre d'une commande. |
| `Application\GuestClaims`, `Application\ClaimLink` | La revendication de la commande d'un invité, et un de ses liens avec son identifiant. |
| `Application\Message\SendClaimLink`, `Application\Handler\SendClaimLinkHandler` | La demande d'un lien de revendication, qui ne porte que le numéro de la commande et la locale, et son gestionnaire, qui lit la commande et envoie le lien. |
| `Application\ImmediateClaimLinkRequests` | Envoie le lien de revendication pendant la requête, quand `claims.bus` est `null`. |
| `Application\CustomerOrderList` | Les commandes d'un client, et qui peut en voir une. |
| `Application\CartSweeper`, `Application\GuestDetailsRetention` | L'entretien quotidien. |
| `Application\RandomOrderNumbers`, `Application\UserIdentifierAccounts`, `Application\ConfiguredTaxZones`, `Application\NoCustomerGroups`, `Application\NoDeliveryOptions` | Les valeurs par défaut des ports. |
| `Application\Contract\*` | Les ports, énumérés dans [Points d'extension](extension-points.md). |

## Infrastructure

| Type | Rôle |
|---|---|
| `Infrastructure\Http\CatalogueController`, `CartController`, `CheckoutController`, `PaymentRetryController`, `ClaimController`, `AccountController` | Les pages. |
| `Infrastructure\Http\CartCookie` | Le témoin de connexion du panier. |
| `Infrastructure\Http\StorefrontGuard` | La vérification CSRF sans état, jeton `phil_commerce_storefront`. |
| `Infrastructure\Http\StorefrontContext` | Le canal, le client et l'acheteur d'une requête. |
| `Infrastructure\Http\Pages` | Affiche les gabarits et les redirections. |
| `Infrastructure\Http\PrivatePages` | Les en-têtes des pages privées. |
| `Infrastructure\Twig\Components\CartComponent` | Le Live Component `PhilStorefrontCart`. |
| `Infrastructure\Security\OrderVoter` | L'attribut `phil_commerce_storefront.view_order`. |
| `Infrastructure\Doctrine\DoctrineCartRepository`, `DoctrineCheckoutRepository`, `DoctrineCustomerOrders`, `DoctrineUnitOfWork` | Les adaptateurs Doctrine. |
| `Infrastructure\Doctrine\BinaryKeysListener` | La collation binaire des numéros de commande et des clients sur MySQL et MariaDB. |
| `Infrastructure\AccessLinks\AccessLinksClaimLinks` | Les liens de revendication sur `phil/access-links`, campagne `phil_storefront_claim`. |
| `Infrastructure\Mailer\MailerClaimLinkSender` | Le courriel de revendication, par les transports de Symfony Mailer. |
| `Infrastructure\Messenger\MessengerClaimLinkRequests` | Envoie `SendClaimLink` au bus que nomme `claims.bus`. |
| `Infrastructure\Logistics\LogisticsDeliveryOptions` | Les méthodes de livraison de `phil/commerce-logistics-bundle`. |
| `Infrastructure\Logistics\LogisticsOrderStock` | Le stock de `phil/commerce-logistics-bundle`, réservé quand une commande est passée. |
| `Infrastructure\Console\SweepCartsCommand` | `phil:storefront:sweep`. |
| `PhilCommerceStorefrontBundle` | Le bundle : sa configuration `phil_commerce_storefront` et ses services. |

## Routes

| Route | Chemin | Méthodes |
|---|---|---|
| `phil_commerce_storefront_catalogue` | `/` | GET |
| `phil_commerce_storefront_product` | `/products/{sku}` | GET |
| `phil_commerce_storefront_cart` | `/cart` | GET |
| `phil_commerce_storefront_cart_add` | `/cart/add` | POST |
| `phil_commerce_storefront_cart_update` | `/cart/update` | POST |
| `phil_commerce_storefront_checkout` | `/checkout` | GET, POST |
| `phil_commerce_storefront_checkout_delivery` | `/checkout/delivery` | GET, POST |
| `phil_commerce_storefront_checkout_review` | `/checkout/review` | GET |
| `phil_commerce_storefront_checkout_place` | `/checkout/place` | POST |
| `phil_commerce_storefront_checkout_complete` | `/checkout/complete` | GET |
| `phil_commerce_storefront_checkout_claim` | `/checkout/claim` | POST |
| `phil_commerce_storefront_checkout_acknowledge` | `/checkout/acknowledge` | POST |
| `phil_commerce_storefront_checkout_pay_again` | `/checkout/pay-again` | POST |
| `phil_commerce_storefront_pay_again` | `/pay?token=…` | GET, POST |
| `phil_commerce_storefront_claim` | `/claim` | GET, POST |
| `phil_commerce_storefront_account_orders` | `/account/orders` | GET |
| `phil_commerce_storefront_account_order` | `/account/orders/{number}` | GET |
| `phil_commerce_storefront_account_order_pay_again` | `/account/orders/{number}/pay-again` | POST |
