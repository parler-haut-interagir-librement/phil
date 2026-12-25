<!-- phil-dev source-sha256=18cc6238d8ec93d70693c14337cea619e8ba3db17eaa0abd8b18676c2f4cc276 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de la version 1.0. D'ici là, une version
mineure peut les changer, et son journal des modifications dit comment.

## Les ports que l'application donne

| Port | Sans lui |
|---|---|
| `Phil\Listings\Contract\BlockList` | Obligatoire : qui a bloqué qui |
| `Phil\Listings\Contract\MemberAges` | Obligatoire : l'âge d'un membre |
| `Application\Contract\SuspendedMembers` | Aucun membre n'est suspendu |

## Les ports qui ont un adaptateur

Donnez un alias pour remplacer celui du bundle.

| Port | Adaptateur |
|---|---|
| `Application\Contract\PhotoStore` | `MediaPhotoStore` : `phil/media-bundle` |
| `Application\Contract\HandoverEvents` | `CalendarHandoverEvents`, quand `phil/calendar-bundle` est enregistré ; sans adaptateur, aucune annonce ne nomme un événement |
| `Domain\Contract\AdRepository`, `Domain\Contract\AdResponseRepository` | Doctrine ORM |

Un `PhotoStore` à vous retire les métadonnées des photos avant que quelqu'un les reçoive : une photo prise à la maison
contient sa position. Une photo refusée, trop lourde par exemple, lance `InvalidAd` avec le
problème `invalid_photo`.

## Événements

Chacun contient des identifiants, jamais un texte écrit par un membre sauf le motif de la modération, et part une fois le
changement écrit. Le bundle n'envoie aucun message : l'application le fait, sur ces événements.

| Événement | Quand |
|---|---|
| `AdPublished` | L'annonce est montrée à tout le monde : pour la première fois, approuvée, relancée, ou prolongée une fois expirée |
| `AdAwaitsReview` | Elle attend la modération ; `reported` dit que des signalements l'ont cachée |
| `AdRejected` | La modération l'a refusée, ou supprimée : `removed` |
| `AdExpiresSoon` | Elle expire bientôt, et peut encore être prolongée |
| `AdClosed` | Son auteur l'a fermée, avec le résultat, `outcome` |
| `ResponseReceived` | Un membre a répondu |
| `ResponseAccepted` | L'auteur a accepté : mettez les deux en contact |
| `ResponseDeclined` | L'auteur a refusé, ou l'annonce a fermé : `reason` |
| `ResponseWithdrawn` | Le membre a retiré sa réponse |

`ResponseAccepted` dit, pour l'auteur et pour le membre, si c'est leur premier contact par les annonces : le moment de
leur montrer `_fraud.html.twig`, ou d'en envoyer le texte.

## Gabarits

Remplacez-en un sous `templates/bundles/PhilClassifiedsBundle/`. Le commentaire en haut de chacun dit ce qu'il reçoit.
Twig échappe tout texte écrit par un membre : un gabarit qui en imprime un avec le filtre `raw` le laisse écrire dans la
page.

| Gabarit | Ce qu'il montre |
|---|---|
| `_ad.html.twig` | Une annonce, avec ses photos, ses champs, son lieu, son événement et ses lieux publics |
| `_card.html.twig` | Une annonce dans une liste |
| `_photo.html.twig` | Une photo |
| `_handover.html.twig` | L'événement, et quand l'auteur y est |
| `_places.html.twig` | Les lieux publics d'une annonce, ou tous ceux du site |
| `_notice.html.twig` | L'avertissement d'une catégorie, avec la liste officielle des rappels |
| `_fraud.html.twig` | Les fraudes courantes |

Ils utilisent ces fonctions et ces filtres : `classified_category(ad)`, `classified_fields(ad)`,
`classified_photos(ad, limit)`, `classified_covers(ads)`, `classified_places(ad)`, `classified_locale()`,
`price|classified_price` et `handover|classified_hours`.

## Vie privée

Avec `phil/privacy-bundle`, une demande d'accès exporte les annonces d'un membre, les réponses envoyées et les titres des
annonces signalées. Une demande d'effacement supprime ses annonces, avec leurs photos et les réponses reçues, et les
réponses envoyées ; elle oublie aussi quelles annonces le membre a signalées.
Sans lui, `AdUpkeep::delete()` supprime les annonces que l'application lui donne.
