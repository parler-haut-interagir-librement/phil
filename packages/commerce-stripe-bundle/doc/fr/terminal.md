<!-- phil-dev source-sha256=5c1bbdd1ab6d3385ea802aade6ed8cc91a17b4a48ea08d17c28d3c6ba139e588 -->
<!-- phil-dev source-sha256=0000 -->
# Stripe Terminal

`StripeTerminal` est le `PaymentTerminal` de phil/commerce-pos-bundle pour les lecteurs Stripe Terminal pilotés depuis
le serveur. La caisse interroge son serveur, le serveur interroge Stripe, et Stripe interroge le lecteur : la caisse
n'exécute aucun script de Stripe, ne détient aucune clé, et n'a besoin d'aucun jeton de connexion.

```yaml
phil_commerce_stripe:
    terminal:
        enabled: true
        payment_method_types: ['card_present', 'interac_present']
        webhook_secrets: ['%env(STRIPE_TERMINAL_WEBHOOK_SECRET)%']
```

Enregistrez chaque lecteur comme terminal de phil/commerce-pos-bundle, avec l'adaptateur `stripe` (`terminal.name`) et
l'identifiant du lecteur chez Stripe, `tmr_…`, comme appareil. Seul un lecteur piloté depuis le serveur — un lecteur
intelligent enregistré à un emplacement du compte — accepte des requêtes de cette façon.

## Présenter un prélèvement

`present()` fait deux requêtes :

1. `POST /v1/payment_intents` pour le montant du prélèvement, les types de carte présente configurés, une saisie
   automatique, et les métadonnées `phil_payment` (le paiement du prélèvement), `phil_order` et `phil_channel`
   (`terminal`), sous la clé d'idempotence `phil-terminal-<payment>` : présenter le même paiement de nouveau en moins de
   24 heures donne le même PaymentIntent ;
2. `POST /v1/terminal/readers/<reader>/process_payment_intent` : le lecteur affiche le montant et attend la carte.

Elle répond l'identifiant du PaymentIntent comme référence du processeur. Un lecteur occupé ou hors ligne fait refuser
la deuxième requête par Stripe, et `present()` lève `StripeRequestFailed` avec le code de Stripe, comme
`terminal_reader_busy`.

## Annuler

`cancel()` demande `POST /v1/terminal/readers/<reader>/cancel_action` : le lecteur cesse d'attendre la carte. Le
PaymentIntent demeure, de sorte que le paiement puisse être présenté de nouveau.

## Remboursements

`refund()` lit le PaymentIntent, refuse celui que la caisse n'a pas créé, puis crée un remboursement du montant sous la
clé d'idempotence qu'on lui donne, avec `phil_payment`, `phil_reference` et `phil_channel` dans ses métadonnées. Le
remboursement est enregistré lorsque sa notification arrive.

Stripe fait le remboursement d'un paiement Interac sur le lecteur lui-même, avec la carte présente ; l'adaptateur ne le
pilote pas : remboursez un tel paiement depuis le tableau de bord ou le lecteur, et sa notification est lue comme toute
autre.

## Notifications

Le point de terminaison des lecteurs ([webhooks.md](webhooks.md#les-points-de-terminaison-a-creer-chez-stripe)) lit les
PaymentIntents que la caisse a créés, ainsi que leurs remboursements et leurs litiges ; chaque notification nomme le
paiement par le `phil_payment` du PaymentIntent. `recognises()` répond pour une requête qui porte un en-tête
`Stripe-Signature`, et `read()` la vérifie ensuite. Un événement vérifié qui ne concerne aucun paiement d'une caisse —
un PaymentIntent en ligne, un remboursement de la boutique en ligne, un type hors du tableau — est lu comme ignoré, ce
que la route accuse.
