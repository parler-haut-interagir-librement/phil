<!-- phil-dev source-sha256=cd8a598f32287da8e528b8de06a7bbc033671d56147ec192626d4fc56dccf506 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Ports

Créez un alias du port vers votre propre service, ou nommez-le dans la configuration là où une option le permet.

| Port | Valeur par défaut | Implémentez-le pour |
|---|---|---|
| `Application\Contract\CustomerAccounts` | `UserIdentifierAccounts` : l'identifiant de l'utilisateur tient lieu de client, aucune fiche n'est créée | Associer vos utilisateurs à vos clients, et créer une fiche de client quand un acheteur en demande une (option `customer_accounts`). |
| `Application\Contract\CustomerGroups` | `NoCustomerGroups` : aucun groupe | Donner les groupes de clients de qui regarde, d'après son compte ou un lien d'invitation accepté pendant la visite, pour que les ventes réservées à un groupe s'ouvrent à ses membres. La commande est passée pour le groupe qu'elle porte : appelez aussi `OrderModifier::changeAudience()` sur le panier. |
| `Application\Contract\DeliveryOptionSource` | `LogisticsDeliveryOptions` avec `phil/commerce-logistics-bundle`, `NoDeliveryOptions` sinon | Offrir vos propres méthodes de livraison (option `delivery_options`) ; un processeur de commande de votre cru facture celle qui est choisie. Une méthode choisie que la source ne donne plus arrête la commande à l'étape de livraison, même quand la liste est vide : quand il ne reste rien à livrer, retirez-la par `OrderModifier::chooseDeliveryMethod($order, null)`. |
| `Application\Contract\OrderStock` | `LogisticsOrderStock` avec `phil/commerce-logistics-bundle`, aucun sinon | Réserver les unités d'une commande passée dans un stock tenu ailleurs : déclarez un service de ce nom. `lock()` s'exécute avant la dernière revue, `reserve()` après la passation, toutes deux dans sa transaction. |
| `Application\Contract\TaxZones` | `ConfiguredTaxZones`, d'après `tax_zones` | Trouver autrement la zone de taxation d'une adresse. |
| `Application\Contract\OrderNumbers` | `RandomOrderNumbers`, un préfixe et 80 bits aléatoires | Numéroter les commandes d'après votre propre séquence. |
| `Application\Contract\CustomerOrders` | `DoctrineCustomerOrders` | Lire les commandes d'un client ailleurs. |
| `Application\Contract\ClaimLinks` | `AccessLinksClaimLinks`, avec `claims.enabled` | Conserver ailleurs les liens de revendication ; `issue()` donne le premier lien d'une commande et `reissue()` un autre de la même revendication, par son identifiant, pour un courriel qui n'est pas parti ; `orderOf()` nomme la commande jusqu'à l'expiration du lien, même une fois utilisé. |
| `Application\Contract\ClaimLinkSender` | `MailerClaimLinkSender`, avec `claims.enabled` | Envoyer autrement le lien de revendication ; il s'exécute là où `SendClaimLink` est traité : envoyez-le tout de suite plutôt que de mettre l'adresse en file. |
| `Application\Contract\ClaimLinkRequests` | `ImmediateClaimLinkRequests`, ou `MessengerClaimLinkRequests` avec `claims.bus` | Confier la demande d'un lien de revendication à autre chose que la requête ou un bus de Messenger. |
| `Application\Contract\UnitOfWork` | `DoctrineUnitOfWork` | Valider autrement les étapes. |

Le paiement passe par les services `PaymentGateway` du noyau : la vitrine ne dépend d'aucun processeur de paiement.

## Gabarits

Chaque gabarit est `@PhilCommerceStorefront/…` ; remplacez-en un en écrivant un fichier de même chemin sous
`templates/bundles/PhilCommerceStorefrontBundle/`.

| Gabarit | Page |
|---|---|
| `layout.html.twig` | La page que toutes les autres étendent, sauf si `layout` nomme la vôtre. |
| `catalogue/index.html.twig` | La liste et ses filtres. |
| `product/show.html.twig` | La page d'un produit et son JSON-LD. |
| `cart/show.html.twig` | La page du panier, qui affiche le composant. |
| `components/Cart.html.twig` | Le composant `PhilStorefrontCart`. |
| `checkout/details.html.twig`, `checkout/delivery.html.twig`, `checkout/review.html.twig` | Les étapes du passage à la caisse. |
| `checkout/pay.html.twig` | Un paiement qui se poursuit dans la page : remplacez-le pour charger le script de votre processeur. |
| `checkout/complete.html.twig` | La confirmation. |
| `claim/show.html.twig` | La page qu'ouvre un lien de revendication. |
| `account/orders.html.twig`, `account/order.html.twig` | Les commandes du client. |
| `email/claim.txt.twig` | Le courriel de revendication. |
| `refused.html.twig` | Un formulaire refusé. |
| `_lines.html.twig`, `_totals.html.twig`, `_money.html.twig` | Les lignes, les totaux et un montant. |

Les textes se trouvent dans le domaine de traduction `phil_commerce_storefront`, en anglais et en français.

## La page de paiement

Quand le `PaymentGateway` du noyau répond par un paiement qui se poursuit dans la page — un `PaymentStart` avec un secret
client et sans page vers laquelle rediriger —, l'étape de passation affiche `checkout/pay.html.twig` au lieu de
rediriger vers la confirmation. La vitrine ne charge aucun script tiers : son propre gabarit dit seulement que le
paiement est en attente. Une application dont le processeur termine le paiement dans la page le remplace par
`templates/bundles/PhilCommerceStorefrontBundle/checkout/pay.html.twig`.

| Variable | Contenu |
|---|---|
| `order` | La `Order` du noyau qui vient d'être passée : son `number`, ses lignes et ses totaux. |
| `payment` | Le `PaymentStart` du noyau : `externalReference`, la référence du paiement chez le processeur, et `clientSecret`, que lit le script du processeur. |

```twig
{# templates/bundles/PhilCommerceStorefrontBundle/checkout/pay.html.twig #}
{% extends storefront_layout %}
{% trans_default_domain 'phil_commerce_storefront' %}
{% block title %}{{ 'storefront.checkout.title'|trans }}{% endblock %}
{% block storefront %}
<h1>{{ 'storefront.checkout.pay'|trans }}</h1>
<div {{ stimulus_controller('payment', {
    secret: payment.clientSecret,
    returnUrl: url('phil_commerce_storefront_checkout_complete'),
}) }}></div>
{% endblock %}
```

- Gardez la page privée : la vitrine l'envoie déjà avec `Cache-Control: no-store, private`, et le secret ne doit
  atteindre ni un cache partagé, ni un journal, ni une URL. Donnez-le au script par un attribut de données, comme
  ci-dessus, plutôt que dans une chaîne de requête.
- Chargez le script du processeur depuis un contrôleur Stimulus de l'application, et autorisez son origine dans la
  politique de sécurité du contenu (CSP) de la page.
- Renvoyez l'acheteur vers `phil_commerce_storefront_checkout_complete` une fois que le processeur a répondu ; la
  commande est payée quand la notification du processeur atteint sa passerelle, non quand la page le dit.
