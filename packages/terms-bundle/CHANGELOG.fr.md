<!-- phil-dev source-sha256=2aad519537a950b666b26e190e88d84516634e4f2dc1a2c1d68de0225271ab8e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/terms-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.7.1-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.
- Les dépendances de développement acceptent `phil/legal-notices` et `phil/legal-notices-bundle` 0.3, la version mineure
  qu'ouvrent leurs branches principales, ainsi que les précédentes.
- Les dépendances de développement prennent `phil/identity-provider-bundle` 0.10, et rien d'antérieur.

### Sécurité

- Un administrateur qui agit à la place d'un membre, avec le `switch_user` du pare-feu, n'accepte plus les conditions en
  son nom : la porte le laisse passer, et la page d'acceptation répond `403`.
- La preuve d'une acceptation nomme le texte qui a été lu : quand la langue du site change entre la page et son
  formulaire, les textes sont affichés de nouveau dans la nouvelle. Une copie d'`accept.html.twig` reprend le champ
  caché `locale` et le message `accept.language_changed`.

### Corrigé

- Un membre qui refuse une nouvelle version peut exporter ses données et demander leur effacement : la porte laisse
  passer les pages de `phil/privacy-bundle`, celles des témoins et des consentements comprises. Voir
  [la porte](doc/fr/acceptance.md#la-porte).

## 0.7.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; un membre que l'acceptation d'un autre laissait passer se
voit demander la sienne. Voir [Mise à niveau depuis 0.6](doc/fr/installation.md#mise-à-niveau-depuis-06). Sur
PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, l'acceptation d'`Ann` ne laisse plus passer `ann` ou `ánn` : l'écouteur de schéma ne donnait pas
  sa plateforme à `TermsTables::configure()`, si bien que les tables créées par `doctrine:migrations:diff` ignoraient la
  casse et les accents. L'export et l'effacement des données d'un membre touchaient aussi celles de l'autre, et un seul
  des deux recevait le rappel du jour. Les clés prennent maintenant la collation `utf8mb4_bin` que la documentation
  promettait.
- Sur MySQL et MariaDB, l'acceptation d'un membre ne vaut plus pour celui dont l'identifiant ne diffère que par des
  espaces finales, que `utf8mb4_bin` ignore, et l'export ou l'effacement du second ne touche plus les acceptations et
  les rappels du premier.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Corrigé

- Un membre qui doit accepter les conditions et donner un deuxième facteur de `phil/identity-provider-bundle` se connecte
  de nouveau : la porte et le deuxième facteur se le renvoyaient sans fin. La porte passe maintenant après le deuxième
  facteur, à la priorité 5 plutôt que 7, et laisse passer le défi, son code et la connexion par clé d'accès : le
  deuxième facteur d'abord, les conditions ensuite, puis la page demandée. Voir la
  [mise à niveau](doc/fr/installation.md#mise-à-niveau-depuis-06).
- Un membre qui refuse les conditions se déconnecte aussi par la déconnexion que demande un client OpenID Connect.
- Un formulaire envoyé alors qu'une version est à accepter ne donne plus son adresse comme page de retour, qui répondait
  `405` après l'acceptation : le membre retourne à `/`.
- La réponse de la porte, un problème en JSON ou une redirection vers la page d'acceptation, porte `Vary: Accept`, pour
  qu'un cache garde les deux formes à part.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement nomment `phil/webauthn-fixtures`, que les essais emploient.

## 0.6.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.6.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les dépendances de développement prennent `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus
  ancienne.
- La page d'acceptation et le formulaire de publication suivent la nouvelle `Alert` de `phil/ux-kit-bundle` : un
  refus est en `danger`, et aucun avis rendu avec la page ne prend de rôle dynamique.

### Retiré

- Le kit Shadcn du Symfony UX Toolkit n'est plus pris en charge : les pages sont dessinées par `phil/ux-kit-bundle`
  seul, et les dépendances de développement perdent `symfony/ux-toolkit` et `twig/html-extra`.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.5.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Exige `symfony/ux-twig-component` en 3.9.1 : la version de sécurité de Symfony UX du 2026-12-16 l'associe au
  `symfony/ux-live-component` corrigé, qui l'exige, et les versions antérieures ne sont plus acceptées.
  `symfony/ux-twig-component` n'a pas d'avis propre ; les avis de `symfony/ux-live-component` qu'il accompagne :
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` et
  `CVE-2026-153407`.
- Refuse `symfony/form` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et `CVE-2026-149616`.

## 0.5.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/text-diff` 0.3 et `phil/ujo` 0.2, les versions mineures publiées le
  2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.5.0-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).

### Ajouté

- L'administration dans une interface d'administration EasyAdmin : quand EasyAdminBundle 5.11 ou plus récent est
  enregistré, `TermsAdminController` est greffé sur chaque tableau de bord par `#[AdminRoute]` (`admin_terms_list` et
  `admin_terms_publish` sous un tableau de bord dont la route est `admin`), avec le même rôle, le même jeton et le même
  formulaire, rendus dans `@PhilTerms/easyadmin/layout.html.twig` ; leurs liens et la redirection après une
  publication restent sur le tableau de bord. Les routes propres du bundle fonctionnent comme avant, sans EasyAdmin.
- `TermsAdmin::menuItem()`, le lien du menu du tableau de bord vers la liste (`MenuItem::linkTo()` sur l'action
  `list`), `TermsAdmin::routes()` et `TermsAdmin::dashboardRoute()`, les routes d'une requête.
- `TermsAdminController::POLICY_KEY`, l'alphabet des clés de politique comme exigence de route.
- Les gabarits d'administration reçoivent `routes`, le nom de route de chaque page pour la requête.

### Modifié

- `TermsAdmin::menuItems()` est retiré : `TermsAdmin::menuItem()` donne le lien seul, vers le contrôleur
  (`MenuItem::linkTo()`) plutôt que vers la route `phil_terms_admin_list` (`MenuItem::linkToRoute()`), et ouvre la liste
  dans le tableau de bord. Un tableau de bord qui reprenait `menuItems()` reprend `menuItem()` à la place.
- Les gabarits d'administration font leurs liens par `routes` plutôt que par les noms de route du bundle ; une
  application qui remplace une page devrait faire de même, pour que ses liens restent sur un tableau de bord EasyAdmin.
- La section sur la mise en page de [la documentation d'administration](doc/fr/administration.md) décrit l'interface
  d'administration EasyAdmin.

## 0.4.0-alpha - 2026-12-11

Une troisième table, `phil_terms_reminder`, note les rappels du jour. Voir [Mise
à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03).

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), pour son durcissement des requêtes
  auxquelles les composants répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

### Ajouté

- Un membre reçoit le rappel d'une version une fois par jour du fuseau du site, `timezone` de la configuration (UTC par
  défaut), quel que soit le nombre de livraisons de l'exécution planifiée — deux *workers* sans verrou partagé, un message que Messenger livre de nouveau, une
  planification plus fréquente qu'un jour. `SendTermsRemindersHandler` réserve chaque lot dans `ReminderLog`, le
  nouveau port, avant de l'envoyer, n'envoie qu'aux membres pas encore réservés ce jour-là, libère le lot quand le
  notificateur échoue pour que la nouvelle tentative l'envoie, et oublie les jours précédents à la fin de l'exécution.
  `DbalReminderLog` garde les réservations dans `phil_terms_reminder`, dont la clé primaire sur la politique, la
  version, le membre et le jour refuse une deuxième réservation. L'effacement d'`AcceptancesPrivacy` supprime les
  réservations du membre et signale `phil_terms_reminder` comme supprimé.

## 0.3.3-alpha - 2026-12-08

### Sécurité

- `TokenMemberResolver` reconnaît une adresse courriel par `phil/email-address` au lieu du `FILTER_VALIDATE_EMAIL` de
  PHP, sous chaque forme que peut prendre une adresse : un domaine ou des lettres d'une autre écriture, une partie entre
  guillemets avant le @, une adresse IP en guise de domaine. Un identifiant d'utilisateur sous l'une de ces formes ne
  passe plus pour un identifiant stable sous `phil_terms.stable_identifiers`. Exige `phil/email-address` 0.1.

## 0.3.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- L'horaire `phil_terms` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_terms` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_terms` de `lock.factory` quand ce service existe. Le `scheduler.schedules.phil_terms` propre à
  l'application passe par-dessus ces options ; la doc dit comment partager le bassin et le verrou entre les hôtes.

## 0.3.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement exigent `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis sur son bac
  à sable publiés le 2026-11-24.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.4, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.3.0-alpha - 2026-11-24

Chaque acceptation prouve le texte accepté, avec deux colonnes nullables de `phil_terms_acceptance`. Voir [Mise à
niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- `Acceptance` garde `locale`, la locale dont le texte a été montré au membre, et `textSha256`, le SHA-256 du HTML
  que `PolicyTexts::toHtml()` produit à partir de ce texte ; `phil_terms_acceptance` les garde dans `locale` et
  `text_sha256`, tous deux nullables pour les acceptations consignées avant eux. `Terms::accept()` reçoit la locale
  montrée comme dernier argument — la page d'acceptation et `SignupAcceptances::record()` donnent celle de la
  requête —, se replie sur `default_locale`, puis sur la première locale de la version, et `Terms::textMatches()`
  vérifie la preuve selon la version gardée. `PolicyVersion::textLocale()` nomme la locale dont `text()` donne le
  texte. L'exportation de `phil/privacy-bundle` liste les deux. Le
  [guide d'acceptation](doc/fr/acceptance.md#prouver-le-texte-accepté) dit comment prouver le texte accepté.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.3 et `phil/privacy-bundle` 0.3, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de
  ces bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, `symfony/service-contracts` 3.8, …) et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10, `symfony/ux-toolkit` 3.8,
  …). Les dates et les booléens d'une ligne sont lus par les types DBAL eux-mêmes au lieu du `Type::getType()`
  statique, que DBAL 4.6 rend obsolète.

## 0.2.0-alpha - 2026-11-18

Les membres et les politiques se comparent octet par octet sur MySQL et MariaDB. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- `TermsTables::configure()` reçoit la plateforme de la connexion comme deuxième argument, et l'écouteur de schéma la
  donne : sur MySQL et MariaDB, `policy` de `phil_terms_version` et `member` et `policy` de `phil_terms_acceptance`
  prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`. PostgreSQL et SQLite gardent leur valeur par
  défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, une acceptation par le membre `Ann` laissait
  passer `ann` par la barrière d'acceptation sans qu'il ait accepté la politique, et l'exportation des données d'un
  membre contenait les acceptations d'un membre dont l'identifiant ne différait que par la casse.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `Policy` : une clé, si sa version en vigueur doit être acceptée pour continuer, le nombre de jours après lequel une
  acceptation est redemandée, et si ses versions nomment la licence des contributions ; `Policies`, dans l'ordre de la
  configuration.
- `PolicyVersion` : un numéro, le texte de jusqu'à 32 locales de 256 Kio chacune, un `TextFormat` (texte brut ou UJO
  (Universal JSON Output)), les moments de publication et d'entrée en vigueur, et l'indicateur de changement
  substantiel, la première version étant toujours substantielle, et l'identifiant SPDX de la licence des contributions
  quand sa politique en nomme une ; jamais modifiée une fois construite.
- `Acceptance` : un membre, une version, un moment, un `AcceptanceChannel` (inscription, formulaire, API, importation)
  et, facultativement, un réseau ; `Identifiers`, les formes des clés de politique, des identifiants de membre, des
  locales et des licences ; `InvalidTerms`, dont la raison est une clé de traduction.
- Les ports `PolicyVersionRepository` et `AcceptanceRepository` et leurs adaptateurs DBAL sur `phil_terms_version` et
  `phil_terms_acceptance`, ajoutés au schéma que génère l'ORM par `TermsSchemaListener` quand l'ORM est installé ;
  `TermsTables` et `RowReader`. Chaque lecture et chaque écriture passent par DBAL ; les moments sont écrits et relus en
  UTC (`datetime_utc_immutable`), quel que soit le fuseau horaire du serveur.
- `VersionCatalog` : les versions de chaque politique lues une fois par requête et abandonnées à `kernel.reset`, avec
  la version en vigueur, la version exigée et la dernière version substantielle à un moment donné.
- `Terms` : `publish()`, numérotée après la dernière version et vérifiée dans son format, et `accept()`, de la version
  en vigueur ou d'une version ultérieure ; les événements `VersionPublished` et `TermsAccepted`.
- `ContributionLicences`, la licence sous laquelle la contribution d'un membre a été publiée à un moment donné : la
  plus haute version de la politique de licence que le membre avait acceptée et qui était en vigueur, comme
  `ContributionLicence` ; le champ de licence de l'administration et la licence montrée sur les pages publiques et
  d'acceptation.
- `AcceptanceChecker`, ce qu'un membre doit accepter à un moment donné, renouvellement compris ; `Outstanding`, les
  membres qui ne sont pas en règle avec une politique, lus 500 à la fois depuis le port `MemberSource` que nomme
  l'application.
- Le port `MemberResolver` et `TokenMemberResolver`, l'identifiant d'utilisateur du jeton de sécurité, construit
  seulement quand `stable_identifiers` déclare qu'il n'est jamais une adresse courriel, et refusé quand il en a la
  forme.
- `AcceptanceGate` sur `kernel.request` : une page envoyée vers la page d'acceptation, une API qui reçoit `403` avec un
  problème en `application/problem+json`, les routes du bundle et les routes et chemins exemptés laissés passer.
- `AcceptanceController`, la page d'acceptation avec une case à cocher par version, jamais cochée d'avance ; `Pages`,
  les gabarits, le jeton CSRF et l'adresse locale où revenir.
- `PolicyController` : la version en vigueur, chaque version à sa propre adresse, et les changements d'une version à
  l'autre ; le port `PolicyTexts` et `PolicyTextRenderer`, le texte brut échappé en paragraphes, l'UJO par `phil/ujo`,
  les changements par `phil/text-diff`.
- `TermsAdminController`, les politiques avec leurs versions, leurs moments montrés dans le fuseau horaire de
  l'administration, et le formulaire qui en publie une ; `TermsAdmin`, le lien d'un menu EasyAdmin.
- `TermsAcceptanceTypeExtension`, l'option `terms_acceptance` d'un formulaire, et `SignupAcceptances`, qui garde les
  acceptations d'un formulaire d'inscription valide.
- Le port `TermsNotifier`, `NotificationsNotifier` et `OutstandingAudience` sur `phil/notifications-bundle` ; le
  message `SendTermsReminders`, son *handler* et `TermsSchedule`.
- Les types `phil_terms.published` et `phil_terms.reminder` déclarés à `phil/notifications-bundle` par le bundle, avec
  leur titre et leur corps en anglais et en français.
- Le port `AddressMasker` et `NetworkMasker` sur `phil/ip-anonymizer` ; `AcceptancesPrivacy`, l'exportation et
  l'effacement de `phil/privacy-bundle`.
- `phil:terms:outstanding` ; `phil:terms:check-legal-links`, la vérification que les liens de pied de page de
  `phil/legal-notices-bundle` existent et que la mise en page des pages de conditions les montre.
- Les routes des pages et de l'administration, leurs gabarits Twig, et les messages du domaine `phil_terms` en anglais
  et en français. Les gabarits dessinent leurs parties avec les recettes de la trousse PHIL UX ou de la trousse Shadcn
  du Symfony UX Toolkit (`PhilTermsBundle::RECIPES`), appelées par les noms de `phil_terms_kit()` : `TermsTwig`,
  `KitComponents` et `KitSubdirectoryPass`, qui lit le sous-répertoire des composants du Toolkit. Ils ne passent que
  les propriétés que partagent les deux trousses et n'écrivent aucun mot à eux.
- La configuration `phil_terms` : `connection`, `clock`, `default_locale`, `locales`, `timezone`, `kit_subdirectory`,
  `policies`, `member_resolver`, `stable_identifiers`, `member_source` (obligatoire), `notifier`, `gate`, `network`,
  `pages`, `admin`, `notifications` et `reminders` ; `policies.<key>.contribution_licence`.
- Le banc d'essai de la barrière.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_terms.yaml` avec deux politiques et
  `config/routes/phil_terms.yaml` avec les pages publiques, et `App\Terms\Members` et `App\Terms\CurrentMember`, qui ne
  nomment personne jusqu'à ce que l'application les complète.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
