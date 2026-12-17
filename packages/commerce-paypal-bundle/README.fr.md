<!-- phil-dev source-sha256=1073545bcc11eb099e44c4df3638a9a711632e253d51133317521f85e62b15a4 -->
# phil/commerce-paypal-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-paypal-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-paypal-bundle)

**Encaisser par PayPal en ligne, capturé tout de suite ou plus tard, remboursé, avec des webhooks que PayPal vérifie :
l'adaptateur PayPal de phil/commerce-bundle.**

phil/commerce-paypal-bundle est un bundle Symfony qui parle à PayPal pour le port `PaymentGateway` de
phil/commerce-bundle, le second processeur des paquets de commerce PHIL après Stripe :

- une commande de l'API Orders v2 de PayPal pour le montant du paiement lui-même — jamais un montant tiré de la
  requête —, que l'acheteur approuve sur les pages de PayPal ;
- la commande approuvée complétée par son webhook, ou plus tôt par la page de retour : capturée tout de suite, ou
  seulement autorisée et capturée plus tard, en partie ou en entier, le reste libéré ;
- des remboursements, entiers ou partiels, sous la clé d'idempotence que donne phil/commerce-bundle ;
- les webhooks de PayPal vérifiés par PayPal lui-même avant d'être lus, et seuls les événements dont l'adaptateur a
  besoin lus ; tout autre est accusé comme ignoré.

Chaque requête va à l'API REST de PayPal par phil/safe-http, avec un jeton OAuth 2.0 tiré des identifiants de l'app
REST, qu'aucun journal, exception ni réponse ne nomme.

## État

| Partie | État |
|---|---|
| `PayPalPaymentGateway` : commandes, complétion, capture plus tard, remboursements, webhooks, capacités déclarées | Écrit et testé |
| `PayPalApi`, `WebhookVerification`, `PayPalNotifications` : l'API REST par phil/safe-http, la vérification, les événements | Écrit, testé et fuzzé |
| Configuration et recette Flex | Écrite et testée |
| Litiges, lus comme ignorés ; le coffre de PayPal, pour un prélèvement sans l'acheteur | Pas écrit : voir [Webhooks](doc/fr/webhooks.md) |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, l'app REST, le bundle, la route des webhooks. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Paiements en ligne](doc/fr/online.md) | La commande, sa complétion, la capture plus tard, ce que la passerelle déclare, les montants, les remboursements. |
| [Webhooks](doc/fr/webhooks.md) | Le webhook à créer chez PayPal, les événements lus, ce que fait chacun. |
| [Sécurité](doc/fr/security.md) | Identifiants, vérification, rejeux, montants, journaux. |
| [Points d'extension](doc/fr/extension-points.md) | Les services qu'une application remplace ou décore. |
| [Tests](doc/fr/testing.md) | Les tests, le PayPal local, la cible de fuzz et le test au bac à sable de PayPal. |
| [Référence](doc/fr/reference.md) | Chaque type et service public. |

## Démarrage rapide

```sh
composer require phil/commerce-paypal-bundle
php bin/console secrets:set PAYPAL_CLIENT_ID
php bin/console secrets:set PAYPAL_CLIENT_SECRET
php bin/console secrets:set PAYPAL_WEBHOOK_ID
```

```yaml
# config/packages/phil_commerce_paypal.yaml
phil_commerce_paypal:
    client_id: '%env(PAYPAL_CLIENT_ID)%'
    client_secret: '%env(PAYPAL_CLIENT_SECRET)%'
    webhook_id: '%env(PAYPAL_WEBHOOK_ID)%'
    return_url: 'https://shop.example/orders/{order}/paid'
    cancel_url: 'https://shop.example/orders/{order}'
```

Un paiement de la méthode `paypal` est alors confié au bac à sable de PayPal, et les notifications de PayPal arrivent
à la route de webhook de phil/commerce-bundle pour cette méthode. `environment: live` prend de l'argent réel.

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2, phil/commerce-bundle 0.5.7.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, faisant affaire sous Le Gnome Archiviste ; un projet Parler Haut Interagir Librement. Voir [LICENSE](LICENSE).
