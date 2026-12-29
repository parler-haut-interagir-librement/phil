<!-- phil-dev source-sha256=33f62c2376958a8f832488f16d39c26cc32ff3dc914589b4874520d38c8099d1 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/live-preview-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement
public du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `PreviewTarget` : une sorte de contenu rendue avec la saisie de son formulaire, en plusieurs modes, sans rien
  enregistrer.
- Le panneau, `live_preview_panel()` : l'aperçu à côté du formulaire, remplacé sur place par le morphing de Turbo, à la
  taille d'un appareil ou dans une fenêtre à part, sans lien de retour vers la page du formulaire, en anglais et en
  français.
- Le droit d'aperçu : le droit de modifier par défaut, ou de lire avec `attribute: VIEW`, demandé aux voters de
  l'application ; `PreviewAccess` le remplace.
- Le panneau dit pourquoi un aperçu est vide : un en-tête de sécurité qui bloque le cadre, des témoins retenus, un autre
  hôte ou une session terminée.
- `preview_field()` et `preview_block()` : un clic dans l'aperçu mène au champ ; écrits dans les aperçus seulement.
- Des vérifications de la page dans le panneau : `phil/accessibility-check` s'il est installé, la longueur du titre, et
  celles de l'application par `PreviewCheck`. Une vérification qui lève une exception est journalisée et énumérée :
  l'aperçu reste.
- Un cadre dont la politique n'exécute aucun script, et des bornes sur la saisie et la page.
- Les boutons et la liste du panneau dessinés avec les recettes `button` et `select` de `phil/ux-kit-bundle`.
- La recette Flex `recipe/0.1` : le bundle enregistré, ses options et ses routes sous `/admin/_preview`, et les étapes qui
  restent.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
