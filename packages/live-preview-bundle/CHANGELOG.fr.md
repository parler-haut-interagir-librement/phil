<!-- phil-dev source-sha256=01c699daf4bd89273f6fd04376276189884a1d9024a5936d0e89a4b2ad7ae7ed -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/live-preview-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement
public du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## 0.1.0-alpha - 2026-12-29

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
