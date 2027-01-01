<!-- phil-dev source-sha256=05dccd7e1fa084292de7c5716f4130aa286c498f7652e773816014a1d6a61ba6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/helpdesk-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

Voir
[Mettre à niveau depuis la 0.5.0](doc/fr/installation.md#mettre-à-niveau-depuis-la-050).

### Modifié

- Un agent lit une réponse type telle qu'elle est écrite pour la demande, puis envoie ce texte. Si elle a changé
  entre-temps, elle n'est pas envoyée et la page la montre de nouveau : l'agent pouvait envoyer des mots qu'il n'avait
  pas lus. `Helpdesk::previewReply()` donne le texte, et `replyWith()` prend son empreinte.
- **Rupture** : `HelpdeskPrivacy` prend le magasin des conversations en troisième argument.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

### Corrigé

- L'exportation des données d'une personne donne les demandes auxquelles elle a pris part sans en être encore l'agent,
  sous le rôle `participant` : une demande confiée à quelqu'un d'autre en sortait.
- La documentation installe les recettes du kit une à la fois, et dit que `symfony/http-client` est nécessaire : sa
  commande en nommait plusieurs, ce que `ux:install` refuse.
- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.5.0-alpha - 2026-12-29

### Sécurité

- Sous MySQL et MariaDB, dont la collation par défaut confond la casse et les accents, `alice`, `Alice` et `álice` étaient
  une seule personne pour les demandes : chacune voyait celles des autres dans sa liste, l'exportation de ses données les
  contenait, et l'effacement de l'une ôtait le demandeur et le responsable des autres. Les identifiants se comparent octet
  par octet une fois la migration exécutée.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.
- Exige `phil/conversation-bundle` 0.3.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont
  plus acceptées.

### Modifié

- **Migration, sous MySQL et MariaDB.** `requester` et `assignee` de `phil_helpdesk_ticket` prennent le jeu de caractères
  `utf8mb4` et la collation `utf8mb4_bin`, selon la plateforme de la connexion. Exécutez `doctrine:migrations:diff`, ou
  l'instruction de [Mettre à niveau depuis la 0.4](doc/fr/installation.md#mettre-à-niveau-depuis-la-04). PostgreSQL et
  SQLite comparent déjà les octets.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- `Helpdesk::releaseAgent()` fait sortir un agent qui a perdu un rôle des demandes de ses files.
- `Helpdesk::answerMail()` et `openByMail()` répondent à une demande et en ouvrent une par courriel, une seule fois par
  `Message-ID` ; `follow()` suit un message écrit hors du service d'assistance.
- Le titre et le corps de la notification d'une assignation, en anglais et en français : le bundle en déclarait le type
  sans eux, et l'agent lisait `phil_helpdesk.assigned.title`.

### Modifié

- **Migration.** La nouvelle table `phil_helpdesk_agent` note les agents que le service d'assistance fait entrer dans
  les conversations. Remplissez-la pour les demandes déjà répondues. `HelpdeskTables::configure()` prend la plateforme
  en second argument facultatif ; une application qui l'appelle la lui donne. Voir
  [Mettre à niveau depuis la 0.3](doc/fr/installation.md#mettre-à-niveau-depuis-la-03).
- **Rupture.** `TicketRepository` a `add()` et `change()` à la place de `save()`, ainsi que `enter()`, `exit()`,
  `agents()` et `conversationsOfAgent()` ; `MailThreadRepository` a `claim()`, `ofRequests()` et `forgetRequests()`.
  `HelpdeskPrivacy` prend le dépôt des courriels en second argument.
- **Rupture.** Une demande déplacée vers une autre file n'est assignée à personne. `move()` prend la personne qui la
  déplace en troisième argument facultatif, et diffuse `TicketAssigned` avec elle quand la demande avait un responsable.
- Les gardes et les écouteurs du workflow s'exécutent dans la transaction qui change la demande, et un écouteur qui
  échoue annule le changement. Voir [le workflow](doc/fr/requests.md#le-workflow).
- L'exportation des données d'une personne a la clé `mails`, les courriels notés pour les demandes qu'elle a ouvertes,
  et donne les demandes auxquelles elle a répondu comme agent sous le rôle `agent`.
- `phil/conversation-bundle` 0.3 demande les blocages entre membres : installez `phil/user-blocks-bundle`, ou nommez votre
  propre service. Voir
  [sa configuration](https://github.com/parler-haut-interagir-librement/conversation-bundle/blob/main/doc/fr/configuration.md#user_blocks).
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement nomment `phil/user-blocks` 0.1.

### Corrigé

- Deux changements à la fois se défaisaient : une demande retirée pendant qu'un agent répondait se rouvrait, une demande
  déplacée revenait à son ancienne file, et un demandeur effacé entre-temps revenait dans la ligne. Chaque changement se
  fait sur la demande lue sous un verrou.
- Un courriel dont le traitement échouait à mi-chemin recevait deux réponses, ou ouvrait deux demandes, à son retour, et
  deux workers avec le même courriel répondaient chacun. Le courriel est noté avec sa réponse ou sa demande, les deux ou
  aucun.
- Un demandeur qui avait quitté la conversation de sa demande tombait sur une erreur en ouvrant sa page et en répondant,
  par courriel aussi. Il la lit, et sa réponse l'y ramène.
- Ce que le demandeur écrivait dans la conversation même, sur les pages de `phil/conversation-bundle` ou dans un
  clavardage, laissait la demande en attente. Son message ramène la demande aux agents.
- La page d'une demande sans objet avait pour titre « Demandeur », ou rien. C'est « Demande sans objet ».
- L'exemple qui note les courriels envoyés appelait une méthode que le `SentMessage` de Symfony n'a pas. Voir
  [Les réponses par courriel](doc/fr/requests.md#les-réponses-par-courriel), où le courriel est noté avant son envoi.

### Sécurité

- Un agent continuait de lire une demande, et d'en recevoir les messages, après son déplacement vers une file qu'il ne
  travaille pas ou son assignation à une autre personne. Les agents que le service d'assistance a fait entrer dans la
  conversation la quittent maintenant. Une demande déplacée avant la mise à niveau garde ses anciens agents tant que
  `releaseAgent()` n'est pas appelée pour eux.
- Un agent pouvait changer une demande qui venait de quitter ses files. La file est vérifiée de nouveau sur la demande
  lue sous le verrou.
- Une demande fermée prenait des messages écrits hors du service d'assistance. Sa conversation est fermée aussi.
- L'effacement d'une personne laissait les courriels notés pour ses demandes, dont les identifiants peuvent contenir un
  nom ou une adresse. Ils sont supprimés, et exportés.
- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Afficher une demande ne marque plus sa conversation lue : `RequesterController::show()` écrivait l'état de lecture
  sur un GET, qu'un lien, un préchargement ou une page d'un autre site déclenche. La page le soumet avec le jeton CSRF à
  la nouvelle route `phil_helpdesk_read`, `/{id}/read`, jusqu'au dernier message qu'elle a montré. Le contrôleur de
  `phil/conversation-bundle` soumet le formulaire à l'ouverture de la page ; sans lui, le demandeur emploie le bouton
  « Marquer comme lue ». Une application qui surcharge `request.html.twig` y ajoute ce formulaire.
- Exige `phil/conversation-bundle` 0.3.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. Elle efface l'objet d'une demande avec son demandeur : les agents le lisaient encore après l'effacement.

## 0.3.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Le bouton qui ferme une demande prend la variante `danger` du nouveau Button de `phil/ux-kit-bundle`, qui remplace
  `destructive`.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Un test tient les listes des demandes à leur nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque
  ligne. Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/conversation-bundle` 0.2.2-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.3-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.
- Exige `phil/conversation-bundle` 0.2.1-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont
  plus acceptées.

## 0.2.2-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/serializer` et `symfony/workflow` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer`
  `CVE-2026-149609` (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé),
  `CVE-2026-151725` (élevé), `CVE-2026-149615` et `CVE-2026-149636` ; `symfony/workflow` `CVE-2026-151742`.
- Exige `phil/conversation-bundle` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-15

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

## 0.2.0-alpha - 2026-12-11

### Sécurité

- Exige `phil/conversation-bundle` 0.1.4-alpha, publiée en même temps que cette version, qui exige Symfony UX 3.9 ; les
  versions antérieures ne sont plus acceptées.
- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

### Ajouté

- `Helpdesk::adopt()` prend comme demande une conversation qui existe déjà, sans rien recopier — le relais hors ligne de
  phil/live-chat l'appelle — ; le demandeur doit prendre part à la conversation.
- Les réponses par courriel (VA22) : `noteMail()` note le `Message-ID` de chaque courriel d'une demande dans la nouvelle
  table `phil_helpdesk_mail`, `ofMail()` trouve la demande à laquelle un courriel répond par `In-Reply-To`, puis par la
  plus récente de ses `References`, et `answerByMail()` ajoute la réponse comme celle du demandeur, une fois par
  courriel. Lancez `doctrine:migrations:diff` pour créer la table.
- `TicketLinks` et la fonction Twig `phil_helpdesk_link()` (VA23) : le lien absolu vers une demande pour la personne à
  qui va un courriel, la page du demandeur ou celle des agents.

### Modifié

- `Helpdesk` reçoit le dépôt des courriels, `MailThreadRepository`, après l'indicateur de `workflow.announce` ; sans
  lui, aucun courriel n'est rattaché. `HelpdeskExtension` reçoit `TicketLinks` après l'annuaire des participants.
- L'alias de la branche `main` est `0.2.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.2 s'installent à côté de la branche principale.

## 0.1.3-alpha - 2026-12-08

### Sécurité

- Exige `phil/conversation-bundle` 0.1.3-alpha, dont la documentation du temps réel demande un hub Mercure 1.1.7 ou plus
  récent ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-01

### Modifié

- Les prérequis de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche principale
  et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Le workflow `phil_helpdesk_ticket` ne répartit plus `workflow.announce`, qui demandait à chaque garde des
  transitions permises après chaque transition, celles de l'application comprises, sans que personne l'écoute.
  `phil_helpdesk.workflow_announce: true` la répartit de nouveau ; tous les autres événements de `symfony/workflow` sont
  répartis comme avant. `Helpdesk` prend l'option après le répartiteur.
- Les prérequis de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]` et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- Le guichet des agents et la liste des demandes d'un demandeur lisent `?page=` dans `PageQuery` avec
  `#[MapQueryString]` et `skip_invalid_attributes` : une valeur qui n'est pas un nombre entier (`?page=abc`,
  `?page[]=2`) montre la première page au lieu de répondre 400, une page sous 1 la première, et une page au-dessus de
  100 000 la 100 000e, pour que le décalage de la requête reste borné.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les prérequis de développement acceptent `phil/notifications-bundle` 0.4 et `phil/privacy-bundle` 0.3, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Exige la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6, `symfony/event-dispatcher-contracts` 3.8), and of
  each development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les prérequis de développement prennent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Sécurité

- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Des demandes qui sont des conversations de phil/conversation-bundle, ouvertes par le demandeur seul, avec une file, un
  statut et un responsable ; un agent qui répond ou qui est assigné rejoint la conversation.
- La machine à états Symfony Workflow `phil_helpdesk_ticket` : nouvelle, ouverte, en attente, résolue, fermée ; la
  réponse d'un agent met la demande en attente du demandeur, la réponse du demandeur la ramène ; prendre, résoudre,
  rouvrir et fermer à la main ; une demande fermée ne prend plus de messages.
- Des files déclarées par configuration avec les rôles de leurs agents, vérifiées par `QueueAccess` ; le guichet filtré
  par file, statut et responsable, lu par pages ; l'assignation, le déplacement entre files.
- Des réponses toutes faites : des gabarits Twig de l'application, écrits pour la demande, offerts par file, derrière le
  port `CannedReplies` qu'un adaptateur vers les gabarits de contenu de l'application remplace.
- `TicketOpened` et `TicketAssigned`, par identifiants seulement.
- Le stockage DBAL, la table de `HelpdeskTables` construite avec `Schema::editor()` et ajoutée au schéma que génère
  l'ORM, les moments en UTC ; testé sur SQLite, MySQL 8.4 et PostgreSQL 17.
- Les pages des demandeurs et le guichet des agents, avec le jeton CSRF sans état `phil_helpdesk`, les recettes
  `Button`, `Badge`, `Input`, `NativeSelect` et `Textarea` du kit, et des libellés en anglais et en français.
- Le guichet greffé sur chaque tableau de bord EasyAdmin par `#[AdminRoute]`, dans sa disposition, avec
  `HelpdeskAdmin::menuItem()`.
- La notification d'un agent à qui une demande est assignée par quelqu'un d'autre, par phil/notifications-bundle.
- L'exportation et l'effacement des demandes d'un membre par les contrats de phil/privacy-bundle.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, une file et les routes.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
