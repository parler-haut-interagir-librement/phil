<!-- phil-dev source-sha256=9605c32260956b6ee7b283c4569daec9f2a21ef9127c9dfbd071921d309d7cbf -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/invoicing-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.3.0-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

### Ajouté

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les factures d'un client font partie de ses demandes d'accès et
  d'effacement. L'export donne chaque facture avec ses lignes et ses paiements. L'effacement supprime les brouillons,
  vide l'adresse courriel des factures payées ou annulées, et garde les factures émises, pour la comptabilité. Une
  facture encore due garde son adresse courriel pour ses relances jusqu'à son paiement ou son annulation, qui la vide.
  Retirez votre propre exporteur des factures, sinon elles sortent deux fois. **Rupture** pour une application qui a son
  propre `InvoiceRepository` : ajoutez `remove()`.
- `InvoiceDesk::forgetCustomer()`, `Invoice::forgetEmail()`, `Invoice::forgetsEmailOnceSettled()` et
  `Customer::withoutEmail()`, qu'emploie l'effacement.

### Modifié

- Le guide d'installation dit de donner la plateforme de la connexion à `InvoicingTables::configure()`, sans laquelle les
  numéros et les références gardent la collation par défaut de MySQL et MariaDB.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Corrigé

- Avec le magasin `doctrine`, la deuxième facture et les suivantes sont émises : chacune recevait le numéro de la
  première, que l'index unique refusait, et restait un brouillon. Le compteur est enregistré par `phil/commerce-bundle`
  0.8.0-alpha : mettez les deux à jour. Une série dont le compteur était resté en arrière continue après les factures
  déjà émises, sans migration.
- Deux changements d'une même facture au même moment ne s'écrasent plus : `InvoiceDesk` verrouille la facture avant de la
  lire. De deux paiements reçus en même temps, seul le second restait, et le client était relancé pour une somme payée.
  **Rupture** pour une application qui a son propre `InvoiceRepository` : ajoutez `findForChange()`, qui verrouille la
  ligne jusqu'à la fin de la transaction.
- Un changement que la base abandonne au profit d'un autre, fichier SQLite verrouillé ou interblocage, est relancé
  jusqu'à cinq fois, puis refusé par la nouvelle exception `InvoiceBusy`. L'erreur brute de la base arrivait à
  l'application. Votre propre `InvoiceTransactions` peut faire de même.
- Les factures qui ont reçu toutes leurs relances n'empêchent plus celles des autres : une exécution lit toutes les
  factures en retard, page par page, et sa limite compte les relances tentées. Au-delà de 500 vieilles factures impayées,
  aucune nouvelle n'était relancée, sans que rien le dise. La première exécution peut en envoyer beaucoup d'un coup :
  commencez par `phil:invoicing:remind --limit=20`. **Rupture** pour une application qui a son propre
  `InvoiceRepository` : `overdue()` reçoit la facture après laquelle commencer.
- Une facture payée ou annulée pendant l'envoi des relances n'est plus relancée et n'arrête plus l'exécution : chaque
  facture est relue juste avant sa relance.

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
