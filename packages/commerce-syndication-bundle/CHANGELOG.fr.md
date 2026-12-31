<!-- phil-dev source-sha256=977636cef3adc699c89ad16144398d6b8f905a7badb6cc1441df237ed9a92c25 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/commerce-syndication-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

### Corrigé

- Le nom d'un partenaire de plus de 255 caractères est refusé : il atteignait la colonne, que la base refusait par une
  erreur, ou que MySQL coupait sans rien dire hors de son mode strict.

## 0.4.0-alpha - 2026-12-29

### Sécurité

- **Migration.** Sur MySQL et MariaDB, l'écriture, les colis et les retours de la commande `A-1` ne sont plus trouvés
  pour `a-1` du même partenaire, et deux colis ou deux retours dont les numéros diffèrent par la casse sont gardés
  tous les deux : `BinaryKeysListener` donne à ces numéros la collation `utf8mb4_bin` dans les trois tables. Voir
  [Mise à niveau vers la 0.4](doc/fr/installation.md#mise-à-niveau-vers-la-04).
- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Corrigé

- Sur MariaDB 11.6.2 et plus récent, le second de deux retours de la même commande reçus en même temps est enregistré ou
  refusé comme sur MySQL et PostgreSQL, au lieu d'échouer avec l'erreur 1020 : le webhook applique de nouveau le
  message, cinq fois au plus, quand le verrou de la commande a été perdu, avant que rien ne soit enregistré ni remis à
  un gestionnaire.

### Modifié

- `SyndicationWebhookController` reçoit le `RetriedTransaction` du noyau à la place du gestionnaire d'entités ; le
  conteneur le lui donne. **Remplacez** `wrapInTransaction()` autour de `PartnerReturns::request()` par
  `RetriedTransaction::run()` : sur MariaDB, le verrou lance maintenant le `LockLost` du noyau.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.3.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

## 0.3.1-alpha - 2026-12-22

### Corrigé

- La réservation d'un message et le délai avant sa prochaine tentative durent le temps prévu autour d'un changement
  d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.3.0-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.0-alpha - 2026-12-16

### Modifié

- `PartnerReturnRepository::lockReturnsOf()` est ajoutée : un stockage propre à l'application l'implémente.
  `request()` de `PartnerReturns` s'appelle dans une transaction, qui enregistre aussi le retour ; sur Doctrine, elle
  lève `TransactionRequiredException` hors d'une transaction.
- `SyndicationWebhookController` applique chaque message dans une transaction qui lui est propre, par
  `EntityManagerInterface::wrapInTransaction()`, vidée et validée, ou annulée quand le message est refusé.
- Exige `phil/ddd-bundle` 0.4, `phil/money` 0.2, `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées
  le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/standard-webhooks` 0.2, la version mineure publiée le 2026-12-16, comme la 0.1.

### Sécurité

- La borne des unités qu'un retour peut prendre n'était pas atomique : deux retours d'une même commande admis en même
  temps lisaient chacun les retours antérieurs avant que l'autre soit enregistré, et prenaient ensemble plus que la
  commande n'en contenait, avec le crédit correspondant. `PartnerReturns` verrouille désormais l'écriture de la commande
  au registre (`SELECT … FOR UPDATE`) avant de relire ses retours par une lecture avec verrou, qui voit ce que les
  autres transactions ont validé même sous les lectures répétables de MySQL ; le second retour attend le premier, puis
  le compte.
- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.6-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.5-alpha - 2026-12-08

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.
- Les tests donnent leurs instants en UTC, comme les horloges simulées : exécuté hors UTC, un message signé semblait
  vieux de plusieurs heures et était refusé avec un 400.

### Sécurité

- `SyndicationWebhookController` lit la notification d'un partenaire avec `RequestBody::read()` de phil/safe-http : un
  `Content-Length` qui déclare plus que `MAX_BYTES` reçoit `413` avant qu'un octet soit lu et avant que la signature
  soit vérifiée, là où le corps était d'abord lu jusqu'à un octet au-delà de la limite ; un corps sans longueur, ou
  plus long que ce que dit sa longueur, est encore lu jusqu'à un octet au-delà, et pas plus loin.
- Exige `phil/commerce-bundle` 0.5.5-alpha, dont le webhook de paiement refuse un corps annoncé trop long avant de le
  lire, et dont les messages ne copient plus l'adresse d'un client ; les versions antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-01

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.4-alpha, qui borne le corps d'un webhook de paiement qu'il lit avant que la
  passerelle le vérifie, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.
- `HttpClientTransport` envoyait les messages d'un partenaire avec le client HTTP brut, à n'importe quelle adresse que
  nommait son point d'accès, et le point d'accès d'un partenaire était seulement vérifié pour commencer par
  `https://` : un point d'accès sur la boucle locale, un réseau privé ou une adresse de métadonnées infonuagiques était
  atteint par le messager. Le point d'accès est maintenant lu par `phil/url` et gardé sous sa forme canonique, une
  adresse https d'un nom d'hôte public, jamais une adresse IP, `localhost`, un nom simple, ni un nom d'utilisateur ou
  un mot de passe ; le refus nomme le partenaire, jamais l'adresse. Le transport envoie par `phil/safe-http`, dont le
  `SafeHttpClient` enveloppe le client dans le `NoPrivateNetworkHttpClient` de Symfony : un hôte qui est ou se résout
  en une adresse de boucle locale, privée, lien-local ou réservée est refusé, aucune redirection n'est suivie, et l'un
  comme l'autre donnent le statut `0`, réessayé comme une absence de réponse. `HttpClientTransport` reçoit un
  `SafeHttpClient`, `HttpClientTransport::limits()` donne les limites d'une livraison, et le bundle enregistre le
  client comme `phil_commerce_syndication.http_client`, réinitialisé entre les messages d'un *worker*. Il exige
  `phil/url`, `phil/safe-http` et `symfony/service-contracts`.

## 0.1.3-alpha - 2026-11-29

### Sécurité

- `SyndicationWebhookController` lisait le corps entier avant que l'`Inbox` vérifie sa signature, sans limite. Il lit
  le flux jusqu'à un octet au-delà de `SyndicationWebhookController::MAX_BYTES`, 1 Mio, et pas plus loin, répond
  `413` au-delà, et la signature est vérifiée sur les octets reçus.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/polyfill-php86` 1.43) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `doctrine/persistence` 4.2, `symfony/http-client-contracts` 3.8).

### Corrigé

- Il exige `phil/commerce-bundle` 0.4, la version publiée le 2026-11-20, à côté de laquelle son exigence de 0.2 ou 0.3
  l'empêchait de s'installer.

### Modifié

- Il exige `phil/commerce-bundle` 0.5, la version mineure publiée le soir même.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Partner`, `PartnerRole`, `OutgoingMessage`, `ReceivedMessage`, `SyndicatedProduct`, `FeedItem`, `LedgerEntry`, dont
  l'écriture d'une commande garde ses lignes (`lines`, `unitCostOf()`, `quantityOf()`) et dont `credit()` consigne un
  retour sous son `return_number`, unique par partenaire, commande et retour ;
  `SyndicationRefused` et `UnknownPartner`. `ReceivedMessage` a pour clé le partenaire et l'identifiant.
  `OutgoingMessage::refused()`, `givenUpAt()`, `claim()` et `claimedUntil()`, colonnes `given_up_at` et
  `claimed_until`.
- `PublishedPrice` et `PublishedPriceRepository`, table `phil_commerce_syndication_published_price` : les prix qu'un
  fournisseur a publiés à chaque revendeur, une fois par changement. `pricesInEffectSince()` reçoit une liste d'UGS et
  rend les prix en vigueur indexés par UGS, si bien qu'`Inbox` lit ceux de chaque ligne d'une commande transmise en
  deux requêtes, après avoir vérifié chaque ligne ; `latestPrices()` donne le dernier prix d'une UGS envoyé à plusieurs
  revendeurs, en une requête.
- `FedSku`, table `phil_commerce_syndication_fed_sku`, une ligne par revendeur et UGS alimentée, tenue par l'écouteur
  `onFlush` `FedSkuIndex` ; `PartnerRepository::resellersFed()`, par lequel `Publisher` trouve les revendeurs que
  concerne la mise à jour d'un produit sans lire la liste de chaque revendeur.
- `Partners`, `Publisher`, `Forwarder`, `Inbox`, `Courier`, `Ledger`, `PartnerKey`, `ForwardedOrder` ;
  `SyndicatedSellables`, le `SellableResolver` et la `SellableAvailability` du cœur pour le type `syndicated`.
  `Publisher` et `Inbox` reçoivent un `PublishedPriceRepository`, et `Inbox` les `cost_grace_days`. Le `Courier`
  réclame chaque message avant de l'envoyer, abandonne un message tout de suite sur un 4xx autre que 404, 408, 425 et
  429, et retient les autres messages d'un partenaire pour l'exécution dès que l'un échoue.
- `order.forwarded` : une ligne doit porter un coût publié à ce revendeur dans la fenêtre de grâce, et le grand livre
  consigne le chiffre propre au fournisseur ; un numéro de commande de plus de 64 caractères, ou des montants qui
  débordent, sont refusés comme illisibles (`400`).
- Les ports `MessageTransport` et `ForwardedOrderHandler`, ce dernier étiqueté
  `phil_commerce_syndication.forwarded_order_handler` par l'autoconfiguration.
- Le suivi des expéditions : `shipment.sent`, `ShipmentTracking` (`notify()` chez le fournisseur, une fois par colis),
  `PartnerShipment` et `PartnerShipmentRepository`, table `phil_commerce_syndication_shipment` ; le port
  `PartnerShipmentHandler`, étiqueté `phil_commerce_syndication.shipment_handler`. Seule une commande inscrite au grand
  livre avec le partenaire est suivie, dans les limites de ses UGS et de ses unités.
- Les retours : `return.requested` et `return.received`, `PartnerReturns` (`request()` chez le revendeur, `receive()`
  chez le fournisseur), `PartnerReturn`, `ReturnState` et `PartnerReturnRepository`, table
  `phil_commerce_syndication_return` ; le port `PartnerReturnHandler`, étiqueté
  `phil_commerce_syndication.return_handler`. Rien de plus n'est retourné que ce que contient la commande moins les
  retours antérieurs, le crédit est calculé par chaque partie à partir de son propre grand livre et un crédit
  différent est refusé ; `LedgerRepository::entriesOf()`, et `findEntry()` lit l'écriture propre à la commande.
- `MessageData`, qui lit les données d'un message reçu champ par champ ; la cible de fuzz `partner-messages`.
- `PartnerRepository`, `MessageRepository` (avec `wasReceived()`, qui reçoit le partenaire, `claim()`,
  `purgeOutgoing()` et `purgeReceived()`), `SyndicatedProductRepository`, `LedgerRepository`, et
  `DoctrineSyndicationRepository`, ses requêtes triées par le `\SortDirection` de PHP grâce à
  `symfony/polyfill-php86` ; chaque colonne d'instant un `datetime_utc_immutable`, écrite et lue en UTC, le bundle
  exigeant `doctrine/dbal`.
- `PhilCommerceSyndicationBundle`, alias d'extension `phil_commerce_syndication` (`identity`, `signing_key`,
  `tolerance`, `max_attempts`, `cost_grace_days`, `retention_days`), qui refuse de se charger sans
  `PhilCommerceBundle`.
- `SyndicationWebhookController`, `HttpClientTransport` et la commande `phil:commerce-syndication:deliver`.
- Loi 25 : `ship_to` est vidé d'un message sortant une fois qu'il est livré ou abandonné, et `MessageRetention` avec la
  commande `phil:commerce-syndication:purge` supprime les messages après `retention_days`.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_commerce_syndication.yaml` sur les
  variables d'environnement `SYNDICATION_IDENTITY` et `SYNDICATION_SIGNING_KEY`, et la route des partenaires dans
  `config/routes/phil_commerce_syndication.yaml`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
