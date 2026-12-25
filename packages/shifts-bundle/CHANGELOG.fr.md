<!-- phil-dev source-sha256=11598e1b658e942c197bc1dcee188ac420a5b34dcb8ed66b1a066bfd6b5ceac3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/shifts-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- La documentation montre `ShiftCard` sans `isCard` : son `article` est une carte par lui-même avec `phil/ux-css` 0.9.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.3.0-alpha - 2026-12-22

### Ajouté

- Pointages et heures, sur les `Hours` de phil/shifts : `Application\Hours` consigne les heures où un bénévole qui
  tenait une place a pointé à l'arrivée et au départ, dans `time_zone`, après minuit sur un quart de nuit et pendant
  l'heure répétée au recul de l'heure, avec le coordonnateur qui les a consignées ; `report()` donne le relevé d'heures
  d'un bénévole par jour où chaque quart a commencé ; `phil:shifts:completions` diffuse un `ShiftCompleted` une fois
  pour chaque bénévole qui tenait une place sur un quart terminé au cours des 30 derniers jours, que Tilttek récompense.
  Les tables `phil_shifts_punches`, dans l'export et l'effacement de phil/privacy-bundle, et `phil_shifts_completions` ;
  retirer un quart supprime ses pointages.

### Modifié

- Exige `phil/shifts` 0.4, la version mineure qui sort avec lui, et aucune plus ancienne.
- Le tableau d'échange lit en une requête les listes des quarts de ses offres, et la page de la liste d'un quart les
  absences de ses bénévoles en une autre : chacun en faisait une par ligne. Les ports `RosterRepository` et
  `AbsenceRepository` gagnent `several()` et `countsSince()`.
- Un test tient les listes des quarts, le tableau d'échange et la page de la liste d'un quart à leur nombre de
  requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne. Les dépendances de développement prennent
  `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- Attestations et vérifications des antécédents par rôle, sur les `Requirements` de phil/shifts :
  `attestations.required`, `attestations.roles_with_minors`, `attestations.check_months` et
  `attestations.notice_days` ; un bénévole à qui elles manquent est refusé avec `shift.attestation_required` ou
  `shift.background_check_required` par chaque chemin vers un quart, affectation par un coordonnateur et tableau
  d'échange compris, et laissé de côté à l'attribution. `Application\Attestations` les consigne — d'une vérification,
  seuls sa date et son résultat —, et `phil:shifts:attestations`, lancée chaque jour, répartit une fois un
  `ExpiryNotice` pour ce qui expire bientôt, puis purge ce qui a expiré. Les tables `phil_shifts_attestations` et
  `phil_shifts_background_checks`, dans l'export et l'effacement de phil/privacy-bundle.

### Modifié

- Accepte `phil/shifts` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/form` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/shifts` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.2-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-12-02

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Suggère `ext-intl`, avec laquelle le traducteur formate les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`shift.minutes`, `shift.places_left`, `mine.served`, `manage.interested`) sont
  des messages ICU du catalogue `phil_shifts+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lancer au
  traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme
  le demandent ses règles de pluriel. Un nombre est affiché dans le format de la locale (`1,000,000`, `1 000 000`). Une
  application qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_shifts+intl-icu`, en ICU
  MessageFormat. Chaque pluriel nomme la catégorie `one` à côté de son `=1` exact, comme le demandent les règles de
  pluriel de l'anglais et du français pour les nombres entiers.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `PhilShiftsBundle` et sa configuration `phil_shifts` : la connexion, la personne connectée, le répartiteur, les
  pages, le fuseau horaire des pages et du formulaire, le repos entre deux quarts fixes, les rôles des bénévoles et des
  coordonnateurs, la source des dates de naissance avec l'âge de la majorité, et le seuil et la fenêtre des absences ;
  une passe de compilation qui refuse les pages sans protection CSRF, sans Security ou sans Forms.
- `ShiftsTables`, `ShiftsSchemaListener`, `DbalRosterRepository`, `DbalSwapRepository`, `DbalGuardianRepository`,
  `DbalAbsenceRepository` et `DbalTransaction` : les quarts avec leurs listes, les lignes de leurs places, les offres
  du tableau des échanges, les coordonnées des tuteurs et les absences par Doctrine DBAL, leurs instants en UTC, chaque
  écriture faite sur la révision lue, un échange conclu écrit avec sa liste en une seule transaction.
- `Rosters` : les quarts planifiés, corrigés et retirés ; l'inscription, l'intérêt, l'affectation, le retrait et la
  répartition, un quart fixe qui chevauche un quart que détient le bénévole refusé, un mineur sans le consentement d'un
  tuteur et un bénévole au-delà du seuil d'absences refusés, une écriture refaite à partir d'une nouvelle lecture
  jusqu'à trois fois, et les événements répartis une fois stockés.
- `Minors`, `BirthDates` et `GuardianContact` : un bénévole mineur le jour d'un quart, selon la date de naissance que
  donne l'application, s'y joint une fois que les coordonnées d'un tuteur — un nom, un numéro de téléphone ou une
  adresse courriel — sont inscrites avec son consentement.
- `Absences` et `Absence` : les absences non annoncées inscrites par un coordonnateur une fois un quart commencé,
  comptées sur une fenêtre, un seuil au-delà duquel un bénévole ne se joint plus à un quart de lui-même, et la levée du
  blocage par un organisateur.
- `SwapBoard` : les offres faites, prises, approuvées, refusées et annulées, le tableau des offres encore valides, et
  une place qui chevaucherait un quart du bénévole qui la prend, ou que prendrait un mineur sans consentement ou un
  bénévole bloqué, refusée.
- Les pages des bénévoles — les quarts à venir, un quart, ses propres quarts et heures, le tableau des échanges — et
  les pages des coordonnateurs — chaque quart, le formulaire d'un quart, une liste avec ses absences et ses blocages,
  les échanges à approuver —, de simples formulaires Twig avec des jetons
  CSRF qui fonctionnent sans JavaScript, la raison d'un refus annoncée aux lecteurs d'écran.
- `ShiftType` : le formulaire d'un quart dans le fuseau horaire configuré, le refus de la bibliothèque ajouté au
  formulaire.
- Les composants `PhilShifts:ShiftCard` et `PhilShifts:MyShifts`, avec Symfony UX Twig Component.
- `AllocateInterest` et son *handler* : la répartition par Messenger, qui ne porte que l'identifiant du quart.
- `ShiftsVoter`, `TokenCurrentPerson` et `CurrentPerson` : qui est bénévole, qui coordonne, et les rôles qu'exige un
  quart lus du jeton.
- `phil:shifts:import` : un plan au format `phil-shifts/1` importé, les quarts qui existent gardés ou corrigés.
- `ShiftsPrivacy` : les quarts, les offres, les coordonnées du tuteur et les absences d'un bénévole dans l'export et
  l'effacement de phil/privacy-bundle.
- Les traductions en anglais et en français, la recette Flex dans `recipe/0.1`, et la documentation dans `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
