<!-- phil-dev source-sha256=9fd740162e21c2950660da579c7b94d4feb266c613d251007d9bbb2c663fb344 -->
# Paiements en ligne

`PayPalPaymentGateway` est le `PaymentGateway` de phil/commerce-bundle pour les paiements que l'acheteur fait sur les
pages de PayPal elles-mêmes. Il répond aux méthodes de `methods`, `paypal` par défaut.

## La commande

`Payments::start()` confie le paiement à la passerelle, qui crée une commande de l'API Orders v2 de PayPal :

- pour le montant du paiement lui-même, que phil/commerce-bundle a calculé d'après la commande ;
- avec l'identifiant du paiement pour `reference_id` et `custom_id`, et la description de `description` ;
- avec les pages de retour et d'abandon de la configuration, `PAY_NOW` pour les mots du bouton, et aucune adresse de
  livraison demandée à l'acheteur, puisque la boutique recueille la sienne ;
- sous l'identifiant de requête `phil-payment-<id du paiement>` : un double clic ou un nouvel essai après un délai
  dépassé donne la même commande.

Le paiement est alors nommé par l'identifiant de la commande, et l'acheteur est envoyé à l'adresse que donne
`PaymentStart::$redirectUrl`, une page de `paypal.com`.

## Compléter la commande

Une commande que l'acheteur a approuvée ne déplace aucun argent tant que la boutique ne la complète pas. La passerelle
la complète :

- quand PayPal envoie `CHECKOUT.ORDER.APPROVED` au webhook, qui se lit alors comme en cours ;
- ou plus tôt, quand la page de retour appelle `PayPalPaymentGateway::complete($payment)`, qui répond `false` quand
  PayPal refuse — le financement de l'acheteur décliné.

Les deux envoient l'identifiant de requête `phil-complete-<id de la commande>`, et une commande que PayPal dit déjà
capturée ou autorisée compte comme complétée : la commande est complétée une seule fois. Une approbation que PayPal
refuse de compléter se lit comme échouée, et l'acheteur peut commencer un nouveau paiement.

## Capturer plus tard

Avec `manual_capture: true`, la commande est seulement autorisée. `Payments::capture()` demande alors à la passerelle
de capturer une partie ou le tout de l'autorisation, comme capture finale : PayPal libère le reste à l'acheteur.
L'identifiant de requête `phil-capture-<id du paiement>` fait qu'une capture demandée deux fois ne prend l'argent
qu'une fois.

PayPal honore une autorisation pendant trois jours, et la laisse capturer pendant 29 : capturez avant.

## Remboursements

`Payments::refund()` demande à la passerelle de rembourser une partie ou le tout du paiement : elle rembourse la
capture de la commande, sous la clé que donne phil/commerce-bundle, et écrit `phil-order-<id de la commande>` dans le
`custom_id` du remboursement, que son webhook relit. Le remboursement est enregistré quand `PAYMENT.CAPTURE.REFUNDED`
dit qu'il est complété.

## Ce que la passerelle déclare

`capabilities()` déclare les remboursements, entiers ou partiels, toujours ; une capture plus tard, entière ou
partielle, avec `manual_capture`. Elle ne déclare pas de prélèvement sans l'acheteur : le coffre de PayPal n'est pas
écrit.

## Les montants

Les montants sont écrits comme PayPal les écrit, un code de devise et une valeur décimale. Les devises sont celles de
l'API REST de PayPal, sauf le forint hongrois et le nouveau dollar de Taïwan, que PayPal prend sans décimales là où
ISO 4217 en compte deux : ils sont refusés plutôt qu'arrondis.
