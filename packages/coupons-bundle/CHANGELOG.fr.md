<!-- phil-dev source-sha256=e0e4132644581b929514ae200a24aa8828bb81cfadac43faa9fd566ff709acdc -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/coupons-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à jour** : exécutez la migration qu'écrit le prochain `doctrine:migrations:diff`, qui crée
`phil_coupons_deliveries`. Une campagne commencée avant la mise à jour, envoyée de nouveau, envoie chacun de ses codes
une fois de plus. Voir [Les tables](doc/fr/installation.md#les-tables).

### Ajouté

- L'envoi d'un code est gardé à part de son tirage, dans `CouponDeliveries`. Une campagne envoyée de nouveau n'envoie que
  les codes qui ne l'ont pas encore été, et le coupon de la prochaine commande ne part qu'une fois, même quand son
  événement est annoncé de nouveau.
- `phil:coupons:send --resend`, et `resend: true` à `Distributions::distribute()`, envoient de nouveau les codes déjà
  envoyés.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.8.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.
- **Rupture** : `Distributions` prend un `CouponDeliveries` en dernier argument, et `distribute()` ne renvoie que les
  coupons envoyés par cet appel.

## 0.1.2-alpha - 2026-12-29

### Sécurité

- Refuse `phil/commerce-bundle` avant la 0.8 : sur MySQL et MariaDB, ces versions prenaient l'une pour l'autre deux
  commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- Les codes une fois par client : `Terms::$oncePerCustomer`, des codes publics que chaque client utilise une fois. Un
  invité doit se connecter (`Refusal::SignInRequired`), un client qui a déjà utilisé le code se le fait dire
  (`Refusal::AlreadyUsed`), et deux commandes du même client passées en même temps comptent un seul usage, tenu par la
  clé primaire d'une quatrième table, `phil_coupons_customer_uses`.
- `Application\Imports` et `phil:coupons:import` : des codes choisis ailleurs importés d'un fichier CSV avec leurs
  conditions, chaque ligne vérifiée avant qu'aucun code ne soit ajouté, les lignes refusées nommées par leur numéro ;
  `--dry-run`, `--delimiter`, `--label`. Une cible de fuzz, `coupons-import`.
- `Application\Distributions` et `phil:coupons:send` : un code à chaque personne d'une liste, qui le reçoit ; une
  campagne envoyée de nouveau envoie les mêmes codes et ne tire que ceux qui manquent.
  `Application\Contract\CouponSender` les envoie, et l'option `sender` nomme celui de l'application.
- Avec `phil/notifications-bundle` inscrit, les codes sont envoyés comme notifications du type `phil_coupons.code`, que
  le bundle déclare, formulées en anglais et en français ; `CouponSubjects` écrit un code, avec un lien vers
  `notifications.route` où le code est appliqué.
- Avec `phil/commerce-bundle` installé et `next_order.offer` réglé, le coupon de la prochaine commande est émis à chaque
  `OrderPurchased` et envoyé à son client (`next_order.send`) ; un coupon qui ne peut pas être émis ou envoyé est
  consigné et ne fait jamais échouer le paiement.
- Les offres, gardées à part de leurs codes : un pourcentage ou un montant fixe sur les articles que couvrent leurs
  portées, ou des articles cachés débloqués sans rabais.
- Les coupons et leurs conditions : usages, client, premier achat seulement, dates d'ouverture et de fermeture, budget
  de rabais pour tous les usages ensemble, étiquette. Un code retiré refuse tout achat et n'est jamais redonné.
- `Coupons::check()`, qui dit ce qu'un code donne à un achat ou pourquoi il ne donne rien, avec un motif traduit en
  anglais et en français ; `redeem()`, qui compte l'usage une fois la commande passée, en une seule étape atomique, et
  `release()`, qui le rend quand la commande est annulée.
- Les codes lus comme une personne les tape, et générés en lots dans un alphabet sans caractères qui se confondent,
  jamais plus du centième de ce que le format permet ; `phil:coupons:generate`.
- Un lien qui garde un code dans la session jusqu'au paiement, à travers la connexion ; `PendingCoupon`.
- `NextOrderCoupons`, qui émet le coupon de la prochaine commande une fois une commande confirmée, une fois par
  commande.
- Le magasin dans Doctrine DBAL, trois tables ajoutées au schéma de l'ORM, et en mémoire ; tests unitaires et
  fonctionnels, une cible de fuzz pour la lecture des codes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son miroir français.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain.
  `CouponRefused` et `InvalidCoupon` implémentent `Phil\Ddd\Exception\DomainError` : une application les attrape avec
  les autres erreurs du domaine d'un seul `catch` ; `CouponNotSent`, l'échec d'un expéditeur, n'est pas une erreur du
  domaine et reste tel quel.
- `CouponStore` gagne `usedBy()`, et son `claim()` refuse un second usage d'un code une fois par client par le même
  client, ou tout usage par un invité : un magasin de l'application les implémente. Les conditions gardées avant se
  lisent comme ne valant pas une fois par client.
- `redeem()` relit le motif quand une réclamation est perdue entre la vérification et le compte : `BudgetSpent` ou
  `AlreadyUsed` quand c'est le motif, `Exhausted` sinon.
- La table `phil_coupons_customer_uses` est ajoutée au schéma : lancez `doctrine:migrations:diff` après la mise à jour.
- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/http-kernel` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743`.
- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
