<!-- phil-dev source-sha256=1b023016f108c4e76a6f2c772041c70d0bd18da28cbc330b8bfd15f995280a67 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mentoring-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `MentoringPrivacy` se joint aux demandes d'une personne
  : l'export de ses profils, de ses mentorats sans le nom de l'autre personne et des notes qu'elle a écrites, et leur
  effacement, qui rapporte que les mentorats clos restent. `Mentoring::export()` donne les mêmes données à une
  application qui ne l'a pas.

### Modifié

- **Rupture** : `NoteRepositoryInterface` gagne `writtenBy()` : votre propre stockage la réalise.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Program`, `Profile`, `Mentorship`, `Meeting` et `Note`, mappés par attributs dans Doctrine, moments en UTC ; les
  personnes sont des identifiants, jamais des adresses courriel.
- Des profils par rôle et par programme : sujets, langues et capacité d'un mentor, normalisés et bornés ; un profil
  fermé n'est ni suggéré ni proposé.
- `Matcher` et `Suggestion` : mentors classés par sujets partagés, puis charge, puis identifiant, avec les critères
  partagés pour raisons ; au plus 1 000 candidats lus.
- `Mentoring::propose()` sous le verrou du profil du mentoré puis du mentor : capacité du mentor et un seul mentorat
  par mentoré et programme respectés, paire proposée deux fois rendue ; `MentoringRefused` avec une `RefusalReason`.
- Acceptation par les deux personnes, refus, entente d'objectifs, de fréquence et de fin, objectifs atteints,
  rencontres consignées et prochaine échéance.
- Notes privées par défaut ou partagées, lues par une requête qui écarte les notes privées de l'autre personne.
- Complétion, retrait, et `forget()`, qui retire les mentorats en cours d'une personne et supprime ses notes et ses
  profils.
- Des événements qui ne portent que des identifiants, de `MentorshipProposed` à `MentorshipWithdrawn`.
- Les options `max_mentees` et `max_suggestions`, la recette Flex, et le banc d'une suggestion à sa borne.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
