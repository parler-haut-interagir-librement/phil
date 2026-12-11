# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who creates, sees and edits albums | Name your own `Phil\GalleryBundle\Application\Contract\GalleryPolicy` in `policy` |
| Say who took part in an event | Name your own `Phil\GalleryBundle\Application\Contract\EventParticipants` in `participants` |
| Name the photos of a smart album's terms another way | Alias `Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms` to a `PhotoTerms` of your own |
| Screen contributions another way | Alias `Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions` to a `ContributionScreen` of your own |
| Keep albums elsewhere | Alias `Phil\GalleryBundle\Domain\Repository\GalleryRepository` to your own service |
| Show a page your own way | Read `GalleryPages`; `assets/src/viewer.js` exports the computations of the viewer |
