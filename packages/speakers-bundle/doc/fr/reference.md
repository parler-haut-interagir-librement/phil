<!-- phil-dev source-sha256=a91278b4745562ecb3ad13f867ebb998fc757165c7a1c0a799dd6d0b16ee5e50 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont sous `Phil\SpeakersBundle`.

| Type | Rôle |
|---|---|
| `PhilSpeakersBundle` | Le bundle : sa configuration `phil_speakers`, ses services et son mappage Doctrine. |
| `Application\Speakers` | Crée, trouve, change, publie et efface les présentateurs. |
| `Application\SpeakerEvents` | Les événements, leur retrait, les personnes invitées, leurs disponibilités et leur biographie pour un événement. |
| `Application\Talks` | Les conférences, leurs présentateurs, heure, salle, publication, et les notes des salles. |
| `Application\TalkSlides` | Ajoute, lit et retire les diapositives. |
| `Application\SlidesType` | Les fichiers de diapositives acceptés : PDF, PowerPoint, OpenDocument. |
| `Application\AvailabilityPlanner` | Les moments communs des personnes d'une conférence, et les conflits d'un événement. |
| `Application\SpeakerLinks` | Émet, envoie, ouvre et révoque les liens personnels. |
| `Application\SpeakerSpace` | Ce que fait une personne par son lien. |
| `Application\Feedbacks` | Prend, retrouve et oublie les avis d'une personne. |
| `Application\AttendeeMessages` | Envoie le message d'une personne aux inscrits ; retire les vieux. |
| `Application\SpeakerPages` | La page publique d'une personne, et les présentateurs d'un programme. |
| `Application\Attendee` | Une personne inscrite à une conférence. |
| `Application\Contract\AttendeeDirectory` | Port : qui est inscrit à une conférence. |
| `Application\Contract\AttendeeIdentity` | Port : qui donne son avis. |
| `Application\Contract\MemberProfiles` | Port : le profil public d'un compte. |
| `Application\Contract\SlideStorage` | Port : où les fichiers des diapositives sont gardés. |
| `Application\Contract\SlideInspector` | Port : si un fichier est accepté. |
| `Application\Message\SendSpeakerLink` | Message Messenger : envoyer un lien personnel. |
| `Application\Message\SendRequestedLinks` | Message Messenger : renvoyer les liens d'une adresse, si elle est connue. |
| `Application\Message\AnnounceToAttendees` | Message Messenger : remettre un message aux inscrits. |
| `Application\Message\SendToAttendee` | Message Messenger : l'envoyer à une personne inscrite. |
| `Application\View\SpaceView` | L'espace d'une personne à un événement. |
| `Application\View\SpaceTalk` | Une conférence dans cet espace. |
| `Application\View\SpeakerPage` | La page publique d'une personne. |
| `Application\View\PublicTalk` | Une conférence publiée sur cette page. |
| `Application\View\ProgrammeSpeaker` | Une personne telle que la nomme un programme. |
| `Application\View\CommonAvailability` | Les moments communs, et qui n'a pas répondu. |
| `Application\View\ScheduleConflict` | Une conférence à un moment qui ne convient pas à une personne. |
| `Domain\Model\Speaker` | Une personne qui présente, dans `phil_speakers_speaker`. |
| `Domain\Model\SpeakerEvent` | Un événement, dans `phil_speakers_event`. |
| `Domain\Model\Participation` | Une personne à un événement, dans `phil_speakers_participation`. |
| `Domain\Model\Talk` | Une conférence, dans `phil_speakers_talk`. |
| `Domain\Model\TalkSpeaker` | Une personne d'une conférence, dans `phil_speakers_talk_speaker`. |
| `Domain\Model\Slides` | Des diapositives, dans `phil_speakers_slides`. |
| `Domain\Model\RoomNote` | La note d'une salle, dans `phil_speakers_room_note`. |
| `Domain\Model\Feedback` | Un avis, dans `phil_speakers_feedback`. |
| `Domain\Model\AttendeeMessage` | Un message aux inscrits, dans `phil_speakers_message`. |
| `Domain\Model\MessageDelivery` | À qui un message est parti, dans `phil_speakers_delivery`. |
| `Domain\ValueObject\EventRemains` | Ce qu'un événement laisse à nettoyer une fois ses lignes parties. |
| `Domain\ValueObject\SpeakerProfile` | Ce qu'une personne dit d'elle-même. |
| `Domain\ValueObject\ProfileLink` | Une adresse Web avec son texte. |
| `Domain\ValueObject\AvailabilityWindows` | Des plages de disponibilité : jointes, croisées, retranchées. |
| `Domain\Enum\SlidesAudience` | Qui ouvre les diapositives : les présentateurs ou tous. |
| `Domain\Enum\Refusal` | Pourquoi une valeur ou une demande est refusée, et sa clé de traduction. |
| `Domain\Exception\SpeakersException` | Toute exception du paquet. |
| `Domain\Exception\InputRefused` | Un refus, avec son `Refusal`. |
| `Domain\Exception\NotFound` | Ce qui est demandé n'existe pas, ou n'est pas ouvert à qui demande. |
| `Domain\Contract\SpeakerRepository` | Port : où sont gardés les présentateurs ; Doctrine par défaut. |
| `Domain\Contract\SpeakerEventRepository` | Port : où sont gardés les événements ; Doctrine par défaut. |
| `Domain\Contract\ParticipationRepository` | Port : où sont gardés les personnes de chaque événement ; Doctrine par défaut. |
| `Domain\Contract\TalkRepository` | Port : où sont gardés les conférences, leurs présentateurs, diapositives et notes de salle ; Doctrine par défaut. |
| `Domain\Contract\FeedbackRepository` | Port : où sont gardés les avis ; Doctrine par défaut. |
| `Domain\Contract\MessageRepository` | Port : où sont gardés les messages et leurs envois ; Doctrine par défaut. |
| `Infrastructure\Storage\FilesystemSlideStorage` | Garde les fichiers de diapositives dans un dossier. |
| `Infrastructure\Scan\UploadScanInspector` | Les analyse avec `phil/upload-scan`. |
| `Infrastructure\Profiles\PublicProfiles` | Le profil public d'un membre dans `phil/profiles-bundle`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Donne aux clés une collation binaire sur MySQL et MariaDB. |
| `Infrastructure\Security\SignedInAttendee` | L'utilisateur connecté, comme auteur d'un avis. |
| `Infrastructure\Privacy\SpeakersPrivacy` | Export et effacement pour `phil/privacy-bundle`, module `speakers`. |

Les événements de `Domain\Event` sont dans les [points d'extension](extension-points.md).

## Services

| Service | Présent |
|---|---|
| `Speakers` | Toujours |
| `SpeakerEvents` | Toujours |
| `Talks` | Toujours |
| `TalkSlides` | Toujours |
| `AvailabilityPlanner` | Toujours |
| `SpeakerPages` | Toujours |
| `AttendeeMessages` | Toujours |
| `SpeakerLinks`, `SpeakerSpace` | Avec `links.keys` |
| `Feedbacks` | Avec `feedback.key` |

Tous sont publics, sous `Phil\SpeakersBundle\Application`.
