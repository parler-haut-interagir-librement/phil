<!-- phil-dev source-sha256=a043efd0358553474bb31712305d53227090e20a809aab036aaffdcb749d8817 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/notifications-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.10.0-alpha.

### Ajouté

- `DeliveryGuard` : un service de l'application ou d'un bundle dit si une notification en file tient encore à sa
  livraison. Une notification refusée finit en `DeliveryStatus::Withdrawn`, sans que rien soit gardé ni envoyé ; un
  `match` sur les statuts doit prévoir ce cas.
- `NotificationRepository::delete()` retire pour de bon une notification d'un destinataire et dit si elle était là : pour
  une application dont le centre laisse ses membres jeter une notification. Un stockage de l'application l'ajoute.

### Sécurité

- Refuse `phil/standard-webhooks-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions d'avant ne sont plus acceptées.

### Modifié

- Chaque bouton du centre est décrit par le titre de sa notification : un lecteur d'écran qui va de bouton en bouton dit
  maintenant laquelle il archive ou marque comme lue.
- Les dépendances de développement acceptent `phil/sms-bundle` 0.4, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.3.

### Corrigé

- Un avis poussé dont l'adresse est trop longue garde son titre et son texte, et laisse l'adresse de côté : les deux
  textes étaient vidés, et le navigateur montrait un avis sans un mot.
- Un résumé dont le lien de désabonnement est en HTTP n'annonce plus la désinscription en un clic de la RFC 8058, qui
  demande HTTPS : derrière une redirection vers HTTPS, le bouton du client de courriel recevait un `403`. Un
  avertissement nomme le réglage à corriger, `framework.router.default_uri`.
- Une notification regroupée en retard, par un *worker* plus lent qu'un autre, ne fait plus reculer la date, l'acteur et
  les données du groupe : le groupe pouvait manquer le résumé suivant. Elle compte toujours pour une de plus.
- Le centre de notifications nomme le fuseau à côté de chaque heure : la nuit où l'heure recule, deux avis à une heure
  d'écart se lisaient pareil. Une copie de `_list.html.twig` prend `date('Y-m-d H:i T')`.

## 0.9.0-alpha - 2026-12-29

Voir [Mise à niveau depuis 0.8](doc/fr/installation.md#mise-à-niveau-depuis-08).

### Ajouté

- `ChannelConsent`, à qui il est demandé avant chaque texto si le destinataire les accepte encore, et `delivery.consent`,
  qui nomme celui de l'application.

### Corrigé

- La réponse à une modification, en JSON ou par une redirection selon `Accept`, porte `Vary: Accept`, pour qu'un cache
  garde les deux formes à part.
- Un service de poussée qui refuse un message pour de bon (`400`, `401`, `403`, `413`) est noté `rejected`, et Messenger ne
  réessaie plus. Une signature VAPID refusée est journalisée comme une erreur.
- Un résumé qui ne peut pas partir faute d'adresse courriel ne marque plus ses notifications comme envoyées.
- Une notification dont le corps est « 0 » l'affiche, dans le centre, le message éphémère et le résumé.

### Modifié

- **Rupture** : `DigestSender::send()` dit si le résumé est parti.
- **Rupture** : `ChannelOutcome` et `SkipReason` gagnent `Rejected`.
- Les dépendances de développement nomment `phil/phone`, que les essais emploient.

### Sécurité

- Une personne qui a répondu ARRÊT à `phil/sms-bundle` ne reçoit plus les textos du canal `sms`, dans les deux modes de
  livraison : les notifications continuaient de lui être envoyées. Le canal est sauté comme `opted_out`. Un numéro
  illisible, comme un numéro sans indicatif de pays quand `phil_sms.default_region` n'est pas réglé, ne reçoit pas de
  texto, et le journal le dit sans le numéro. Voir
  [Le consentement aux textos](doc/fr/channels.md#le-consentement-aux-textos).
- [Mercure](doc/fr/installation.md#mercure) demande un hub Mercure 1.1.10 ou plus récent, ou FrankenPHP 1.14.3 ou plus
  récent pour son hub intégré : sur Mercure 1.1.7 à 1.1.9, un seul abonné peut ralentir toute la publication du hub
  (GHSA-rfxm-m5vr-5j49, haute), ce qu'aucune version du bundle ni de ses dépendances ne ferme.

## 0.8.0-alpha - 2026-12-26

### Ajouté

- Un gabarit lit `%actor_known%`, `yes` ou `no` : si l'acteur a un nom à afficher.
- `NotificationsPrivacy` : avec `phil/privacy-bundle` 0.6.4 ou plus récent, les notifications, les préférences et les
  abonnements de poussée d'un membre font partie de ses demandes d'accès et d'effacement, qui les laissaient de côté tant
  que l'application n'écrivait pas les siens. L'effacement supprime aussi les notifications que les autres ont reçues au
  sujet du membre, et le retire de celles qu'il a causées. Retirez votre exportateur et votre effaceur : voir
  [Mise à niveau depuis 0.7](doc/fr/installation.md#mise-à-niveau-depuis-07) et [Vie privée](doc/fr/privacy.md).
- `phil_notifications.member_subject_type` : le type d'un sujet qui nomme un membre, `member` par défaut.
- `MemberNotifications`, que les deux magasins du bundle implémentent, et `DbalPreferences::chosenBy()`, null pour un
  destinataire qui n'a jamais choisi.
- `SendDigests` et `SendDigest` prennent `since`, jusqu'où le résumé regarde en arrière, comme `Digests::sweep()` et
  `Digests::send()` ; `DigestFrequency::since()` le calcule.
- Le premier résumé après une panne contient les jours manqués : avec `store: dbal`, le port `DigestRuns` garde jusqu'où
  chaque fréquence a été balayée. Voir [Après une panne](doc/fr/digest.md#après-une-panne).

### Modifié

- **Rupture** : un message de clavardage est du texte brut. Chez Slack, du gras, un lien ou une mention écrits dans une
  traduction s'affichent tels quels ; chez Discord, aucune mention n'appelle personne ; ailleurs, une espace sans chasse
  coupe les mentions et les balises. Nouvelle option `chat_services` pour les transports du chatter qui ne se nomment
  pas `discord` ou `slack`.
- **Rupture.** Avec `store: dbal`, une migration crée la table `phil_notification_digest_run` ; les résumés échouent sans
  elle. Voir [Mise à niveau depuis 0.7](doc/fr/installation.md#mise-à-niveau-depuis-07).
- **Rupture.** Un résumé laisse de côté les types sans le canal `email`, et ceux dont le destinataire a refusé le
  courriel : il les contenait, si bien que qui refusait les courriels d'un type le recevait quand même par courriel. Ils
  ne prennent aucune place dans `digest.limit`.
- **Rupture.** `Digests` prend les `NotificationTypes`, et `NotificationRepository::undigested()` les types à garder.
- **Rupture.** `NotificationRepository::markDigested()` prend les notifications, et non plus leurs identifiants, et
  `undigestedCount()` rejoint l'interface.
- **Rupture.** Une notification `fan_out` qu'aucun canal n'a prise finit en `failed`, et non plus en `sent` : voir
  Corrigé.
- **Rupture.** `DigestSender::send()` prend `int $left` : un résumé qui dépasse `digest.limit` dit combien d'autres
  notifications attendent dans le centre, alors que le reste pouvait n'entrer dans aucun résumé, sans un mot.
- Le pied d'un résumé ne dit plus que le destinataire l'a choisi, ce qui est faux du résumé qu'un site envoie par
  défaut.
- `Digests::sweep()`, sans bus, compte les résumés envoyés, et non plus les destinataires sans contact.
- Les notifications de deux sites au même sujet ne se regroupent plus en une seule, ni ne se remplacent dans le
  navigateur : celle qui restait portait le nom du premier site et les données du second.
- Les dépendances de développement nomment `symfony/dom-crawler`, que les tests fonctionnels emploient.
- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.4.
- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.8, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.7.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Le centre le dit quand une notification ne peut pas être marquée lue ou archivée : un refus, une connexion perdue ou
  une session terminée ne changeaient rien, sans un mot.
- Marquer une notification lue retire sa mention « (non lue) », les marquer toutes lues retire aussi leurs boutons, et
  le nombre que la cloche donne aux lecteurs d'écran suit celui qui est affiché. Le focus n'est plus perdu avec le
  bouton pressé.
- Une notification `fan_out` qu'aucun canal n'a prise — pas d'adresse, pas d'expéditeur, une poussée refusée — n'est
  plus comptée comme envoyée, ni tenue pour livrée par la fenêtre des doublons ; Messenger retente un refus.
- Un destinataire dont l'annuaire ne donne d'adresse que pour un canal y est servi : l'adresse qui manquait à l'autre,
  courriel ou texto, faisait échouer toute la livraison. Il est sauté comme `no_contact`.
- Une notification d'un type réglé `digest: false` part par courriel sur-le-champ et ne revient plus dans le résumé.
- Une notification qui arrive pendant qu'on lit, ou archive, celle où elle se regroupe reste non lue au lieu de s'y
  joindre sans être vue. Deux notifications regroupées en même temps comptent toutes les deux.
- Une notification lue, archivée ou regroupée pendant que se construit un résumé n'y part plus dans son ancien état, et
  n'est plus tenue pour envoyée.
- Sans Twig, le lien signé d'un résumé montre le bouton qui l'arrête, alors qu'il ne montrait que la question.
- [Préférences](doc/fr/preferences.md) dit de relire les réglages juste avant `save()`, qui les remplace tous.

### Sécurité

- Un navigateur qu'un autre membre a utilisé ne continue plus d'afficher les notifications du précédent : le bouton Web
  Push demande au site si l'abonnement est celui du membre, par la nouvelle route `phil_notifications_push_status`, et
  le retire sinon. Une application qui déclare à la main les routes de poussée ajoute celle-ci, sans quoi le bouton ne
  peut pas être affiché. Nouveau contrôleur `web-push-logout`, pour retirer l'abonnement à la déconnexion : posez-le sur
  votre formulaire.
- Le nom d'un membre ou un titre qu'il a choisi, comme `@everyone` ou `<!channel>`, n'appelle plus tout un salon Discord
  ou Slack quand une notification y est publiée.
- Une livraison d'un réseau que ce site n'a pas réussi à recevoir n'est plus tenue pour traitée, ce qui la perdait à la
  tentative suivante : avec le magasin de phil/standard-webhooks-bundle, son identifiant et la notification forment une
  seule transaction.
- Ce magasin garde à part les identifiants de chaque origine, pour qu'un site ne puisse pas faire ignorer la
  notification d'un autre en envoyant son identifiant d'abord. Une livraison traitée avant la mise à niveau peut être
  livrée une fois de plus si elle est renvoyée après.
- Un abonnement de poussée dont la clé publique n'est pas un point de la courbe P-256 est refusé par un `422`, et celui
  qui était déjà gardé est laissé de côté. Un membre qui envoyait une telle clé faisait échouer chaque livraison qui lui
  était destinée et, sans bus, privait de la notification les destinataires suivants.
- Un navigateur pour lequel aucun message ne peut être chiffré n'arrête plus les autres navigateurs du membre et, sans
  bus, une erreur sur un destinataire n'arrête plus les autres : la première est lancée une fois chacun servi.
- Le lien signé d'un résumé, suivi après l'effacement du membre, n'écrit plus de ligne avec son identifiant :
  `KnownRecipientUnsubscriber` se place devant les préférences `dbal`.
- Un résumé que Messenger retente ne perd plus les notifications sorties de sa fenêtre entre-temps : le message porte
  jusqu'où il regarde en arrière. Le calendrier le compte depuis l'exécution prévue, pour qu'une exécution traitée en
  retard ne laisse aucun trou après la précédente. Les messages déjà en file se lisent toujours. Voir
  [Résumé et conservation](doc/fr/digest.md#un-résumé-retenté).

## 0.7.2-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/standard-webhooks-bundle` 0.7, la version mineure publiée le
  2026-12-18, et aucune plus ancienne.
