<!-- phil-dev source-sha256=31242f8a6ff6feddfbb43f944435d27e549218984d1cd95122a52ff725d4fe37 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Ranger les renseignements | Garder `AccessibilityInfoJson::encode()` dans une colonne JSON, à côté du lieu ou de l'événement |
| Ranger les photos et le plan | Garder les fichiers dans l'application, et passer leurs références à `Photo::of()` et à `withLayout()` |
| Publier la page | Rendre les renseignements avec les gabarits et la langue de l'application, d'après les valeurs de `Feature` |
| Publier des données structurées | Mettre `View\SchemaOrg::amenityFeatures()` dans l'`amenityFeature` du JSON-LD du lieu |
| Suivre ce qui manque | Montrer `gaps()` à l'organisateur, avec chaque article, jusqu'à `isComplete()` |
| Annoncer une interruption | Ajouter une `Disruption` dès qu'elle est connue ; montrer `currentDisruptions()` sur la page et aux portes |
| Demander leurs besoins aux visiteurs | Leur répondre avec `answer()` ; garder les besoins, données personnelles, le temps de la visite seulement |
| Exporter vers OpenStreetMap | Traduire `Level` en `wheelchair=*` et les toilettes en `toilets:wheelchair=*`, dans l'application |
