<!-- phil-dev source-sha256=f91142f4bffcf902229128ce50ec66ebf704e867c1a5e6d5a54aeefbded64d2e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/mentoring-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y
a rien à exécuter.

### Ajouté

- L'export d'un participant donne ses rencontres, le temps qu'une entente fixe entre deux, et le jour où elle finit.
- Les mentorats de l'export ont un identifiant, par lequel ses rencontres et ses notes nomment le leur : une note ne
  disait pas de quel mentorat elle parlait.

### Modifié

- **Rupture** : `MentorshipRepositoryInterface` et `MeetingRepositoryInterface` gagnent `involving()` : un dépôt écrit
  par vous les implémente.
- Les mentorats de l'export viennent dans l'ordre où ils ont été proposés, le plus ancien d'abord.
- Le rapport d'effacement dit que les rencontres survivent, avec les mentorats clos auxquels elles appartiennent.

### Corrigé

- L'effacement d'un participant retire tous ses mentorats en cours, et son export donne tous ses mentorats. Les deux
  lisaient les 1 000 proposés en dernier, clos compris : un plus ancien encore actif manquait à l'export et restait actif
  après l'effacement, même redemandé.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit, ne change, n'exporte ni n'efface plus les profils, les mentorats et les notes
  d'`Ann`, privées comprises : ces colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les
  accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un participant n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des espaces finales,
  que `utf8mb4_bin` ignore : enregistrer le profil du second des deux lève la `UniqueConstraintViolationException` de
  Doctrine.

## 0.2.0-alpha - 2026-12-26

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