- Un test tient la cloche et la liste à leur nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Sécurité

- [Mercure](doc/fr/installation.md#mercure), dans l'installation, demande FrankenPHP 1.14.2 ou plus récent pour son hub
  intégré : cette version embarque Mercure 1.1.9 et corrige treize failles de FrankenPHP, dont une haute, qu'aucune
  version du bundle ni de ses dépendances ne ferme.
- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.7.1-alpha - 2026-12-18

### Modifié

- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, comme la 0.5.
- Exige `phil/standard-webhooks` 0.2, pour le `isSignedByAnyOf()` qu'appelle `RemoteNotificationController` ; la 0.1
  n'est plus acceptée.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/http-client`, `symfony/mime` et `symfony/routing` avant la 8.2.2 quand ils sont installés : le paquet
  s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client`
  `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/mime` `CVE-2026-149604`
  (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.7.0-alpha - 2026-12-16

### Modifié

- `remote.origins` nomme chaque origine avec les clés `whpk_` ou `whsec_` qui signent ses livraisons, comme
  `{events: ['whpk_...']}` ; la liste de noms de la 0.6 est refusée à la construction. `RemoteNotificationController`
  prend cette table en troisième argument, et demande `phil/standard-webhooks` 0.2, pour
  `VerifiedWebhook::isSignedByAnyOf()`.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/standard-webhooks-bundle` 0.5, la version mineure publiée le
  2026-12-11, et aucune plus ancienne.

### Sécurité

- Un site d'un réseau ne peut plus envoyer de notifications sous l'origine d'un autre. phil/standard-webhooks-bundle
  accepte une livraison signée par la clé de n'importe quel expéditeur, et `RemoteNotificationController` croyait
  ensuite sur parole l'origine que nommait sa charge utile : un site dont la clé était vérifiée pouvait livrer sous
  n'importe quelle origine de `remote.origins`. La livraison est maintenant refusée par un `422` si aucune clé de
  l'origine qu'elle nomme ne l'a signée.
- Les points de terminaison de Web Push ne lisent plus en entier un corps plus long qu'un abonnement. Ils refusaient un
  corps sur son seul `Content-Length` déclaré, puis le lisaient en entier : un corps découpé (chunked), qui n'en déclare
  aucun, ou une longueur fausse, passait en mémoire en entier avant que la limite de 4096 octets s'applique. Le corps
  est maintenant lu jusqu'à un octet au-delà de la limite, et répondu `413` au-delà, quelle que soit sa longueur
  déclarée.
- Exige `symfony/http-foundation` en 8.2.2 ; refuse `symfony/mailer` avant la 8.2.2 quand il est installé : les versions
  de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les
  avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726`
  (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733`.

## 0.6.0-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-turbo`, `symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles
  les composants répondent ; les versions antérieures ne sont plus acceptées.

### Ajouté

- `RenderedNotification` prend un `unsubscribeUrl`, le lien HTTPS absolu qui désabonne le destinataire sur-le-champ ;
  le canal `email` du mode `first_success` le met dans `List-Unsubscribe`, avec
  `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, le désabonnement en un clic de la RFC 8058 que les grands
  fournisseurs de courriel demandent d'un courriel commercial. Un lien qui n'est pas un seul URI HTTPS, ou qui contient
  une virgule, une espace ou un caractère de contrôle, est refusé par `InvalidNotification` ; le toast ne le porte
  jamais. La signature DKIM du transport doit couvrir les deux en-têtes.
- `NotificationRepository::unmarkDigested()` rend au résumé suivant les notifications d'un résumé qui n'est pas parti.
  Une implémentation propre à l'application l'ajoute.
- `DeliveryDedupe::beginBroadcast()` et `NotificationDedupe::BROADCAST_SCOPE` : avec `delivery.dedupe` activé, les
  canaux de diffusion d'un type reçoivent une seule publication par fenêtre, sous une clé qui leur est propre, tirée du
  type et de ce qui fait la notification, dans la portée `phil_notifications.broadcast`, qui ne nomme aucun
  destinataire. Un `SendNotification` livré de nouveau après sa diffusion ne la publie plus deux fois ; une publication
  qui lève une exception libère la clé pour la nouvelle tentative. Une implémentation propre à l'application ajoute la
  méthode.

### Modifié

- `SendNotificationHandler` met en file les messages par destinataire par lots de 500, et `Digests::sweep()` les
  messages `SendDigest` d'une page en un seul lot, par le `BatchDispatcher` de Messenger : un transport qui envoie
  plusieurs messages à la fois (Doctrine, Redis, AMQP, Amazon SQS) fait une requête par lot plutôt qu'une par
  destinataire. `symfony/messenger` 8.2 ou plus récent, qui l'apporte, est exigé quand il est installé.
- `doc/delivery.md` demande `delivery.dedupe` dès qu'un *worker* traite les notifications, puisque Messenger peut livrer
  deux fois un `SendNotification`.
- `NotificationRepository::markDigested()` ne marque que les notifications qu'aucun résumé ne tient encore, et renvoie
  leurs identifiants ; il ne renvoyait rien. Un résumé marque ses notifications avant le départ du courriel, ne tient
  que celles qu'il a marquées, et les rend quand l'expéditeur lève une exception : quand deux résumés du même
  destinataire sont construits en même temps — deux *workers* sans verrou partagé, un `SendDigest` que Messenger livre
  de nouveau —, aucune notification ne va dans les deux. Le magasin DBAL marque chaque notification par sa propre mise
  à jour conditionnelle.
- L'alias de la branche `main` est `0.6.x-dev`, la version mineure qu'ouvrent ces changements, pour que les paquets
  qui exigent la 0.6 s'installent à côté de la branche principale.

## 0.5.2-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.
- L'expéditeur Web Push demande `minishlink/web-push` 11.0.1 ou plus récent : il construit ses clés VAPID avec
  l'instance `JWKFactory` de `web-token/jwt-library` 4.3, dont les méthodes statiques qu'appelait 11.0.0 sont dépréciées
  depuis 4.3.0 et disparaissent en 5.0.

### Corrigé

- `DbalPreferences::save()` n'échoue plus quand deux premiers enregistrements du même destinataire se rencontrent, par
  exemple une double soumission du formulaire de réglages : la seconde insertion heurte la clé primaire, sa transaction
  est annulée, et l'enregistrement est refait une fois, ce qui trouve la ligne qu'a écrite le premier et l'écrase, au
  lieu de lever `UniqueConstraintViolationException`. Le destinataire est vérifié avant que la ligne soit lue, comme il
  l'était avant l'insertion.

### Sécurité

- [Mercure](doc/fr/installation.md#mercure) dans l'installation demande un hub Mercure 1.1.7 ou plus récent, ou
  FrankenPHP 1.14.1 ou plus récent pour son hub intégré : cette version corrige treize failles du hub, dont cinq
  élevées, qu'aucune version du bundle ou de ses dépendances ne ferme.

## 0.5.1-alpha - 2026-12-02

### Corrigé

- Chaque pluriel du catalogue `phil_notifications+intl-icu` (`centre.unread`, `digest.subject.daily`,
  `digest.subject.weekly`) nomme la catégorie `one` à côté de son `=1` exact, comme le demandent les règles du pluriel
  de l'anglais et du français pour les nombres entiers et comme le cherche un outil de traduction ; le texte de `=1`
  reste, et `one` prend le singulier.

## 0.5.0-alpha - 2026-12-01

### Ajouté

- Un transport Mailer qui dépasse la limite de son propre `rate_limiter`, le plafond du compte chez le fournisseur
  partagé par chaque paquet qui envoie par lui, est pris en charge : `MailerChannelSender` le rapporte comme `Refused`,
  pour que le mode `first_success` passe au canal suivant, et `DigestHandler` lève une
  `RecoverableMessageHandlingException` dont le délai est celui du limiteur, pour que Messenger envoie le résumé de
  nouveau une fois que le limiteur le permet. Voir
  [Livraison](doc/fr/delivery.md#ce-qui-passe-au-canal-suivant).

### Modifié

- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.4, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- L'horaire `phil_notifications` est avec état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_notifications` de Symfony 8.2, pour qu'un processus
  qui redémarre reprenne là où le dernier s'est arrêté, envoie une fois une exécution manquée, et s'exécute sous le
  verrou `scheduler_phil_notifications` de `lock.factory` quand ce service existe. Le propre
  `scheduler.schedules.phil_notifications` de l'application l'emporte sur ces options ; la doc dit comment partager le
  pool et le verrou entre les hôtes.
- Suggère `ext-intl`, avec lequel le traducteur formate les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`centre.unread`, `digest.subject.daily`, `digest.subject.weekly`) sont des
  messages ICU du catalogue `phil_notifications+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever
  au traducteur une `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier,
  comme le demandent ses règles du pluriel. Un nombre est imprimé dans le format de la locale (`1,000,000`,
  `1 000 000`). Une application qui remplace une de ces clés la déplace dans son propre catalogue
  `phil_notifications+intl-icu`, en ICU MessageFormat.

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  passent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Corrigé

