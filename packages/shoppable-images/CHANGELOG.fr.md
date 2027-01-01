<!-- phil-dev source-sha256=5520374e00f771c793cffc0b80c6c03555196c3f44b7b83e266bba1d4bd1459d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/shoppable-images` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Corrigé

- Sur un téléphone, une carte garde sa hauteur quand les barres du navigateur vont et viennent : elle est mesurée en
  `svh`, comme les panneaux de `phil/ux-css`, et non plus en `dvh`.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- Les images achetables : `ShoppableImage`, ses `Hotspot` placés à une `Position` en centièmes de pour cent de
  l'image, et `InvalidShoppableImage` pour ce qui ne peut pas être montré ; au plus 50 points par image et
  64 caractères par SKU.
- `ProductCard` : le nom d'un produit, l'adresse de sa page et son prix mis en forme ; seulement des adresses `http(s)`
  et des chemins du site, sans caractère de contrôle.
- `AddToCart` : un formulaire sur la carte et dans la liste des produits, qui envoie un produit au panier de
  l'application, à un chemin du site seulement.
- `ProductCards`, l'interface que l'application implémente, et `InMemoryProductCards`.
- `ShoppableImageRenderer` : un bouton par point, nommé par son produit, qui ouvre sa carte dans une fenêtre
  surgissante native, et la liste des produits sous l'image en repli ; chaque texte échappé, et les positions dans
  des data-attributs, pour une Content-Security-Policy sans `unsafe-inline`.
- `ShoppableImageLabels` : les mots qu'ajoute le moteur de rendu, en anglais et en français.
- Le contrôleur Stimulus `hotspots`, qui place les boutons sur l'image et chaque carte à côté de son bouton, et sa
  feuille de style, aux cibles d'au moins 24 pixels.
- L'éditeur des points : `HotspotEditorRenderer`, `EditedImage`, `HotspotDraft`, `HotspotProblem`, `SubmittedHotspots`
  et `EditorLabels`, en anglais et en français ; de simples champs sans JavaScript, et le contrôleur Stimulus `editor`
  pour les repères, déplacés au pointeur ou avec les flèches.
- La documentation dans `doc/`, en anglais et en français.
