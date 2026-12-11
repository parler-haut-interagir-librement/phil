<!-- phil-dev source-sha256=0adca007efcce69fcdf2d407442bf65c6034f29ac5cd60bec7464f901d614402 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Donner le programme aux écrans | Implémenter `ProgrammeSource`, d'ordinaire depuis l'horaire frab lu par `FrabReader` et gardé jusqu'à ce qu'il change |
| Donner les postes aux écrans | Implémenter `PostSource`, depuis phil/shifts par `RosterPosts` ou depuis les données de l'application |
| Dire quels noms de bénévoles un écran peut montrer | Implémenter `VolunteerNames`, d'après le consentement des membres |
| Donner les annonces aux écrans | Implémenter `AnnouncementSource` |
| Prévenir les écrans autrement que par Mercure | Implémenter `ScreenUpdates`, et n'envoyer que la version et l'heure de rafraîchissement |
| Traduire les écrans | Passer un `ScreenTexts` avec les mots du traducteur de l'application |
