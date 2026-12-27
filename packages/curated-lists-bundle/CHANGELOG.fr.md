<!-- phil-dev source-sha256=81c9499f7fa4c8aa8e6f54989cc833083ef7e33d04f504bc96e5e0c4e228104e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/curated-lists-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- La page des listes d'un membre montre les invitations qui lui sont faites, avec le titre, la description et le
  propriétaire de chaque liste, et prend sa réponse.
- La page d'une liste montre à son propriétaire les membres qui n'ont pas répondu, et lui permet d'annuler une invitation.
- L'export des données personnelles donne les listes où le membre est invité, `invitations`.

### Modifié

- **Rupture.** Le membre que nomme un propriétaire devient collaborateur une fois qu'il accepte, et non plus aussitôt. Le
  bundle exige `phil/curated-lists` 0.3, dont la table des collaborateurs gagne une colonne : une migration accompagne la
  montée de version, que décrit [UPGRADE.fr.md](UPGRADE.fr.md).

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `PhilCuratedListsBundle` et sa configuration `phil_curated_lists` : le magasin, la connexion et la table, la règle
  de contribution, le présentateur des exports, l'export et l'effacement des demandes de vie privée ; une valeur
  fautive arrête la construction du conteneur.
- `CuratedLists` de `phil/curated-lists` en service public, sur le magasin configuré, l'horloge et le répartiteur
  d'événements de Symfony ; `CuratedListsStoreInterface` en alias public, du `DbalCuratedListsStore` de la librairie ou
  d'`InMemoryCuratedListsStore`.
- `CuratedListsSchemaListener` : les quatre tables du magasin s'ajoutent au schéma que génère l'ORM pour leur
  connexion, pour qu'une migration les crée.
- Règles de contribution des listes ouvertes : `curators_only` par défaut, `any_member`, et `trust_privilege`
  (`TrustPrivilegePolicy`, les membres dont le niveau de confiance ouvre un privilège de `phil/trust-levels`) ;
  `RequirementsPass` arrête la construction quand les niveaux de confiance manquent.
- `MarkdownExport` et `OpmlExport` en services publics sur l'`ItemPresenterInterface` de l'application.
- `CuratedListsPrivacy` : les listes du membre avec leurs entrées, ses contributions aux listes des autres, sans la note
  qu'un autre a écrite, et les listes qu'il tient comme collaborateur dans l'export ; l'effacement supprime les listes,
  la place parmi les collaborateurs et chaque entrée qu'il a ajoutée, et vide les notes qu'il a écrites sur les entrées
  des autres.
- Les pages, éteintes par défaut : les listes du membre, une liste avec ses entrées et ses collaborateurs, une entrée
  avec sa note et sa place, « Ajouter à une liste » et « Dans ces listes » depuis un élément, une liste en pièce jointe
  Markdown ou OPML ; noms et profils par `MemberDirectoryInterface`, collaborateurs trouvés par
  `MemberFinderInterface` ; textes en anglais et en français.
- Les fonctions Twig `curated_lists_containing()`, les listes qui contiennent un élément, et
  `curated_lists_public_of()`, les listes publiques d'un membre.
- La recette Flex, la documentation (installation et tables, configuration, pages, points d'extension, tests,
  référence) et son miroir français.
