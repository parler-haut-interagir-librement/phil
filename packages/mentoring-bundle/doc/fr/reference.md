<!-- phil-dev source-sha256=f3fb582d9145169e4ed25e6657663886493c72c01d825ba8e47da86c2fd0a82e -->
# Référence

Chaque type public du paquet et son rôle.

| Type | Rôle |
|---|---|
| `Phil\MentoringBundle\PhilMentoringBundle` | Le bundle : sa configuration `phil_mentoring`, ses services et son mapping Doctrine. |
| `Application\Mentoring` | Le service : programmes, profils, suggestions, propositions, ententes, rencontres, notes, clôture et oubli. |
| `Application\Matcher` | Classe les mentors pour un mentoré selon leurs critères déclarés. |
| `Application\Suggestion` | Un mentor suggéré, avec les sujets et langues partagés, la charge et les places restantes. |
| `Application\Exception\MentoringRefused` | Une requête que les règles refusent, avec sa `RefusalReason`. |
| `Application\Exception\NotFound` | Un programme, un profil ou un mentorat qui n'existe pas. |
| `Domain\Model\Program` | Un programme de mentorat. |
| `Domain\Model\Profile` | Les critères déclarés d'une personne dans un programme, comme mentor ou mentoré. |
| `Domain\Model\Mentorship` | Un mentor et un mentoré : proposition, acceptation, entente, clôture. |
| `Domain\Model\Meeting` | Une rencontre tenue. |
| `Domain\Model\Note` | Une note, partagée ou privée. |
| `Domain\Model\Participant` | Les vérifications de l'identifiant d'une personne. |
| `Domain\Status\Role` | Mentor ou mentoré. |
| `Domain\Status\MentorshipStatus` | Proposé, actif, complété, retiré ou refusé. |
| `Domain\Status\Visibility` | Partagée ou privée. |
| `Domain\Status\RefusalReason` | Pourquoi une requête est refusée. |
| `Domain\Exception\InvalidMentoring` | Une valeur hors bornes, ou un changement que l'état ne permet pas. |
| `Domain\Contract\*RepositoryInterface` | Les ports où les entités sont gardées. |
| `Domain\Event\*` | Les événements : `MentorshipProposed`, `MentorshipStarted`, `MentorshipDeclined`, `GoalReached`, `MeetingRecorded`, `SharedNoteAdded`, `MentorshipCompleted`, `MentorshipWithdrawn`. |
| `Infrastructure\Doctrine\Doctrine*Repository` | Les adaptateurs Doctrine des ports. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Privacy\MentoringPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'une personne, module `mentoring`. |
