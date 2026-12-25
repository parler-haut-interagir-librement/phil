<!-- phil-dev source-sha256=c58fcf963bd5b206e218f86961cb384e6b84de5f3a491afdeefac06f61c5d318 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `ShoppableImage` | Une image, son texte de remplacement, sa taille et ses points dans l'ordre de lecture. |
| `Hotspot` | Un objet de l'image qui mène à un produit, nommé par son SKU. |
| `Position` | L'endroit d'un point, en centièmes de pour cent de l'image ; `percent()` reçoit des pourcentages. |
| `ProductCard` | Le nom d'un produit, l'adresse de sa page, son prix mis en forme et son formulaire d'ajout au panier. |
| `AddToCart` | L'adresse où ce formulaire est envoyé, et ses champs cachés. |
| `ProductCards` | L'interface qui donne les cartes des SKU d'une image. |
| `InMemoryProductCards` | Des cartes de produits données une fois. |
| `ShoppableImageRenderer` | Écrit le HTML d'une image : boutons, fenêtres surgissantes natives et liste des produits. |
| `ShoppableImageLabels` | Les mots qu'ajoute le moteur de rendu, en anglais, en français ou traduits par l'application. |
| `Editor\EditedImage` | Une image dans l'éditeur, avec des points à placer ou à corriger. |
| `Editor\HotspotDraft` | Un point tel que ses champs ont été saisis, avec ses problèmes. |
| `Editor\HotspotProblem` | Pourquoi des points envoyés ne peuvent pas être gardés. |
| `Editor\HotspotEditorRenderer` | Écrit les champs qui placent les points d'une image. |
| `Editor\SubmittedHotspots` | Lit ce qu'envoie l'éditeur : des points valides, ou des brouillons à montrer de nouveau. |
| `Editor\EditorLabels` | Les mots de l'éditeur, en anglais, en français ou traduits par l'application. |
| `Exception\InvalidShoppableImage` | Une image, un point ou une carte qui ne peut pas être montré tel quel. |

| Contrôleur Stimulus | Rôle |
|---|---|
| `phil--shoppable-images--hotspots` | Place les boutons sur l'image, et chaque carte à côté de son bouton. |
| `phil--shoppable-images--editor` | Ajoute, glisse, déplace et réordonne les points de l'éditeur. |
