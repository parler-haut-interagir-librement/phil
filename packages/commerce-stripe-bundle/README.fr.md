<!-- phil-dev source-sha256=29a6ee7e3f6f7618003ed3fabfbdceb02312781aa3a011c307d71a3b2ba8f06a -->
# phil/commerce-stripe-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/commerce-stripe-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/commerce-stripe-bundle)

**Acceptez les paiements par carte en ligne et sur les lecteurs Stripe Terminal, avec des webhooks vérifiés :
l'adaptateur Stripe de phil/commerce-bundle et de phil/commerce-pos-bundle.**

phil/commerce-stripe-bundle est un bundle Symfony qui parle à Stripe pour les deux ports de paiement des paquets de commerce
de PHIL :

- **en ligne**, le `PaymentGateway` de phil/commerce-bundle : un PaymentIntent que la page confirme avec le Payment
  Element de Stripe, ou une page Checkout hébergée, toujours pour le montant du paiement lui-même — jamais un montant
  tiré de la requête —, un paiement autorisé d'abord et capturé plus tard en partie ou en entier, le reste libéré,
  une carte enregistrée une fois et prélevée plus tard sans l'acheteur, des remboursements sous la clé d'idempotence que donne le bundle, et les webhooks de Stripe vérifiés puis lus ;
- **à la caisse**, le `PaymentTerminal` de phil/commerce-pos-bundle : des lecteurs Stripe Terminal pilotés depuis le
  serveur, de sorte que la caisse n'exécute aucun script de Stripe et ne détient jamais de clé ; un prélèvement
  présenté, retiré, remboursé, et les webhooks lus.

Chaque requête va à l'API REST de Stripe par phil/safe-http, à une version d'API épinglée, avec la clé secrète lue dans
la configuration et jamais journalisée. Chaque webhook est vérifié avant d'être lu : le HMAC-SHA256 de
`Stripe-Signature`, comparé en temps constant, avec un ou deux secrets de signature pendant qu'un secret est renouvelé,
dans une tolérance de temps ; seuls les événements dont l'adaptateur a besoin sont ensuite lus, et tout autre est
accusé comme ignoré.

## État

| Partie | État |
|---|---|
| `StripePaymentGateway` : PaymentIntent ou Checkout Session, capture plus tard, prélèvement sans l'acheteur, remboursements, webhooks, capacités déclarées | Implémenté et testé |
| `StripeSavedMethods` : une carte enregistrée par un SetupIntent pour les prélèvements hors session | Implémenté et testé |
| `StripeTerminal` : lecteurs Stripe Terminal pilotés depuis le serveur, remboursements, webhooks | Implémenté et testé |
| `StripeApi`, `WebhookSignature`, `StripeNotifications` : l'API REST par phil/safe-http, la signature, les événements | Implémenté, testé et soumis au fuzzing |
| Configuration et recette Flex | Implémenté et testé |
| Remboursements des paiements Interac pris sur un lecteur, que Stripe fait sur le lecteur lui-même | Non écrit : voir [Stripe Terminal](doc/fr/terminal.md) |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les clés, le bundle, les routes des webhooks. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Paiements en ligne](doc/fr/online.md) | PaymentIntent ou Checkout, les modes de paiement, capturer plus tard, prélever une carte enregistrée sans l'acheteur, ce que déclare la passerelle, les montants, les remboursements. |
| [Webhooks](doc/fr/webhooks.md) | Les points de terminaison à créer chez Stripe, les événements lus, ce que fait chacun. |
| [Stripe Terminal](doc/fr/terminal.md) | Des lecteurs pilotés depuis le serveur : présenter, annuler, rembourser. |
| [Sécurité](doc/fr/security.md) | Clés, signatures, rejeux, montants, journaux. |
| [Points d'extension](doc/fr/extension-points.md) | Les services qu'une application remplace ou décore. |
| [Tests](doc/fr/testing.md) | Les tests, le Stripe local, la cible de fuzzing et le test contre le mode test de Stripe. |
| [Référence](doc/fr/reference.md) | Chaque type public et chaque service. |

## Démarrage rapide

```sh
composer require phil/commerce-stripe-bundle
php bin/console secrets:set STRIPE_SECRET_KEY
php bin/console secrets:set STRIPE_WEBHOOK_SECRET
```

```yaml
# config/packages/phil_commerce_stripe.yaml
phil_commerce_stripe:
    secret_key: '%env(STRIPE_SECRET_KEY)%'
    online:
        webhook_secrets: ['%env(STRIPE_WEBHOOK_SECRET)%']
```

Un paiement du mode `card` est alors remis à Stripe, et les notifications de Stripe parviennent à la route de webhook
de phil/commerce-bundle pour ce mode.

## Prérequis

PHP 8.5 ou une version plus récente, Symfony 8.2, phil/commerce-bundle 0.5, et phil/commerce-pos-bundle 0.1 pour les
lecteurs.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
