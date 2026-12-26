<!-- phil-dev source-sha256=926fcd36a1d35e01338c9a0bcba2318d38ff42da4dc10990c879112f542e65f9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/groups-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.1-alpha.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/groups.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## Non publié

La prochaine version est la 0.4.0-alpha.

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
