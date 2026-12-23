<!-- phil-dev source-sha256=98aa592f01aa4e540817aad27f9f14749cd74023425b65318d38fb770d7b79a9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/guardian-consent-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
