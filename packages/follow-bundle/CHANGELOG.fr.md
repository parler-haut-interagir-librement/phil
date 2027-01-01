<!-- phil-dev source-sha256=268990b17ef767c732e5fca96d477e0f08394bd036bc473eb99fc28b958095e6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/follow-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Sécurité

- Exige `phil/notifications-bundle` 0.10.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.1-alpha - 2026-12-29

### Sécurité

- Exige `phil/notifications-bundle` 0.9.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `phil_follow.user_blocks` nomme le service de `phil/user-blocks` dont le bundle suit les mesures : un blocage refuse
  les suivis et les relations mutuelles entre deux membres et met fin à ceux qu'ils avaient, et personne n'est notifié
  de l'activité d'un membre qu'il bloque, ignore ou met en sourdine. Voir [Les
  blocages](doc/fr/following.md#les-blocages).
- `phil:follow:sever-blocked` met fin aux suivis, aux relations mutuelles et aux demandes entre des membres dont l'un
  avait bloqué l'autre avant que `user_blocks` soit défini ; `--dry-run` les compte. Voir
  [Les blocages](doc/fr/following.md#les-blocages).
- Le port `MemberInteractions`, pour une application qui garde ses blocages ailleurs.

### Modifié

- Prend `phil/privacy-bundle` 0.6.4, son dernier correctif de sécurité, en développement, et refuse les versions
  antérieures quand il est installé.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.4.

### Corrigé

- L'export des données d'un membre donne le niveau et les préférences par événement des demandes qu'il a envoyées et qui
  attendent encore : seuls les suivis déjà acceptés les avaient.

### Sécurité

- Exige `phil/notifications-bundle` 0.8.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.5-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.
- Exige `phil/notifications-bundle` 0.7.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.4-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/privacy-bundle` 0.6, la version mineure publiée le 2026-12-11, et
  aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` et `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/notifications-bundle` 0.7.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-11

### Corrigé

- Quand l'appel sur tous les canaux échouait, les membres de la page gardés au centre conservaient leurs revendications
  sans recevoir la notification, et une reprise du message les laissait de côté : chaque revendication pas encore
  envoyée est désormais rendue, quel que soit l'appel ou la lecture qui échoue.

### Modifié

- Exige `phil/notifications-bundle` 0.6.0-alpha, publiée en même temps que cette version ; les versions antérieures ne
  sont plus acceptées.

## 0.2.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/notifications-bundle` 0.5.2-alpha, dont l'installation demande un hub Mercure 1.1.7 ou plus récent ; les
  versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_notifications+intl-icu` (`follow.activity.body`, `follow.activity_quiet.body`)
  nomme la catégorie `one` à côté de son `=1` exact, comme le demandent les règles de pluriel de l'anglais et du
  français pour les nombres entiers et comme le cherche un outil de traduction ; le texte de `=1` reste, et `one` prend
  le singulier.

### Sécurité

- L'effacement de `FollowPrivacy` supprime aussi les activités sur le sujet propre au membre et les marques que les
  autres membres en gardent : leurs lignes contenaient l'identifiant du membre après l'effacement.
  `ActivityRepository::eraseMember()` et `DeliveryRepository::eraseMember()` reçoivent le sujet du membre, comme le fait
  `FollowRepository::eraseMember()`. Un test lit l'effacement dans les lignes brutes avec `AssertsRawErasure` de
  `phil/privacy-bundle`.

## 0.2.0-alpha - 2026-12-01

### Modifié

- Exige `phil/notifications-bundle` 0.5, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige Symfony 8.2.0 stable.
- L'horaire `phil_follow` est avec état par défaut : le bundle ajoute au début `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_follow` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_follow` de `lock.factory` quand ce service existe. Le propre `scheduler.schedules.phil_follow`
  de l'application l'emporte sur ces options ; la documentation explique comment partager le bassin et le verrou entre
  les hôtes.
- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un compte.

### Retiré

- `schedule.lock_factory` et `schedule.state_pool`, et les arguments correspondants de `FollowSchedule` :
  `scheduler.schedules.phil_follow` fixe le verrou et le bassin de l'horaire. Les dépendances de développement
  abandonnent `symfony/lock` et `symfony/cache-contracts`.

### Corrigé

- Les libellés qui suivent un compte (`followers.title`, `follow.activity.body`, `follow.activity_quiet.body`) sont des
  messages ICU des catalogues `phil_follow+intl-icu` et `phil_notifications+intl-icu`, qui reçoivent `{count}` : un
  compte de 0 ne fait plus lever au traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0
  et une fraction au singulier, comme le demandent ses règles de pluriel. Un nombre s'imprime dans le format de la
  langue (`1,000,000`, `1 000 000`). Une application qui redéfinit l'une de ces clés la déplace dans son propre
  catalogue `+intl-icu` du même domaine, en ICU MessageFormat.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `Follows` : un membre suit un sujet — un type et un identifiant — au niveau `watching`, `mentions`, `ignoring` ou
  `custom`, avec un niveau pour chaque sorte d'événement au niveau personnalisé ; change de niveau, cesse de suivre, voit
  le sujet, et liste ses propres abonnements une page à la fois. Suivre un membre le lui signale avec
  `follow.followed`.
- L'héritage : `SubjectParents` nomme les parents d'un sujet, le plus proche d'abord, jusqu'à
  `inheritance.max_depth` ; l'abonnement le plus proche décide, pour qu'ignorer un sujet l'emporte sur le fait de
  surveiller son parent.
- `FollowAccess`, interrogé quand un membre suit et pour chaque page d'abonnés à qui une activité est envoyée ; exigé
  avec Symfony Security, `OpenAccess` pour une application dont les sujets sont tous publics.
- Les demandes : `FollowApproval` nomme l'approbateur d'un sujet verrouillé ; le suivre crée une demande, signalée avec
  `follow.requested`, que `FollowRequests` accepte — `follow.accepted` —, rejette ou retire.
- `Mutuals`, avec `mutual.enabled` : des relations mutuelles à côté de l'abonnement à sens unique, demandées et
  acceptées par les mêmes demandes, nouées sur-le-champ quand les deux demandent, chaque membre suivant alors l'autre
  sauf s'il a choisi un niveau ; cesser de suivre garde la relation.
- `AutoFollow`, avec `auto_follow.created` et `auto_follow.replied` : suivre ce qu'un membre crée ou ce à quoi il
  répond.
- `Activities::publish()` et `FanOutActivity` : une activité gardée une seule fois par identifiant, envoyée aux abonnés
  de son sujet et de ses parents par `Notifications::send()` de phil/notifications-bundle, une page de `batch_size`
  membres à la fois en sept requêtes, chaque livraison réclamée par activité et par membre pour qu'une nouvelle
  tentative n'envoie à personne deux fois, les réclamations rendues quand l'appel échoue.
- La retenue jusqu'à la consultation, `email.once_until_seen` et `email.resend_after` : après un `follow.activity`, les
  activités suivantes du sujet sont des `follow.activity_quiet`, gardées au centre, jusqu'à ce que le membre voie le
  sujet ou que le délai prenne fin.
- Les types de notification `follow.activity`, `follow.activity_quiet`, `follow.requested`, `follow.accepted` et
  `follow.followed`, déclarés dans `phil_notifications.types` et traduits en anglais et en français ; le condensé de
  phil/notifications-bundle les recueille.
- `Followers` : les abonnés d'un sujet et leur compte, qu'un membre qui les masque ne montre qu'à lui-même.
- Les tables `phil_follows`, `phil_follow_requests`, `phil_follow_mutuals`, `phil_follow_activities`,
  `phil_follow_deliveries`, `phil_follow_unseen` et `phil_follow_visibility`, par DBAL, leurs instants dans des
  colonnes `datetime_utc_immutable`, ajoutées au schéma de l'ORM par `FollowSchemaListener`.
- `PurgeFollowRecords` et l'horaire `phil_follow`, avec un verrou et un état quand `lock.factory` et `cache.app`
  existent : les activités au-delà de `retention.activity_days`, leurs réclamations et les anciennes marques supprimées
  chaque jour.
- `FollowPrivacy` : les abonnements, les demandes, les relations et le choix d'un membre exportés, et le tout effacé,
  par les contrats de phil/privacy-bundle.
- Les gabarits `follow_button`, `requests`, `followers`, `visibility`, `mutual` et `stopped`, leurs fonctions Twig, et
  leurs formulaires sans JavaScript, vérifiés par une adresse signée et le jeton CSRF sans état `phil_follow`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec la façon dont une application compose
  une page d'accueil.
- La recette Flex, dans `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
