<!-- phil-dev source-sha256=e4810c7e90f5dcd5385e1c426a9fc2a7440035b3512215da912286afec037b35 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/reputation-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public du
paquet, séparé dans son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `phil/reputation` branché dans Symfony : les règles lues de la configuration, et `Recognitions` pour chaque
  changement, sous un verrou par membre et dans une seule transaction, ses événements envoyés après la validation ;
  l'erreur d'un écouteur va au journal.
- Le grand livre dans Doctrine, dans la table `phil_reputation_entry` ; aucun total n'est gardé.
- `Standings`, les points d'un membre en cache, oubliés quand ils changent.
- La page du membre : points, règles, historique et signaux « pas utile » privés.
- Des pages qui marchent sans script, dessinées avec les recettes `skip-link`, `table` et `timeline` de
  `phil/ux-kit-bundle`.
- Les pages des modérateurs : la réputation d'un membre avec le formulaire qui la corrige, une seule fois même
  envoyé deux fois, et les derniers votes en série annulés.
- `SubjectDirectoryInterface`, par lequel l'application dit quelles contributions un lecteur peut voir ; toutes les
  autres sont cachées des historiques.
- La réputation comme mesure de `phil/trust-levels-bundle`, et une évaluation quand les points d'un membre changent.
- Un signalement à `phil/moderation-bundle` pour un pair qui vote en série.
- Les reconnaissances de `phil/qa-bundle` sous le même verrou.
- L'export et l'effacement de `phil/privacy-bundle`.
- La recette Flex, les pages en anglais et en français, la documentation dans `doc/` et son miroir français.
