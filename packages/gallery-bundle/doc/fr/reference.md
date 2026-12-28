<!-- phil-dev source-sha256=ad749444dd4ca30454d7ca468ba6f14048c52ab10db182d459366dd1ba5a8a15 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\GalleryBundle\PhilGalleryBundle` | Le bundle : sa configuration `phil_gallery` et ses services. |
| `Phil\GalleryBundle\Application\Galleries` | Ce que font les éditeurs : albums, photos, règles intelligentes, couvertures et liens de partage ; un service public. |
| `Phil\GalleryBundle\Application\Contributions` | Les photos que les membres ajoutent à un album qui leur est ouvert, retenues pour approbation ; un service public. |
| `Phil\GalleryBundle\Application\GalleryPages` | Les albums listés, ceux d'un événement, les photos d'un album et ce qui y attend ; un service public. |
| `Phil\GalleryBundle\Application\GalleryMaintenance` | L'effacement d'un compte ; un service public. |
| `Phil\GalleryBundle\Application\GalleryDesk` | Ce que partagent les services : albums et photos trouvés pour qui agit, médias vérifiés, l'horloge, le plus de photos d'un album. |
| `Phil\GalleryBundle\Application\AlbumPage` | Une page des photos d'un album, avec le total. |
| `Phil\GalleryBundle\Application\PhotoView` | Une photo avec son média et le texte lu à sa place. |
| `Phil\GalleryBundle\Application\CaptureDate` | L'instant où une photo a été prise, tiré de son EXIF. |
| `Phil\GalleryBundle\Application\Contract\GalleryPolicy` | Qui crée des albums, qui voit et modifie chacun. |
| `Phil\GalleryBundle\Application\Contract\EventParticipants` | Qui a pris part à un événement. |
| `Phil\GalleryBundle\Application\Contract\PhotoTerms` | Les photos que nomment les termes d'un album intelligent. |
| `Phil\GalleryBundle\Application\Contract\ContributionScreen` | Lit une contribution avant qu'un éditeur la voie, et peut la refuser. |
| `Phil\GalleryBundle\Application\Exception\AlbumNotFound` | Aucun album avec cet identifiant, ou aucun que le visiteur voit. |
| `Phil\GalleryBundle\Application\Exception\PhotoNotFound` | Aucune photo avec cet identifiant, ou aucune que le membre modifie. |
| `Phil\GalleryBundle\Application\Exception\AccessDenied` | Un membre qui voit un album sans pouvoir le changer, ou en créer un. |
| `Phil\GalleryBundle\Application\Exception\ContributionRefused` | Une contribution que l'album ne prend pas de ce membre, ou que son filtre a refusée. |
| `Phil\GalleryBundle\Domain\Model\Album` | Un album, ordinaire ou intelligent, et qui le voit et y ajoute. |
| `Phil\GalleryBundle\Domain\Model\Photo` | Une photo d'un album, sa place, sa légende, son texte de remplacement, l'instant de sa prise et son statut. |
| `Phil\GalleryBundle\Domain\ValueObject\SmartRule` | Ce que rassemble un album intelligent : étiquettes, catégories, période. |
| `Phil\GalleryBundle\Domain\Visibility` | Public, membres ou privé. |
| `Phil\GalleryBundle\Domain\ContributionPolicy` | Fermé, membres ou participants. |
| `Phil\GalleryBundle\Domain\PhotoStatus` | En attente, publiée ou masquée. |
| `Phil\GalleryBundle\Domain\Values` | Les règles des valeurs que garde la galerie. |
| `Phil\GalleryBundle\Domain\Repository\GalleryRepository` | Où sont gardés albums et photos. |
| `Phil\GalleryBundle\Domain\Exception\GalleryException` | Toutes les exceptions du bundle. |
| `Phil\GalleryBundle\Domain\Exception\InvalidGallery` | Une valeur qu'un album, une photo ou une règle ne peut prendre, ou un changement que son état refuse. |
| `Phil\GalleryBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\GalleryBundle\Infrastructure\Doctrine\DoctrineGalleryRepository` | Albums et photos dans Doctrine. |
| `Phil\GalleryBundle\Infrastructure\Memory\InMemoryGalleryRepository` | Albums et photos gardés par un seul processus. |
| `Phil\GalleryBundle\Infrastructure\Policy\ConfiguredGalleryPolicy` | La politique de la configuration. |
| `Phil\GalleryBundle\Infrastructure\Calendar\CalendarEventParticipants` | Les participants d'un événement, tirés des présences de phil/calendar-bundle. |
| `Phil\GalleryBundle\Infrastructure\Taxonomy\TaxonomyPhotoTerms` | Les photos étiquetées et classées par phil/taxonomy-bundle. |
| `Phil\GalleryBundle\Infrastructure\Moderation\ModeratedContributions` | Les contributions filtrées par phil/moderation-bundle. |
| `Phil\GalleryBundle\Infrastructure\Moderation\GalleryModerationTarget` | Les photos dans la file de modération, comme `gallery.photo`. |
| `Phil\GalleryBundle\Infrastructure\Privacy\GalleryPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'un membre, module `gallery`. |
| `Phil\GalleryBundle\Infrastructure\Twig\GalleryExtension` | `gallery_images()`, les images de la recette `Gallery` de phil/ux-kit-bundle. |
| `Phil\GalleryBundle\Infrastructure\DependencyInjection\OptionalIntegrationsPass` | Retire chaque intégration dont le bundle n'est pas activé. |

Le contrôleur Stimulus se trouve dans `assets/src/gallery_viewer_controller.js` ; `assets/src/viewer.js` exporte
`SWIPE`, `stepFrom()`, `swipeStep()` et `positionText()`.
