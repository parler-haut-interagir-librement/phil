<!-- phil-dev source-sha256=8446648525677f25779032f4b760c4d6cfc4e7481612b4c173b2f56db66bd5da -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui crée, voit et modifie les albums | Nommez votre propre `Phil\GalleryBundle\Application\Contract\GalleryPolicy` dans `policy` |
| Dire qui a pris part à un événement | Nommez votre propre `Phil\GalleryBundle\Application\Contract\EventParticipants` dans `participants` |
| Nommer autrement les photos des termes d'un album intelligent | Créez un alias de `Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms` vers votre propre `PhotoTerms` |
| Filtrer autrement les contributions | Créez un alias de `Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions` vers votre propre `ContributionScreen` |
| Garder les albums ailleurs | Créez un alias de `Phil\GalleryBundle\Domain\Repository\GalleryRepository` vers votre propre service |
| Montrer une page à votre façon | Lisez `GalleryPages` ; `assets/src/viewer.js` exporte les calculs de la visionneuse |