- La passe de compilation qui retire des gestionnaires Messenger s'exécute avant celle de
  `symfony/messenger`, que Symfony 8.2 enregistre dans son propre bundle à la priorité par défaut : le conteneur ne
  manque plus de se construire avec un localisateur de gestionnaires qui nomme un service retiré.

## 0.4.0-alpha - 2026-11-24

Chaque résumé porte un lien signé qui l'arrête, dont l'application importe la route,
et les préférences `config` avec un résumé pour tous ont besoin d'un moyen de l'enregistrer. Voir
[Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03).

### Ajouté

- La partie texte du résumé, `@PhilNotifications/email/digest.txt.twig` (`digest.text_template`), chaque notification
  avec l'adresse de son sujet.
- Les liens d'un résumé, `DigestLinks` : la page des préférences de notification de l'application
  (`digest.preferences_route`) et un lien signé qui arrête le résumé, valide un an, dans le pied, dans la partie texte
  et dans `List-Unsubscribe` avec `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058) ; les gabarits lisent
  `preferences_url` et `unsubscribe_url`.
- `DigestUnsubscriber` (`digest.unsubscriber`), implémenté par `DbalPreferences`, qui met le résumé d'un destinataire
  à `never` et garde le reste de ses réglages ; `digest.unsubscribe`, actif par défaut.
- `DigestUnsubscribeController` et `config/digest_routes.php`, importés hors du pare-feu de connexion : un `POST`
  signé arrête le résumé sans jeton CSRF ni confirmation, un `GET` ne change rien et montre
  `@PhilNotifications/digest/unsubscribe.html.twig` avec un bouton, un lien non signé, modifié ou expiré reçoit un
  `403`.

### Modifié

- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.2, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- `NotifierChannelSender` envoie `sms`, `push` et `chat` par les transports du texter et du chatter de Notifier, les
  services `texter.transports` et `chatter.transports`, au lieu du texter et du chatter.
- `MailerDigestSender` reçoit un `DigestLinks` et le gabarit texte comme ses deux derniers arguments, facultatifs, et
  donne au résumé une partie texte.
- Avec les préférences `config` et un `defaults.digest` autre que `never`, le conteneur refuse de se construire à
  moins que `digest.unsubscriber` nomme un service ou que `digest.unsubscribe` soit faux.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8,
  `symfony/translation-contracts` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, …).

### Sécurité

- Les canaux du mode `first_success` ne passent jamais par `MailerInterface`, le texter ou le chatter, qui mettaient
  sur le bus un message contenant l'adresse ou le numéro de téléphone et le texte quand `framework.notifier.message_bus`
  est fixé ou que le message est routé : ils envoient par les transports de Mailer et de Notifier, et le refus d'un
  fournisseur est connu tout de suite.
- Le résumé n'avait pas de partie texte, si bien que Mime en tirait une du HTML sans les adresses de ses liens, aucun
  lien vers les préférences que nommait son pied, et aucun moyen de l'arrêter depuis le courriel : un courriel
  récurrent sans `List-Unsubscribe` ni désabonnement en un clic, ce que les grands fournisseurs de courriel demandent à
  leurs expéditeurs.

## 0.3.0-alpha - 2026-11-20

Un type peut essayer ses canaux l'un après l'autre jusqu'à ce qu'un fournisseur accepte la notification, et chaque
livraison peut retenir les doublons et compter contre une limite par destinataire. `WebPushSender::send()`,
`NotificationDispatcher::deliver()` et le constructeur de `MailerDigestSender` changent. Voir
[Mise à niveau depuis 0.2](doc/fr/installation.md#mise-à-niveau-depuis-02).

### Ajouté

- L'option `delivery` d'un type, `fan_out` par défaut ou `first_success`, et `DeliveryMode`. En `first_success`, les
  canaux hors du centre sont essayés dans l'ordre du type, tout de suite, dans le message `SendNotification` du
  destinataire, jusqu'à ce que l'un soit accepté par son fournisseur ; le centre, son toast et les canaux de diffusion
  restent hors du repli.
- `ChannelSender`, le port d'un canal envoyé tout de suite, autoconfiguré et interrogé avant les expéditeurs du
  bundle : `NotifierChannelSender` pour `sms`, `push` et `chat` par le texter et le chatter de Notifier, et
  `MailerChannelSender` pour `email`, un courriel en texte brut par les transports de Symfony Mailer, depuis
  `delivery.from`. Seule une `TransportExceptionInterface` de Notifier ou de Mailer, ou un refus des services de
  notification poussée, passe au canal suivant ; toute autre exception remonte.
- `ChannelOutcome` : `Accepted`, `Unreachable` ou `Refused`, la réponse d'une tentative.
- `SkipReason` : un canal sauté comme `opted_out`, `quiet_hours`, `no_contact` — vérifié canal par canal contre les
  `EmailRecipientInterface` et `SmsRecipientInterface` du répertoire, et les abonnements Web Push —, `circuit_open`,
  `unavailable` ou `refused`. Un courriel laissé au résumé compte comme accepté.
- `ChannelCircuits` et son adaptateur `ChannelBreakers` : avec phil/circuit-breaker-bundle, le circuit
  `notifications.<channel>.<transport>` ou `notifications.<channel>` garde son canal, sauté tant qu'il est ouvert, un
  refus enregistré comme un échec et une acceptation comme un succès.
- `DeliveryDedupe`, `DedupeTicket` et l'adaptateur `NotificationDedupe`, avec `delivery.dedupe` : la même notification
  est livrée à un destinataire une fois par fenêtre, 300 secondes par défaut ou le `dedupe_ttl` du type, réservée de
  façon atomique avec phil/idempotency avant la limite de débit, libérée après un refus de la limite, un échec total ou
  une exception ; le centre la garde une fois par fenêtre. La clé est le `dedupeKey` du message, ou son sujet, ses
  données, son acteur et son origine, avec le type et le destinataire.
- `SendNotification::$dedupeKey`, et l'argument `dedupeKey` de `Notifications::send()` et de `sendToAudience()`.
- `RecipientRateLimit` et `delivery.rate_limiter` : un limiteur de symfony/rate-limiter, nommé dans la configuration,
  dépensé une fois par destinataire et par livraison avec un canal hors du centre ; un type `urgent` passe, et un refus
  laisse la notification dans le centre.
- `delivery.single_server`. Dans l'environnement prod, un pool de cache de la fenêtre ou un stockage de limiteur local
  à chaque serveur est refusé, avec `StoreLocality` et `RateLimitGuard` de phil/rate-limit, à moins qu'il soit `true`.
- `DeliveryResult` — `sent`, `duplicate`, `rate_limited` ou `failed`, les canaux qui ont pris la notification, le
  canal qu'a choisi `first_success` et la raison de chaque canal sauté —, levé comme `NotificationDelivered` et
  journalisé sans le destinataire.
- `DeliveryFailed`, levée en dernier quand aucun canal n'a pris la notification et que l'un a été refusé ou retenu par
  son circuit, pour que Messenger réessaie. Sans bus, un message pour plusieurs destinataires livre d'abord à chacun
  d'eux, et la diffusion attend la nouvelle tentative.
- `Channels::reaches()` et `Channels::base()`.
- `DeliveryPolicy`, qui contient les expéditeurs de canal, la fenêtre, la limite et les disjoncteurs de
  `NotificationDispatcher`.
- La documentation de la livraison : les modes, pourquoi `framework.notifier.message_bus` reste désactivé, accepté
  voulant dire accepté par le fournisseur, la fenêtre, la limite, les disjoncteurs et le résultat.

### Modifié

- `WebPushSender::send()` renvoie un `ChannelOutcome`. `MinishlinkWebPushSender` répond `Accepted` quand un service de
  notification poussée a pris le message, `Unreachable` sans abonnement ou quand chacun a été oublié après un `404` ou
  un `410`, et `Refused` sinon.
- `NotificationDispatcher::deliver()` renvoie un `DeliveryResult`. Les lignes qu'il journalisait pour un canal sans
  adresse, sans Notifier ou sans expéditeur Web Push sont remplacées par l'unique ligne du résultat.
- `MailerDigestSender` envoie par un `TransportInterface` de Mailer, le service `mailer.transports`, rendu d'abord par
  le `BodyRendererInterface` facultatif, au lieu de `MailerInterface`. Le résumé est retiré sans `mailer.transports`,
  comme il l'était sans `mailer`.
- Le test WebPush ignore l'avis que journalise la bibliothèque quand ni GMP ni BCMath n'est chargé, ce qui dépend de
  la compilation de PHP.

### Sécurité

- Un résumé ne passe plus par `MailerInterface`, qui mettait sur le bus un `SendEmailMessage` contenant l'adresse et
  chaque ligne du résumé quand l'application le routait. La documentation dit de ne pas router `SendEmailMessage`,
  `SmsMessage` et `ChatMessage`, qui contiennent des adresses et du texte, et un test montre ce qu'ils portent.
- `InvalidNotification` nomme un identifiant, une clé ou une valeur refusés par leur longueur, jamais par leurs premiers
  caractères, qui pouvaient être une adresse dans les journaux ou dans un message échoué.
- La ligne de journal d'une livraison omet le destinataire.

## 0.2.0-alpha - 2026-11-18

Les destinataires, les identifiants et les clés des trois tables se comparent octet par octet sur MySQL
et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- `NotificationTables::configure()` reçoit la plateforme de la connexion comme quatrième argument, et l'écouteur de
  schéma la lui donne : sur MySQL et MariaDB, `id`, `recipient`, `type`, `actor`, `subject_type`, `subject_id` et
  `group_key` de `phil_notifications`, `recipient` de `phil_notification_preferences` et `id` et `recipient` de
  `phil_notification_push_subscriptions` prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`.
  PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, le destinataire `member:ann` lisait,
  marquait comme lues et effaçait les notifications de `member:Ann`, partageait ses préférences et recevait ce qui
  allait à ses abonnements de notification poussée : le magasin sélectionne par destinataire en SQL.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `Notification`, faite de références seulement — un type, un destinataire, un acteur, une `SubjectReference` et
  jusqu'à seize identifiants dans `NotificationData` —, non lue, lue ou archivée, qui regroupe une semblable venue plus
  tard dans son compte ; `Identifiers` vérifie chaque clé et chaque identifiant, et refuse les espaces et `@`.
