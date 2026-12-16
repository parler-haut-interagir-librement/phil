<!-- phil-dev source-sha256=03070a2aaa16912104ce6be4075b522e8fff3eab6167db5a6aa618d1628137ad -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/content-access` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `AccessPolicy`, `Audience` et `WhenDenied` : public, membres ou restreint par une règle de `phil/rules`, un accès
  anticipé devenu public pour de bon à partir d'un instant, un aperçu de la partie avant la coupure, un refus verrouillé
  ou masqué ; les contradictions refusées avec `InvalidPolicy` à la construction de la politique.
- `AccessDecider`, `Decision`, `Access` et `Reason` : le contenu entier, l'aperçu, une entrée verrouillée ou rien, à
  l'instant de l'horloge ; si la décision est personnelle, quand elle change pour tout le monde, et les feuilles de la
  règle qui expliquent ce qui reste.
- `Viewer` et `AccessFacts` : un identifiant stable, des rôles, un domaine de courriel vérifié et une adresse réseau,
  donnés aux règles sous des noms réservés à côté des faits propres à l'application ; `ReservedFact` refuse un fait sous
  l'un de ces noms.
- Les types de condition `access.member`, `access.role`, `access.feature` — avec `after_days`, une ouverture à
  l'ancienneté, et `for_days`, une durée glissante — et `access.institution`, par domaine de courriel vérifié ou par
  plages IPv4 et IPv6, enregistrés par `AccessConditions::types()`.
- `Grant` et le port `Entitlements`, avec `InMemoryEntitlements` et `ChainEntitlements` : les droits lus seulement pour
  un lecteur connecté et seulement quand une règle demande une fonctionnalité.
- `PreviewCut` : les blocs d'un document UJO (Universal JSON Output) qu'une décision laisse passer, sans partie publique
  pour un document sans coupure.
- `StructuredData` : les `isAccessibleForFree` et `hasPart` de schema.org d'un contenu réservé, les mêmes pour chaque
  lecteur.
- La forme JSON versionnée, `AccessPolicyReader` et `AccessPolicyWriter` : une lecture stricte avec une borne de taille,
  une écriture canonique qui se relit à l'identique, et l'empreinte d'une politique.
- Les exceptions `ContentAccessException`, `InvalidPolicy`, `InvalidViewer`, `InvalidGrant` et `ReservedFact`.
- La cible de fuzz du lecteur de politiques et le banc d'essai de la lecture et de la décision.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
