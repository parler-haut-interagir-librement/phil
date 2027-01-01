<!-- phil-dev source-sha256=c1b87bd39375529857c749ef97256829fa6306d45dd2e8d06e43f62f090b727f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/receipt-email` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.3-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/email-templates-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.4.
- Les dépendances de développement acceptent `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.8.

### Sécurité

- Refuse `phil/email-templates-bundle` avant la 0.5.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

## 0.3.2-alpha - 2026-12-29

### Sécurité

- Refuse `phil/commerce-bundle` avant la 0.8 : sur MySQL et MariaDB, ces versions prenaient l'une pour l'autre deux
  commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

## 0.3.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- Refuse `phil/email-templates-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `TransactionalCheck` prend les fonctions CSS qu'une application permet en plus de celles qui ne chargent rien : la
  liste reste stricte par défaut, et une fonction qui charge ou s'exécute — `url()`, `image-set()`, `src()`, `image()`,
  `cross-fade()`, `element()`, `paint()`, `expression()` et leurs formes préfixées — ou un nom qui n'est pas un nom CSS
  est refusé par `InvalidReceipt`. Voir [Envoi](doc/fr/sending.md).

### Modifié

- Les dépendances de développement prennent `phil/paged-media` 0.2, la version mineure publiée le 2026-12-16, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- `TransactionalCheck` lit les styles d'un reçu comme un navigateur les découpe, commentaires retirés et échappements
  décodés, et n'accepte que les fonctions CSS et les règles @ qui ne chargent rien. Avant, il cherchait `url(` et
  `@import` tels qu'écrits : `u\72l(https://…)`, `image-set("https://…")` ou `@\69mport` chargeaient une ressource
  distante que le client pouvait compter. Un reçu qui appelle une autre fonction — `image-set()`, `src()`, `image()`,
  `expression()`, une inconnue —, qui contient une autre règle @ — `@namespace`, une inconnue — ou un `url()` qu'un
  navigateur ne lirait pas est désormais refusé.
- `TransactionalCheck` refuse un élément d'un SVG intégré dont le `href` ou le `xlink:href` nomme une adresse :
  `<image>`, `<use>`, `<feImage>`, un dégradé ou un motif chargent ce qu'ils nomment, et un
  `<svg><image href="https://…">` était un pixel espion qu'aucune règle ne voyait. Un tel élément ne renvoie qu'à un
  fragment du reçu (`#id`) ou à `cid:` ; un lien d'un SVG, `<a>`, est un lien, dont le `xlink:href` ne porte pas non
  plus de paramètre de suivi. Voir [Envoi](doc/fr/sending.md).
- Refuse `symfony/mailer` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733`.

## 0.2.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/mime` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/mime` `CVE-2026-149604` (élevé),
  `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608`.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- `SendPaymentReceiptHandler` et `SendDonationReceiptHandler` traitent un transport du Mailer qui a dépassé la limite de
  son propre `rate_limiter` : ils lancent une `RecoverableMessageHandlingException` dont le délai est celui du
  limiteur, pour que Messenger envoie de nouveau le reçu une fois que le limiteur le permet. Voir
  [L'envoi](doc/fr/sending.md).

### Modifié

- Les dépendances de développement acceptent `phil/email-templates-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `PaymentReceipt`, `ReceiptLine`, `ReceiptCharge`, `TaxAmount`, `Party` et `PaymentDocument` : un reçu de paiement ou
  une note de crédit tel que son émetteur l'a numéroté, chaque montant un `Money` dans une seule devise, les taxes par
  ligne et additionnées par code de taux, celles qu'incluaient les prix marquées, jamais recalculées.
- `Donation`, `DonationReceipt` et `GiftKind` : le reçu officiel de don, avec chaque mention qu'énumère l'Agence du
  revenu du Canada pour un organisme de bienfaisance enregistré, le montant admissible étant le don moins l'avantage,
  toujours supérieur à zéro, et la description et l'évaluateur d'un don de biens.
- `DonationReceipts`, `DonationReceiptNumbering` et `DonationReceiptRepository` : les reçus de don émis dans leur
  propre série de numéros, jamais partagée avec les reçus de paiement.
- `ReceiptMessage` : la clé de gabarit, la locale et les variables typées du courriel d'un reçu, qui ne contient rien
  d'autre que le reçu et le nom du destinataire.
- `ReceiptRenderer`, `RenderedReceipt` et `InlineImage` : le port qui rend un message en un objet, un pré-en-tête, une
  partie HTML, une partie en texte brut et des images intégrées en `cid:`.
- `TransactionalCheck` : un reçu rendu refusé sans partie en texte brut, avec une image distante, un pixel de suivi, un
  script, un cadre, une feuille de style distante, ou un lien portant un paramètre de suivi.
- `ReceiptEmails` et `Recipient` : le `Email` de Symfony Mime d'un reçu relu par son numéro, marqué
  `Auto-Submitted: auto-generated`, son PDF joint seulement sur demande.
- `CommercePaymentReceipts` et `CommerceReceiptPdf` : les reçus et les notes de crédit de `phil/commerce-bundle`, et
  leur PDF par locale ou par langue.
- `EmailTemplatesRenderer` et les gabarits par défaut `receipt` et `donation-receipt`, en anglais et en français, pour
  `phil/email-templates-bundle`.
- `PagedMediaDonationReceiptPdf` : le PDF d'un reçu de don avec `phil/paged-media`, ses libellés en anglais et en
  français, l'image de la signature.
- `SendPaymentReceipt`, `SendDonationReceipt` et leurs *handlers* : des messages Messenger qui ne portent que le numéro
  d'un reçu, traités par un *worker* qui envoie par un transport du Mailer.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