- `NotificationType` et `NotificationTypes`, déclarés sous `phil_notifications.types` : les canaux de chaque
  destinataire, les canaux de diffusion où l'on publie une fois, le regroupement, le résumé, le toast, l'importance et
  les clés de traduction ; `Channels`.
- `Notifications::send()` et `sendToAudience()`, qui vérifient tout à l'appel ; `SendNotification`, un message
  Messenger d'identifiants séparé en un message par destinataire par `SendNotificationHandler` ; `AudienceProvider`.
- `NotificationDispatcher` : le centre avec des toasts, le courriel laissé au résumé, des heures de silence qui
  retiennent ce qui interrompt, des canaux désactivés par type, Web Push par `WebPushSender`, les autres canaux par
  Symfony Notifier à l'adresse de `RecipientDirectory`, et les canaux de diffusion ; `OutgoingNotification`, dont le
  message de clavardage porte le titre et le corps.
- `WebPushMessage`, ce qu'envoie un `WebPushSender` : la charge utile, gardée dans un enregistrement chiffré,
  l'urgence tirée de l'importance du type, le sujet d'un type qui regroupe et la durée de vie.
- Web Push sous `phil_notifications.web_push` : `PushSubscription`, un point de terminaison sur un hôte HTTPS public et
  deux clés ; `PushSubscriber`, qui vérifie le service de notification poussée contre `push_services` ;
  `PushSubscriptions`, avec `DbalPushSubscriptions` et `InMemoryPushSubscriptions`, un nombre borné de navigateurs par
  destinataire ; `MinishlinkWebPushSender` sur minishlink/web-push, par Symfony HttpClient avec les réseaux privés
  refusés, qui oublie les abonnements qu'un service de notification poussée ne connaît plus ; `VapidKeys` et
  `phil:notifications:vapid-keys` ; `PushSubscriptionController` et `config/push_routes.php` ; le composant
  `PhilNotifications:WebPush`, le contrôleur Stimulus `web-push` et le service worker `push-worker.js`.
