<!-- phil-dev source-sha256=4bc300acf71a872dc50f2d6e1afb612872dbd2e56612a1cb125d87de636c8b20 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/live-preview-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Sécurité

- Refuse `phil/accessibility-check` avant la 0.1.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Corrigé

- La suite du navigateur s'exécute sans réglage : elle a Turbo dans son propre fichier de verrouillage npm, et
  `PHIL_TURBO_JS` ne sert plus qu'à nommer une autre version à essayer.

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
