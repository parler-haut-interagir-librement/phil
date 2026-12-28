<!-- phil-dev source-sha256=b43e7fe738ae525403a5675f10e4ce41310c022757f15e1dbb04e4ad7f0ac8fe -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/menu-builder-ui` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/storage.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, enregistrer le menu `main` ne remplace plus le menu `Main`, et ne le montre plus à sa place : la
  colonne des noms ne fixait aucune collation, si bien qu'elle ignorait la casse. `BinaryKeysListener`, déclaré dans
  `config/services.php`, lui donne `utf8mb4_bin`.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `StoredMenu` : un menu de `phil/menu-bundle` que l'équipe du site modifie, avec son nombre de niveaux et son menu par
  défaut.
- `MenuOutline` : les éléments d'un menu, plat ou en arbre, et leurs déplacements — monter, descendre, ranger sous
  l'élément du dessus, sortir — avec tout ce qu'ils contiennent.
- `DestinationProvider` et `FixedDestinations` : les endroits où un élément peut mener. Aucune adresse ne se tape dans
  l'éditeur.
- `MenuEditor` : ouvre un menu, l'enregistre en entier dans une transaction, refuse d'écraser l'enregistrement de
  quelqu'un d'autre, et remet le menu par défaut.
- `MenuSaved` et `MenuReset`, envoyés après la transaction.
- La liste des menus et l'éditeur, utilisables sans JavaScript, avec un aperçu dans chaque langue et leurs textes en
  anglais et en français.
- Le contrôleur Stimulus : les éléments se déplacent en les glissant, par les flèches du clavier ou par leurs boutons,
  et chaque déplacement est annoncé.
- `MenuAccess` : qui peut modifier chaque menu, `ROLE_ADMIN` par défaut.
- La table `phil_menu_outline`.
- Quand un fournisseur de destinations échoue, ou que le menu enregistré est illisible, les pages publiques montrent le
  menu par défaut et une erreur est journalisée.
