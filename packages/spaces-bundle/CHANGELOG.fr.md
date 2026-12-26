<!-- phil-dev source-sha256=101435bd14bc71fcd321e3bb6612c5cdca2bbab43c5094bec14c498e14430eef -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/spaces-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public
du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## Unreleased

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `phil/spaces` branché dans Symfony : `Spaces` et le registre des modules, déclarés dans la configuration ou en services
  `ModuleDefinition` étiquetés.
- Ce que chaque espace a choisi dans Doctrine, dans la table `phil_spaces_space` ; de deux changements simultanés, le
  second est refusé. Un espace est lu une fois par requête.
- `SpaceKindInterface`, par laquelle l'application dit quels espaces existent et qui y a quel rôle.
- Les permissions des modules avec `is_granted('forum.post', space)`, et `SpaceAccess` pour une autre personne que celle
  qui est connectée.
- Des pages qui fonctionnent sans script, pour les personnes qui gèrent un espace : activer et désactiver les modules, les
  régler, choisir les rôles qui ont leurs permissions, ordonner les onglets. Le changement de quelqu'un qui voyait un état
  plus ancien est refusé.
- Les fonctions Twig `space_ref()` et `space_view()`, et le gabarit des onglets.
- La recette Flex, les pages en anglais et en français, la documentation dans `doc/` et son miroir français.
