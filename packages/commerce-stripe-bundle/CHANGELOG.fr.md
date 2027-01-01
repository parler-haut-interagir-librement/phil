<!-- phil-dev source-sha256=57cb14b170c2974729ecc193f4f97810f284860b7bfd051a15bc4b904c2fccd9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-stripe-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.3-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.
- Accepte `phil/commerce-pos-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

## 0.4.2-alpha - 2026-12-29

### Sécurité

- Un prélèvement sans l'acheteur dont la réponse s'est perdue ne débite plus la carte deux fois quand il est relancé :
  la passerelle le cherche d'abord parmi les PaymentIntent du client, et sa notification trouve le paiement par ses
  métadonnées. Remplacez vos appels à `Payments::chargeOffSession()` par `OffSessionCharges::charge()` de
  `phil/commerce-bundle`. Voir [Prélever un moyen enregistré](doc/fr/online.md).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-pos-bundle` avant la 0.6 : sur MySQL et MariaDB, le NIP de `Ann` ouvrait la caisse à `ann`.
  Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Un prélèvement que Stripe refuse sans créer de PaymentIntent, ou une référence qui n'est pas de Stripe, lève
  `ChargeRefused`, qui fait échouer le paiement, au lieu de `StripeRequestFailed` ou d'`InvalidArgumentException`.
- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.
- La documentation dit que le bundle prend un seul compte Stripe par application, et ne montre plus comment enregistrer
  les lecteurs d'un deuxième compte.

## 0.4.1-alpha - 2026-12-26

### Modifié

- La documentation ne dit plus qu'un prélèvement sans l'acheteur se redemande sans risque après `StripeUnreachable` : un
  second appel de `Payments::chargeOffSession()` crée un autre paiement, sous une autre clé d'idempotence, et la carte
  peut être débitée deux fois. Elle dit quoi chercher d'abord dans Stripe. Un remboursement ou une capture garde sa clé.
- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.4.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.
- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.4, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.3.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/commerce-pos-bundle` 0.3, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-15

Elle demande phil/commerce-bundle 0.5.7, pour `OffSessionGateway` et
`DeclaresCapabilities`.

### Ajouté

- Prélever une carte enregistrée sans l'acheteur (v2-038) : `StripePaymentGateway`, maintenant une
  `OffSessionGateway`, crée et confirme un PaymentIntent avec `off_session`, le client et le moyen de paiement
  enregistrés, et la métadonnée `phil_off_session`, sous la clé d'idempotence `phil-payment-<id du paiement>` ; avec
  `online.manual_capture`, il ne fait qu'autoriser. Un prélèvement que Stripe refuse avec un PaymentIntent — une carte
  refusée, une authentification exigée — le nomme encore, et son `payment_intent.payment_failed` est lu comme un
  échec ; l'essai raté d'un acheteur reste ignoré. Pas avec un Checkout hébergé.
- `StripeSavedMethods`, un service de la passerelle en ligne : `customer()` crée une fois le client Stripe d'une
  référence opaque de l'application ; `setUp()` crée un SetupIntent pour l'usage hors session et répond son secret
  client ; `saved()` lit un SetupIntent réussi comme un `SavedPaymentMethod`.
- Capacités déclarées : `StripePaymentGateway` implémente `DeclaresCapabilities` — les remboursements, entiers ou
  partiels, toujours ; une capture plus tard, entière ou partielle, avec `online.manual_capture` ; un prélèvement sans
  l'acheteur sans Checkout hébergé.
- `StripeRequestFailed::$paymentIntent`, le PaymentIntent d'une requête refusée, lu dans l'erreur de Stripe.
- Le test contre le mode test de Stripe enregistre `pm_card_visa` par un SetupIntent et le prélève hors session.

### Modifié

- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.
- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Accepte `phil/money` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.1.

### Sécurité

- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées. Un hôte sans adresse échoue maintenant comme injoignable plutôt que refusé.
- Exige `phil/commerce-bundle` 0.5.7-alpha, publiée en même temps que cette version, qui exige la version de sécurité de
  `phil/safe-http` ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-11

Elle demande phil/commerce-bundle 0.5.6, pour `CapturingGateway`.

### Ajouté

- Capturer plus tard, VA10 : avec `online.manual_capture`, le PaymentIntent est créé avec `capture_method=manual` et ne
  fait qu'autoriser ; `StripePaymentGateway`, désormais une `CapturingGateway`, en capture une partie ou la totalité
  par `POST /v1/payment_intents/<id>/capture` et `amount_to_capture`, sous la clé d'idempotence `phil-capture-<payment
  id>`, et Stripe libère le reste. Une capture manuelle avec une page Checkout hébergée est refusée à la construction
  du conteneur.
- `payment_intent.succeeded` est lu avec son `amount_received`, comme le montant capturé, pour qu'une capture de moins
  complète le paiement pour ce que Stripe a reçu.
- Le test contre le mode test de Stripe autorise un PaymentIntent avec la carte de test `pm_card_visa`, en capture une
  partie et vérifie ce que Stripe a reçu.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Le paquet `phil/commerce-stripe-bundle`, sous l'espace de noms `Phil\CommerceStripeBundle\`, comme le disent sa classe
  `PhilCommerceStripeBundle` et son type `symfony-bundle` ; il a d'abord été écrit sous le nom `phil/commerce-stripe`,
  sous lequel aucune version n'a été publiée.
- La configuration `phil_commerce_stripe` : la clé secrète, la version d'API épinglée, la tolérance des webhooks, le
  client HTTP, l'horloge, la passerelle en ligne — ses méthodes, ses secrets de signature et les pages d'un Checkout
  hébergé — et l'adaptateur de terminal — son nom, ses types de carte présente et ses secrets de signature — ; la
  recette Flex.
- `StripeApi` : l'API REST de Stripe par phil/safe-http, encodée en formulaire, authentifiée par la clé secrète, à la
  `Stripe-Version` épinglée, avec l'en-tête `Idempotency-Key`, aucune redirection, 30 secondes de silence et une minute
  en tout, les réponses lues jusqu'à 1 Mio ; les chemins vérifiés ; son mode tiré de la clé ; les refus et les échecs
  journalisés sur le canal `payment` comme des gabarits fixes avec des scalaires seulement, jamais la clé ni un
  paramètre ; `StripeRequestFailed`, `StripeUnreachable` et `StripeException`.
- `StripeObject`, `StripeIds` et `StripeAmount` : les objets de l'API lus champ par champ, les identifiants vérifiés
  avant qu'un chemin ou une notification s'y fie, et les montants dans les unités mineures de la devise, la couronne
  islandaise et le shilling ougandais refusés.
- `WebhookSignature` : l'en-tête `Stripe-Signature` vérifié sur le corps brut — HMAC-SHA256 sous un à quatre secrets de
  signature, comparé en temps constant, un horodatage dans la tolérance dans un sens comme dans l'autre, huit
  signatures, un en-tête de 4 Kio et un corps de 1 Mio au plus.
- `StripeEvent`, `StripeNotifications` et `StripeReading` : les événements d'un webhook lus, l'autre mode refusé, seuls
  les types qu'un côté demande — PaymentIntents, Checkout Sessions, remboursements réussis sous leur propre identifiant,
  litiges — interprétés comme les événements de paiement de phil/commerce-bundle ; une signature forgée, un horodatage
  hors de la tolérance ou un événement de l'autre mode refusés par `InvalidNotification`, tandis que tout autre
  événement vérifié — d'un type hors du tableau du côté, un remboursement pas encore réussi — est lu comme ignoré
  (`StripeReading::ignored()`, `isIgnored()`) ; la cible de fuzzing `commerce-stripe-notifications`.
- `StripePaymentGateway`, la `PaymentGateway` de phil/commerce-bundle : les types de moyens de paiement de Stripe comme
  méthodes, un PaymentIntent pour le Payment Element ou une Checkout Session hébergée (`CheckoutPages`) pour le montant
  propre du paiement, avec son identifiant et le numéro de commande dans les métadonnées et la clé d'idempotence
  `phil-payment-<id>` ; les remboursements sous la clé qui lui est donnée ; les notifications nommées par le
  PaymentIntent ou la session, un remboursement ou un litige fait ailleurs ramené à sa session ; un paiement de la
  caisse, ou un PaymentIntent qu'aucune session de la passerelle ne contient, lu comme `PaymentNotification::ignored()`,
  que le webhook de phil/commerce-bundle accuse en `204` au lieu d'un `400` que Stripe réessaie pendant trois jours.
- `StripeTerminal`, le `PaymentTerminal` de phil/commerce-pos-bundle pour les lecteurs Stripe Terminal pilotés par le
  serveur : un PaymentIntent de carte présente remis au lecteur sous `phil-terminal-<payment>`, l'action du lecteur
  annulée, les remboursements des PaymentIntents de la caisse sous la clé qui lui est donnée, les notifications nommées
  par le paiement que porte le PaymentIntent, un événement qui ne concerne aucun paiement d'une caisse lu comme
  `PaymentNotification::ignored()`, la signature de Stripe reconnue.
- La documentation : installation, configuration, paiements en ligne, webhooks, Stripe Terminal, sécurité, points
  d'extension, tests et référence ; le test contre le mode test de Stripe, sauté sans clé de test.
