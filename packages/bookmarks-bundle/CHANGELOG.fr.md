<!-- phil-dev source-sha256=d043a27482c6679e94ab20456618f9b5615a5e03f95e977ad51d581aad19c8cd -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/bookmarks-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Des signets privés sur toute cible que l'application nomme par un type et un identifiant, un par membre et par
  cible ; une cible déjà gardée rend son signet ; `toggle()` pour un bouton ; `among()` pour les cibles d'une page,
  200 au plus.
- Le libellé d'un signet, le titre qu'avait sa cible, et `BookmarkMaintenance::targetRemoved()` et
  `targetRelabelled()` : un signet dont la cible a été retirée reste, et le dit, la première date gardée.
- La note d'un membre sur un signet, 1 000 caractères, sauts de ligne permis.
- Des listes nommées, uniques parmi les listes du membre sans égard à la casse ; un signet est dans une liste au plus,
  et supprimer une liste garde ses signets, hors de toute liste.
- Des listes partagées par un lien secret de 256 bits aléatoires en base64url, dont seul le SHA-256 est gardé : le nom
  et les signets, jamais le membre ni les notes, sans les cibles retirées ni celles que la politique cache au lecteur.
- Des rappels datés, dans le futur et dix ans à l'avance au plus, envoyés par `Reminders::sendDue()` et la commande
  `phil:bookmarks:remind` par lots sauvés comme envoyés dans une transaction.
- `TargetPolicyInterface` et `OpenTargetPolicy` ; `target_types` pour borner les types mis en signet.
- Des bornes : 5 000 signets et 100 listes par membre par défaut, des listes de 1 à 200 lignes.
- L'export des listes et des signets d'un membre pour une demande d'accès, et leur effacement.
- Des événements PSR-14 qui ne portent que des identifiants : `BookmarkAdded`, `BookmarkRemoved`,
  `BookmarkReminderDue`.
- `DoctrineBookmarkRepository`, associé par attributs, dont les transactions sont annulées par la connexion pour qu'un
  refus laisse le gestionnaire d'entités ouvert, et `InMemoryBookmarkRepository`, sous un même contrat de tests.
- La configuration `phil_bookmarks`, la documentation dans `doc/` et un banc d'essai.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
