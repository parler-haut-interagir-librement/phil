<!-- phil-dev source-sha256=fe6f9b37b63b89dce55edae0ebc11a0af1f0a8f0d940bdef426a6db7ce80fbe4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/profile-editorial` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Sécurité

- Exige `phil/content-warnings-bundle` 0.2.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/markup-bundle` 0.1.7-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/structured-data-bundle` 0.2.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.1.3-alpha - 2026-12-16

### Sécurité

- Exige `phil/content-warnings-bundle` 0.2.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/structured-data-bundle` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.
- Exige `phil/markup-bundle` 0.1.5-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup-bundle` 0.1.4-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-01

### Modifié

- Il suit `phil/content-warnings-bundle` 0.2, la mineure publiée le 2026-12-01, au lieu de 0.1.

### Sécurité

- Exige `phil/structured-data-bundle` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-18

### Ajouté

- Le métapaquet `phil/profile-editorial`, qui installe les paquets PHIL qui publient du contenu éditorial dans une
  application Symfony : `phil/markup-bundle` `^0.1`, `phil/citations` `^0.1`, `phil/footnotes-sidenotes` `^0.1`,
  `phil/content-warnings-bundle` `^0.1` et `phil/structured-data-bundle` `^0.1`.
- La documentation : ce que fait chaque membre et pourquoi il appartient au profil, les fichiers qu'apporte chaque
  membre, la stabilité qu'exige une alpha de PHIL, l'enregistrement des bundles sans Flex, comment bougent les
  contraintes, et comment laisser de côté un membre en exigeant directement les autres.
- Un test fonctionnel qui démarre un noyau Symfony avec les bundles de chaque membre enregistrés.
