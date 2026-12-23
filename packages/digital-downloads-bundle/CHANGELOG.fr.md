<!-- phil-dev source-sha256=fa2cb3ce390da919f2ca9c84568210b40b0c68727d75830ccf48ba24c7b1c8b1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/digital-downloads-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilDigitalDownloadsBundle` et sa configuration `phil_digital_downloads` : `Downloads` de `phil/digital-downloads`
  sur le `catalog` de l'application, des liens signés par `uri_signer` pour `link_lifetime`, les droits et les pages
  dans Doctrine DBAL ou en mémoire, et `DownloadsSchemaListener` pour les migrations.
- `CommercePurchases`, le pont avec `phil/commerce-bundle` sous `commerce` : les produits des lignes de téléchargement
  d'une commande payée accordés à l'adresse que donne `Application\Port\Recipients` (`Recipient`), révoqués une fois
  la commande remboursée en entier ou annulée ; un remboursement partiel ne révoque rien ; une ligne qui ne peut être
  accordée est journalisée, jamais levée pendant que le paiement est appliqué. `phil/commerce-bundle` est suggéré, pas
  exigé. Avec `pages`, l'acheteur reçoit l'adresse de sa page de téléchargement par courriel ; un courriel que le
  transport refuse est journalisé. `Recipient` porte la langue de ce courriel.
- `Giveaways` de `phil/digital-downloads`, avec `confirmation_lifetime`, ses demandes dans Doctrine DBAL ou en mémoire,
  et la commande `phil:digital-downloads:purge` qui retire les demandes jamais confirmées.
- `MigrateKeysCommand`, `phil:digital-downloads:migrate-keys`, avec `commerce` et le magasin Doctrine : les droits que
  `phil/digital-downloads` 0.1 gardait sous l'adresse entièrement en minuscules déplacés vers l'adresse que `Recipients`
  donne pour leur commande ; une clé que deux boîtes partagent est refusée et listée, et la commande se termine alors
  en échec ; rien n'est déplacé sans `--force`.
- Sous `pages`, les routes de `config/routes.php` : la page de téléchargement à son adresse secrète, chaque format signé
  pour la route de téléchargement ; le formulaire qui renvoie la page, avec la même réponse que l'adresse ait acheté ou
  non ; le téléchargement, servi depuis `directory` par `BinaryFileResponse` ou lu par le service `reader`, un PDF
  marqué gardé dans `stamp_cache` ; le formulaire d'un produit gratuit, qui envoie un lien de confirmation par
  courriel, et la page de ce lien, qui accorde les fichiers par un bouton, jamais sur son GET, puis ouvre et envoie la
  page de téléchargement.
- Les pages privées, jamais mises en cache ni indexées, sans référent ; les formulaires vérifiés par le jeton CSRF sans
  état `phil_digital_downloads` ; les gabarits et la mise en page remplaçables ; les courriels en texte brut par les
  transports de Mailer, en anglais et en français.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_digital_downloads.yaml`, avec le
  catalogue à écrire et les pages en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Modifié

- Les dépendances de développement prennent `phil/commerce-bundle` 0.6, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/digital-downloads` 0.2.0-alpha ou plus récent, sa dernière version de sécurité.