- `NotificationRenderer`, qui écrit une notification quand elle est montrée à partir des gabarits de son type dans le
  domaine `phil_notifications`, le sujet étant résolu par des services `SubjectResolver`.
- `NotificationPreferences` et `RecipientSettings` — résumé, `QuietHours`, refus, locale —, avec
  `ConfiguredPreferences` et `DbalPreferences`.
- `NotificationRepository`, avec `DbalNotificationRepository` — un compte indexé pour la cloche, une mise à jour pour
  regrouper — et `InMemoryNotificationRepository` ; `NotificationTables`, ses instants dans des colonnes
  `datetime_utc_immutable`, et `NotificationSchemaListener`.
- `Digests`, `SendDigests`, `SendDigest` et `MailerDigestSender`, pour les résumés quotidiens et hebdomadaires, dont le
  `TrackingHeader` ne suit ni ouvertures ni clics à moins que le destinataire y ait consenti par
  `EmailTrackingConsent` ; `Retention`, `PurgeNotifications` et `phil:notifications:purge` ; `NotificationSchedule`
  pour Symfony Scheduler.
- `CurrentRecipient`, sans valeur par défaut : l'application nomme ses membres par un identifiant stable, et
  `CheckedCurrentRecipient` refuse celui qui ressemble à une adresse courriel ; `NoCurrentRecipient` faute
  d'identifiant, et le conteneur s'arrête quand Symfony Security est installé et que le centre n'en a aucun.
- Le centre : `CentreController` et ses routes, `CentreRequest` et son jeton CSRF sans état, `CentreView` et les
  composants `PhilNotifications:Bell`, `PhilNotifications:List` et `PhilNotifications:Toasts`, avec leurs gabarits,
  leurs traductions en anglais et en français et une feuille de style sur les jetons de PHIL UX.
- `MercureToasts`, qui journalise un hub qui ne peut publier et ne fait pas échouer la livraison, et `FlashToasts`, et
  le contrôleur Stimulus `notifications`, qui respecte `prefers-reduced-motion`.
- `RemoteNotificationReceiver`, `ForwardingRemoteReceiver`, `RemoteNotification` et `RemoteNotificationController`,
  qui reçoivent les notifications d'un réseau signées selon Standard Webhooks.
- `PhilNotificationsBundle`, sa configuration et `NotificationsPass` ; avec AssetMapperBundle, les contrôleurs, la
  feuille de style et le service worker associés dans son extension `asset_mapper`.
- Les bancs d'essai du compte des non-lues et de la livraison.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
