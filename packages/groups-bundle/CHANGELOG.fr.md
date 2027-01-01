<!-- phil-dev source-sha256=a1a53ca9b515aa125352c91c186b094386baec9b0d1b1ca98a0b071fb8d02586 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/groups-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À la mise à niveau** : sur toutes les bases, PostgreSQL compris, exécutez la migration que le prochain
`doctrine:migrations:diff` écrit, après y avoir ajouté l'instruction qui remplit `joined_at`, avant que le nouveau code
serve une page. Voir [Mise à niveau depuis 0.5](doc/fr/installation.md#mise-à-niveau-depuis-05).

### Ajouté

- `Membership::joinedAt()`, la date d'arrivée d'un membre, qu'un changement de rôle laisse telle quelle ; l'export d'une
  personne la donne sous `joined_at`.

### Modifié

- **Rupture** : `GroupRepositoryInterface` gagne `transactional()`, `lock()` et `currentMembership()` : un magasin à
  vous les implémente.
- `GroupCreationPolicyInterface::refusal()` peut rendre un `TranslatableInterface`, comme le nouveau `CreationRefusal`,
  que la page dit dans sa langue ; une politique qui rend une chaîne reste valide. Un code qui l'appelle lui-même
  accepte les deux.
- Exige `symfony/translation-contracts`.

### Corrigé

- Deux organisateurs qui partent, sont retirés ou se démettent en même temps ne laissent plus un groupe sans
  organisateur : chaque changement d'un groupe attend l'autre et relit les rôles.
- Créer ou supprimer un groupe se fait en entier ou pas du tout : un échec au milieu laissait un groupe sans
  organisateur, ou sans ses rencontres.
- Les membres d'un groupe sont listés par date d'arrivée, comme la doc le dit : un changement de rôle les envoyait à la
  fin.
- Deux effacements de la même personne en même temps annoncent une seule fois chaque adhésion et chaque groupe resté
  sans organisateur.
- La page qui refuse la création d'un groupe donne la raison dans la langue de la personne, et celle qui refuse une
  approbation ne la répète plus en anglais. Une copie de `refused.html.twig` dans l'application reprend le changement.

## 0.5.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04). Sur PostgreSQL, il n'y
a rien à exécuter.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes.
  L'ORM l'installe déjà.

### Sécurité

- Sur MySQL et MariaDB, `ann` n'a plus le rôle d'`Ann` dans un groupe, privé compris, et exporter ou effacer l'une ne
  touche plus les adhésions, les présences et les groupes de l'autre : ces colonnes ne fixaient aucune collation, si
  bien qu'elles ignoraient la casse et les accents. `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre n'est jamais lu, remplacé ni enlevé sous un identifiant qui ne diffère que par des espaces
  finales, que `utf8mb4_bin` ignore : ajouter le second des deux à un groupe lève la
  `UniqueConstraintViolationException` de Doctrine.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/groups.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `GroupsPrivacy` se joint aux demandes d'une personne :
  l'export de ses adhésions et de ses présences, et leur effacement. `Groups::export()` donne les mêmes données à une
  application qui ne l'a pas.

### Modifié

- **Rupture** : `MeetingRepositoryInterface` gagne `attendanceOfMember()`, et `GroupRepositoryInterface::membershipsOf()`
  prend le groupe après lequel commencer et liste par groupe.
- **Rupture** : `GroupRepositoryInterface` et `MeetingRepositoryInterface` gagnent `replaceMember()` : votre propre
  stockage la réalise.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- `Groups::forgetMember()` ne laisse la personne nulle part : les groupes et les rencontres qu'elle a créés, les
  invitations qu'elle a envoyées et les présences qu'elle a notées gardaient son identifiant ; chacun nomme maintenant
  `deleted-member`. Les adhésions au-delà des 1 000 premières sont retirées aussi.

### Sécurité

- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : les pages des groupes s'en servent, et les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-22

### Ajouté

- Les pages des groupes, servies avec TwigBundle et SecurityBundle sous les routes de `config/routes.php` :
  l'annuaire, la page d'un groupe, le formulaire qui crée ou modifie un groupe, et les formulaires pour se joindre,
  partir et approuver une demande, chacun avec son jeton CSRF ; `phil_groups.pages` les désactive ou en fixe la mise en
  page.
- Un formulaire refusé revient avec la saisie et, sous chaque champ refusé, la règle qu'il enfreint ; un texte au-delà
  de sa limite est refusé entier, jamais raccourci en un texte qui passe. Le slug `new` est réservé au formulaire.
- Une permission refusée a sa propre page (`403`), qui dit qui peut agir et quoi faire, avec la raison de la politique
  de création ; un changement que l'adhésion ne permet pas montre la page du groupe avec la raison (`409`).
- Le bloc `request_actions` dans `group.html.twig`, et la variable `create_url` de `directory.html.twig`.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-08

### Ajouté

- Les gabarits Twig `@PhilGroups/group.html.twig` et `directory.html.twig`, avec leur propre mise en page et leurs
  messages anglais et français dans le domaine `phil_groups` : la page montre le rôle ou le statut en attente, les
  modules, les membres et, à qui les gère, les demandes ; l'application les rend depuis ses propres contrôleurs et met
  ses formulaires dans le bloc `actions`.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- Des groupes avec un slug, un nom, une description, une visibilité — publique, non répertoriée, privée ou secrète — et
  une façon d'adhérer — ouverte, sur demande ou sur invitation ; un groupe secret est signalé comme introuvable pour
  qui n'est ni membre ni invité.
- Des adhésions : adhérer, demander, inviter, approuver, quitter et retirer ; les rôles organisateur, coorganisateur et
  membre ; le dernier organisateur gardé ; `forgetMember()`, qui retire les adhésions et les présences d'une personne
  et nomme les groupes restés sans organisateur.
- Une création derrière `GroupCreationPolicyInterface` : le privilège `create_group` de `phil/trust-levels` par défaut,
  une politique ouverte, ou celle de l'application.
- Chaque groupe est un espace de `phil/spaces` du genre `group` : modules par défaut activés à la création, permissions
  lues des rôles de l'espace, et le module `meetings` avec `meetings.manage` et `meetings.attendance`.
- Des rencontres uniques ou récurrentes par une règle RFC 5545 de `phil/recurrence`, gardées à l'heure locale d'un
  fuseau horaire nommé ; des occurrences bornées par rencontre et par groupe ; des présences consignées une fois
  l'occurrence commencée, pour les membres actifs, et lues par les organisateurs seulement par défaut.
- `GroupPages` : la page d'un groupe telle qu'une personne la voit, ses membres, ses demandes et le répertoire.
- Des dépôts Doctrine et en mémoire, avec le mapping par attributs Doctrine ajouté à l'ORM.
- Des événements PSR-14 qui ne portent que des identifiants : `GroupCreated`, `GroupDeleted`, `GroupOrphaned`,
  `MembershipChanged`, `MeetingScheduled`, `MeetingCancelled`, `AttendanceRecorded`.
- La configuration du bundle `phil_groups` : dépôt, gestionnaire d'entités, service des espaces, politique de création
  et modules par défaut.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
