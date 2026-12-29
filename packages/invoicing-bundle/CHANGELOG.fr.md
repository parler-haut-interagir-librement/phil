<!-- phil-dev source-sha256=ae593f9eada7e3d9c1e7334909da0162f65c30078e58b280364203507019f312 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/invoicing-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.2-alpha.

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Le guide d'installation dit de donner la plateforme de la connexion à `InvoicingTables::configure()`, sans laquelle les
  numéros et les références gardent la collation par défaut de MySQL et MariaDB.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Corrigé

- Avec le magasin `doctrine`, la deuxième facture et les suivantes sont émises : chacune recevait le numéro de la
  première, que l'index unique refusait, et restait un brouillon. Le compteur est enregistré par `phil/commerce-bundle`
  0.8.0-alpha : mettez les deux à jour. Une série dont le compteur était resté en arrière continue après les factures
  déjà émises, sans migration.

## 0.2.1-alpha - 2026-12-26

### Modifié

- Accepte `phil/commerce-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.6.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- `Beneficiary` : pour qui une ligne est vendue quand ce n'est pas le vendeur seul — un consignataire, un agent — et la
  règle convenue avec lui pour cette ligne, donné à `InvoiceLine::of()` et gardé dans la facture enregistrée. Une ligne
  sans bénéficiaire est enregistrée comme avant.

### Modifié

- Les tests exigent `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs du domaine qu'ils emploient viennent de
  `Phil\Ddd\…` au lieu de `Phil\DddBundle\Domain\…`.
- Exige `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune plus ancienne.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/money` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ddd-bundle` 0.4, la version mineure publiée le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/commerce-bundle` 0.5.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-11

### Ajouté

- `Invoice` : rédigée pour un `Customer` dans une devise ; lignes ajoutées et retirées tant qu'elle est un brouillon ;
  émise sous un numéro, un jour et des `PaymentTerms`, puis jamais modifiée ; paiements notés jusqu'au solde, chaque
  référence une fois, le dernier la réglant ; l'escompte de règlement pris par le paiement du solde moins l'escompte
  pendant sa période ; annulée tant que rien n'y a été payé ; relances notées par jour ; sous-total, taxes par code,
  total, payé, solde et jours de retard.
- `InvoiceLine` : une description, une quantité de 1 à 1 000 000, un prix unitaire avant taxes, négatif pour une
  remise, et ses taux de phil/tax, arrondis sur la ligne.
- `Customer`, copié sur la facture ; `Payment`, reçu un jour par un moyen ; `PaymentTerms`, les jours nets et un
  escompte facultatif avec sa période ; `ReminderPolicy`, les jours de retard de chaque relance, 1, 7 et 30 par défaut.
- `InvoiceDesk` : brouillon, lignes, émission sous le numéro suivant, envoi, paiements, annulation et exécution des
  relances, chaque changement dans une transaction du stockage.
- `InvoiceNumbers`, avec `RegisterInvoiceNumbers` sur le registre des documents de phil/commerce-bundle, où
  `InvoiceDocumentTypes` déclare la série `invoice`, non listée ; `SequentialInvoiceNumbers` en mémoire.
- `InvoiceSender`, que l'application implémente ; `InvoiceTransactions`, avec `DbalTransactions` et
  `ImmediateTransactions`.
- `InvoiceRepository`, avec `DbalInvoiceRepository` sur la table `phil_invoicing_invoices`, ajoutée au schéma que génère
  l'ORM par `InvoicingSchemaListener`, et `InMemoryInvoiceRepository` ; `InvoiceDocument`, le JSON d'une facture
  gardée, lu strictement.
- La commande `phil:invoicing:remind`.
- `InvoicingExceptionInterface`, `InvalidInvoice`, `InvoiceNotFound` et `InvoiceNotSent`.
- La configuration `store`, `connection`, `number_prefix`, `number_digits`, `terms`, `reminder_days` et `sender`.
- La cible de fuzz `invoicing-document`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
