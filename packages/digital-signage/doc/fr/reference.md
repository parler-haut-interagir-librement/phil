<!-- phil-dev source-sha256=a8f506f1700e53387b5436ea48f1fcdf275e8758444e9d52dadf1bb239e66088 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Frab\FrabReader` | Lit un horaire frab, XML ou JSON, dans des bornes |
| `Programme\Programme` | Le titre et le fuseau de la conférence, ses salles et ses présentations par début ; le prochain changement |
| `Programme\Talk` | Un événement du programme : salle, début, fin, titre, sous-titre, piste, type, langue, intervenants |
| `Programme\NowAndNext` | La présentation en cours et la suivante, par salle |
| `Programme\RoomNow` | Ce qu'une salle présente maintenant et ensuite |
| `Coverage\Post` | Un poste à combler : fenêtre, places, comblées, critique, lieu, noms montrés |
| `Coverage\PostStatus` | `Filled`, `Missing`, `Critical` |
| `Coverage\CoverageBoard` | Les postes en cours et ceux à combler à un instant ; le prochain changement |
| `Coverage\Coverage` | Les postes en cours et ceux à combler, avec le nombre de places manquantes |
| `Coverage\VolunteerNames` | Les noms, donnés par l'application, des bénévoles qu'un écran peut montrer |
| `Shifts\RosterPosts` | Lit les listes de phil/shifts comme des postes |
| `Announcement\Announcement` | Un message pour les écrans, avec sa priorité, sa fenêtre et ses écrans |
| `Announcement\Priority` | `Normal`, `Urgent` |
| `Announcement\AnnouncementBoard` | Les annonces d'un écran à un instant, les urgentes d'abord ; le prochain changement |
| `Screen\Screen` | Un écran : identifiant, titre, zones, salles, fuseau, anticipation |
| `Screen\Zone` | `Clock`, `Programme`, `OnDuty`, `MissingShifts`, `Announcements` |
| `Screen\ScreenComposer` | Fait l'instantané d'un écran depuis ses sources |
| `Screen\Snapshot` | Ce qu'un écran montre à un instant, son heure de rafraîchissement et sa version ; `toArray()` |
| `Screen\ScreenBroadcaster` | Prévient chaque écran quand sa version a changé |
| `Screen\ProgrammeSource` | Le programme de l'application |
| `Screen\PostSource` | Les postes de l'application |
| `Screen\AnnouncementSource` | Les annonces de l'application |
| `Screen\ScreenUpdates` | Prévient un écran que son contenu a changé |
| `Mercure\MercureScreenUpdates` | `ScreenUpdates` par un hub Mercure ; le sujet et l'adresse d'abonnement d'un écran |
| `Pwa\ScreenPrecache` | Les pages des écrans dans la liste de précache de phil/pwa-bundle |
| `Watch\ScreenWatch` | Garde la dernière demande de chaque écran, et prévient l'équipe une fois d'un écran qui se tait |
| `Watch\ScreenContact` | Un écran, sa dernière demande et son état à l'instant de la vérification |
| `Watch\ContactState` | `Responding`, `Silent`, `Never` |
| `Watch\ScreenContacts` | Le stockage des dernières demandes, par l'application |
| `Watch\InMemoryScreenContacts` | Les dernières demandes en mémoire, pour les tests et un processus unique |
| `Watch\ScreenAlerts` | Le canal de l'application vers l'équipe |
| `Rendering\ScreenPage` | Écrit le `<main>` de la page d'un écran |
| `Rendering\ScreenTexts` | Les mots et le format d'heure de la page |
| `Exception\DigitalSignageException` | Toute exception du paquet |
| `Exception\InvalidProgramme` | Un horaire frab refusé |
| `Exception\InvalidSignage` | Un écran, un poste ou une annonce construit hors de ses bornes |

## Le contrôleur Stimulus

| Contrôleur | Rôle |
|---|---|
| `phil--digital-signage--screen` | Recharge la page à l'échéance ou sur avis, fait avancer l'horloge, affiche l'avis hors ligne |

Ses valeurs : `version`, `generatedAt`, `refreshAt`, `timeZone`, `language`, `updatesUrl` et `staleAfter`, en
secondes, 120 par défaut. Ses cibles : `status` et `clock`.
