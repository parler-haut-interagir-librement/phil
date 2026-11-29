<!-- phil-dev source-sha256=0904e059a563c257166843d99e7c2be3bd18caad2c92a2317a5989306168171d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mentoring-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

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
