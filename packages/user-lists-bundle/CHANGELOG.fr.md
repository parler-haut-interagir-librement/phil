<!-- phil-dev source-sha256=4451ec613ce39216c570da7c340759df891a28d2ffa0c8c04473f24e85d0e753 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/user-lists-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `PhilUserListsBundle` et sa configuration `phil_user_lists` : le magasin, la connexion et la table, les règles
  d'ajout ou la règle de l'application, l'export et l'effacement des demandes de vie privée ; une valeur fautive arrête
  la construction du conteneur.
- `UserLists` de `phil/user-lists` en service public, sur le magasin configuré, l'horloge et le répartiteur
  d'événements de Symfony ; `UserListsStoreInterface` en alias public, du `DbalUserListsStore` de la librairie ou
  d'`InMemoryUserListsStore`.
- `UserListsSchemaListener` : les trois tables du magasin s'ajoutent au schéma que génère l'ORM pour leur connexion,
  pour qu'une migration les crée.
- Règles d'ajout, chacune lue avant qu'un membre entre dans une liste, réunies dans `AllMembershipRules` :
  `not_blocked` (`NotBlockedPolicy`, un blocage d'un côté ou de l'autre refuse, une sourdine ou un « ignorer » non),
  appliquée par défaut dès que phil/user-blocks-bundle est installé, et `followed` (`FollowedPolicy`), qui lit le
  `FollowedMembersInterface` de l'application ; `RequirementsPass` arrête la construction quand le bundle d'une règle
  nommée manque.
- `UserListsPrivacy` : les listes du membre et leurs membres dans l'export, dans combien de listes d'autres membres il
  figure, sans dire lesquelles ni de qui ; l'effacement supprime ses listes et le retire de celles des autres.
- Les pages, éteintes par défaut : les listes du membre, une liste et ses membres, « Ajouter aux listes » depuis un
  profil, le fil d'une liste par le `ListFeedInterface` de l'application, les listes en JSON et les membres d'une
  liste en CSV avec phil/data-table-export ; noms et profils par `MemberDirectoryInterface` ; textes en anglais et en
  français. Dans une liste partagée et son fil, celui que l'annuaire cache au lecteur ne paraît qu'au propriétaire.
- La fonction Twig `user_lists_shared()`, les listes qu'un membre partage, pour son profil.
- La recette Flex, la documentation (installation et tables, configuration, pages, points d'extension, tests,
  référence) et son miroir français.
