<!-- phil-dev source-sha256=a7a7746285b16f5ff227990ef20f225286d1177917b13b4b51ad52c80066171a -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Point | Comment |
|---|---|
| Où sont gardés programmes, profils, mentorats, rencontres et notes | Implémentez `Domain\Contract\ProgramRepositoryInterface`, `ProfileRepositoryInterface`, `MentorshipRepositoryInterface`, `MeetingRepositoryInterface` et `NoteRepositoryInterface` et faites-en des alias ; `ProfileRepositoryInterface::exclusively()` doit faire passer les requêtes sur un même profil l'une après l'autre, le profil relu |
| Réagir à un changement | Écoutez les événements de `Domain\Event` : réservez les rencontres, envoyez rappels et notifications, demandez le bilan sur `MentorshipCompleted` |
| Qui peut agir pour qui | Vérifiez-le avant d'appeler `Mentoring` : le service vérifie seulement que la personne qui agit est le mentor ou le mentoré |
| Des règles propres à l'application | Vérifiez-les avant `Mentoring::propose()` : un niveau, un service, une adhésion |
| Ce qu'un programme ou un profil ajoute | Les tables de l'application, par les identifiants du programme et du profil |
| Les mots des refus | Traduisez `RefusalReason` par sa valeur dans les traductions de l'application ; `message()` donne l'anglais |
| La capacité et les suggestions | Les options `max_mentees` et `max_suggestions` |
| L'horloge | Le service `clock` : le bundle ne lit jamais l'heure lui-même |
