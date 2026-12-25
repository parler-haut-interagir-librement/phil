<!-- phil-dev source-sha256=71a01c985024a8b5fd01222900434c6be19ca40e286b5b0206bb50628e6c2380 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/profile-secure-input` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.9-alpha.

### Modifié

- Accepte `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.3.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Exige `phil/upload-scan-bundle` 0.2.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.8-alpha - 2026-12-22

### Sécurité

- Exige `phil/rate-limit-bundle` 0.3.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/upload-scan-bundle` 0.2.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/url-bundle` 0.4.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/spam-protection-bundle` 0.4.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.7-alpha - 2026-12-18

### Modifié

- Accepte `phil/url-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1.

### Sécurité

- Exige `phil/rate-limit-bundle` 0.3.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/upload-scan-bundle` 0.2.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/upload-scan-bundle` 0.2, les versions mineures publiées le 2026-12-15, et aucune
  plus ancienne.

### Sécurité

- Exige `phil/rate-limit-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/spam-protection-bundle` 0.4.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/upload-scan-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/url-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.5-alpha - 2026-12-11

### Modifié

- Exige `phil/safe-http` 0.3.0-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.
- Accepte `phil/rate-limit-bundle` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Accepte `phil/spam-protection-bundle` 0.4, publiée en même temps que cette version, en plus de la 0.3.

## 0.1.4-alpha - 2026-12-01

### Modifié

- Il suit `phil/url-bundle` 0.2, la mineure publiée le 2026-12-01, au lieu de 0.1.

### Sécurité

- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/spam-protection-bundle` 0.3.2-alpha, qui garde le nonce d'un jeton hors de ses clés de verrou et de cache
  et dérive par HKDF la clé des comptes par client, et n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.
- Exige `phil/upload-scan-bundle` 0.1.3-alpha, qui compare la quarantaine à `public/` une fois leurs liens suivis et
  entre en conflit avec un EasyAdmin exposé à GHSA-f7rw-7wx5-3c54 ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-11-29

### Modifié

- Il suit `phil/rate-limit-bundle` 0.2, dont les contrôleurs portent le `#[RateLimit]` de Symfony lui-même.

## 0.1.2-alpha - 2026-11-24

### Corrigé

- Il suit `phil/spam-protection-bundle` 0.3, la mineure publiée le 2026-11-20, au lieu de 0.2, à côté de laquelle il ne
  s'installait pas. En production, les jetons déjà employés demandent une connexion Doctrine ou une fabrique de verrous
  que partagent tous les serveurs.

## 0.1.1-alpha - 2026-11-20

Une application installe le profil sans `doctrine/dbal` et sans sessions. Une version corrective et non mineure : les
membres gardent leurs versions mineures, seuls leurs planchers bougent.

### Modifié

- Il exige `phil/url-bundle` 0.1.3 ou plus récent, qui démarre sans `doctrine/dbal`, et `phil/upload-scan-bundle` 0.1.1
  ou plus récent, dont la page de quarantaine vérifie son jeton par l'origine de la requête, sans session.
- La documentation ne demande plus à l'application `doctrine/dbal`, ni la protection CSRF avec sessions.

## 0.1.0-alpha - 2026-11-18

### Ajouté

- Le métapaquet `phil/profile-secure-input`, qui installe les paquets PHIL qui gardent ce que les usagers envoient à une
  application Symfony : `phil/url-bundle` `^0.1`, `phil/safe-http` `^0.2`, `phil/rate-limit-bundle` `^0.1`,
  `phil/spam-protection-bundle` `^0.2` et `phil/upload-scan-bundle` `^0.1`.
- La documentation : ce que fait chaque membre et pourquoi il appartient au profil, les fichiers qu'apporte chaque
  membre, la stabilité qu'exige une alpha de PHIL, l'enregistrement des bundles sans Flex, comment bougent les
  contraintes, et comment laisser de côté un membre en exigeant directement les autres.
- Un test fonctionnel qui démarre un noyau Symfony avec les bundles de chaque membre enregistrés.
