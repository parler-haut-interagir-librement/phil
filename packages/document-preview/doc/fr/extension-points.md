<!-- phil-dev source-sha256=bc117d0e1ca7f1a532e5f11cf72de9ba2b554de9ce81a4b084b312491ac2397c -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Écrire l'aperçu dans une autre langue | Passez vos propres `PreviewLabels` à `DocumentPreviewRenderer` : le texte du lien avec `{title}` et `{details}`, le message, quatre unités, un séparateur décimal, le texte d'une image de page avec `{page}` et `{title}`, et le texte du bouton |
| Convertir ou dessiner avec un autre outil | Implémentez `Preview\PreviewGenerator` ; rendez un `GeneratedPreview` ou levez `PreviewFailed` |
| Garder les aperçus ailleurs, à côté des médias d'une médiathèque | Implémentez `Preview\PreviewStore` ; nommez les fichiers avec `StoredPreview::named()` et `StoredPreview::files()`, ne lisez que les noms que tient un aperçu, et gardez un aperçu en entier ou pas du tout |
| Servir les fichiers de l'aperçu | Donnez à `PreviewAssets::of()` la fermeture qui fait du nom d'un fichier son adresse |
| Régler la conversion | Donnez à `GotenbergPreviewGenerator` ses `LibreOfficeOptions` |
| Choisir les pages dessinées | Donnez à `DocumentPreviews` ses `ThumbnailOptions` |
| Dessiner le document là où le navigateur ne le peut pas | Donnez à `DocumentPreviewRenderer` l'adresse du worker de PDF.js et inscrivez le contrôleur Stimulus du paquet |
| Dimensionner la visionneuse | Écrivez le CSS des classes `document-preview`, comme le montre [Utilisation](usage.md) |
