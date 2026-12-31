<!-- phil-dev source-sha256=e9a55661c1b3056b476be9c6c38304d508e716459ab0c8e7957558f91c47bf2e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/guardian-consent-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- La page d'un lien qui n'ouvre rien dit qu'une réponse plus récente a pu le remplacer : un refus ferme désormais les
  liens plus anciens qui portent sur la même fonctionnalité.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.
- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

### Sécurité

- Sur MySQL et MariaDB, les consentements d'`Ann` ne valent plus pour `ann`, inscrire `ann` ne remplace plus la date où
  `Ann` atteint l'âge du consentement, et exporter ou effacer un membre ou un tuteur n'en touche plus un autre :
  `member_id` et `guardian_id` ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents.
  `BinaryKeysListener` leur donne `utf8mb4_bin`.

## 0.1.2-alpha - 2026-12-26

### Modifié

- Les avis des pages sont marqués `data-slot="alert"`, sans la classe `isAlert`, que `phil/ux-css` 0.9 n'a plus. Il leur
  faut `phil/ux-css` 0.8 ou plus : avec une version antérieure, ils perdent leur allure.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilGuardianConsentBundle` et sa configuration `phil_guardian_consent` : les clés des jetons et des parents, les
  fonctionnalités et leurs libellés, la version du texte, la durée de vie et la conservation d'une demande, les
  juridictions, la mise en page et les services de l'application ; une fonctionnalité, une version ou une juridiction
  que la bibliothèque refuse arrête la construction.
- Les magasins de phil/guardian-consent sur Doctrine ORM, mappés sur les modèles de la couche Domain : les mineurs,
  les demandes, consommées en une seule requête, et les preuves, auxquelles on ne fait qu'ajouter ; les réponses de la
  bibliothèque écrites dans une seule transaction.
- La confirmation et l'avis de passation par les transports de Mailer, jamais par une file.
- Les pages où le membre demande et confirme ses propres choix à l'âge du consentement, et la page où le parent répond
  sans compte, scellée contre les caches, les référents et les moteurs de recherche, en anglais et en français.
- Les parents nommés par HMAC-SHA256 de leur adresse sous une clé qui leur est propre.
- `phil:guardian-consent:sweep`, le balayage quotidien.
- L'exportateur et l'effaceur de phil/privacy-bundle, module `guardian_consent`, un parent retrouvé par son adresse.
- La cible de fuzzing `guardian-identifier`.
- La documentation dans `doc/`, en anglais et en français.

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Les liens de la confirmation et de l'avis de passation ne prennent plus l'hôte que la requête a nommé, que son
  client choisit : `mailer.public_origin`, l'adresse canonique du site, en donne l'origine, pour qu'un en-tête `Host`
  forgé ne puisse envoyer un titulaire de l'autorité parentale, et le jeton de confirmation, vers un autre site. Sans
  elle, ils prennent l'hôte de la requête, que `framework.trusted_hosts` doit alors borner : dans l'environnement
  `prod`, le bundle refuse de démarrer quand ni l'une ni l'autre n'est réglée. Exige `phil/url`, qui lit l'origine.
