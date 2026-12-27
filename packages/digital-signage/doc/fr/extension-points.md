<!-- phil-dev source-sha256=feac1c6de60e7ced6cae9798ca1aab139f383f72b883c352a6efe521c54ebf43 -->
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
| Garder l'heure de la dernière demande de chaque écran | Implémenter `ScreenContacts`, sur une table que partagent les serveurs web et les workers |
| Prévenir l'équipe d'un écran qui se tait | Implémenter `ScreenAlerts`, et envoyer le message par une file |
| Traduire les écrans | Passer un `ScreenTexts` avec les mots du traducteur de l'application |
