<!-- phil-dev source-sha256=4636d7e529cb59af83e8a909a3e2183e6aff3bc75a16bc95d4e4c44ab8402b0a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-paypal-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.1.2-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.1.0-alpha - 2026-12-18

Elle demande phil/commerce-bundle 0.5.7, pour `DeclaresCapabilities`.

### Ajouté

- `PayPalPaymentGateway`, le `PaymentGateway` de phil/commerce-bundle pour PayPal (EC-01) : `start()` crée une
  commande de l'API Orders v2 pour le montant du paiement, sous l'identifiant de requête `phil-payment-<id du paiement>`,
  et répond la page d'approbation de PayPal ; `complete()` capture ou autorise la commande approuvée depuis la page de
  retour.
- Capture plus tard avec `manual_capture` : la commande est seulement autorisée, et `capture()` en prend une partie ou
  le tout comme capture finale, sous l'identifiant de requête `phil-capture-<id du paiement>` ; PayPal libère le reste.
- Remboursements, entiers ou partiels, de la capture de la commande sous la clé que donne phil/commerce-bundle ; le
  remboursement nomme sa commande dans son `custom_id`.
- Capacités déclarées : remboursements, entiers ou partiels, toujours ; une capture plus tard, entière ou partielle,
  avec `manual_capture`.
- Webhooks vérifiés par PayPal (`/v1/notifications/verify-webhook-signature`), l'événement envoyé octet pour octet ;
  les cinq en-têtes de transmission et l'adresse PayPal du certificat vérifiés d'abord. Les événements de la commande,
  de son autorisation, de sa capture et de ses remboursements lus ; une commande approuvée complétée par son webhook ;
  tout autre événement ignoré.
- `PayPalApi` : l'API REST de PayPal par phil/safe-http, un jeton OAuth 2.0 gardé jusqu'à une minute avant son
  échéance et redemandé une fois sur un `401`, l'hôte du bac à sable ou de production, les erreurs nommées par le nom,
  le problème et l'identifiant de débogage de PayPal.
- La configuration `phil_commerce_paypal`, sa recette Flex, une cible de fuzz des événements, et un test au bac à
  sable de PayPal, sauté sans ses identifiants.

### Modifié

- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.
