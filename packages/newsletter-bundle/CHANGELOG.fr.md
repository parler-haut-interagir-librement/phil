<!-- phil-dev source-sha256=d0c463a29c55652709121cb2e9197f32502e23e1ce7f57e0e52341e11fbd64ba -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/newsletter-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.11.0-alpha.

### Sécurité

- La preuve d'un consentement cite le texte que la page a montré. Il était refait à l'envoi du formulaire : une liste
  renommée entre-temps laissait la preuve d'un texte que personne n'avait lu. Les pages envoient maintenant l'empreinte
  de leur texte ; si elle diffère, elles répondent `422`, ne gardent rien et montrent le nouveau texte. La confirmation
  nomme sa liste, et sa preuve aussi.
- Une inscription que personne ne confirme est supprimée après 30 jours, `confirmation.expire_after`, comme une
  inscription refusée parce que son domaine ne reçoit pas de courrier : l'adresse était gardée sans fin, et quelqu'un
  d'autre a pu la saisir. La planification `newsletter` le fait chaque heure ; sans le Scheduler, lancez
  `phil:newsletter:purge` chaque jour. La table des adhésions gagne un index : voir
  [Mise à niveau depuis 0.10](doc/fr/storage.md#mise-à-niveau-depuis-010).
- Les messages envoyés à chaque personne et ses clics sont supprimés après 13 mois, `retention.recipients` ; ils étaient
  gardés jusqu'à l'effacement de la personne. Les totaux des liens et les comptes des exécutions restent : pour une
  campagne plus ancienne, lisez ces comptes plutôt que `Campaigns::results()`. La même planification et la même commande
  les suppriment ; leurs deux tables gagnent un index. Voir
  [Combien de temps c'est gardé](doc/fr/tracking.md#combien-de-temps-cest-gardé).
- `previous_secrets` permet de changer de secret sans rien perdre : les liens et les adresses de retour signés sous un
  ancien secret marchent encore, les adresses supprimées le restent et les preuves de consentement se retrouvent. Un
  nouveau secret cassait tous les liens de désinscription, et laissait écrire de nouveau à une adresse effacée qui avait
  porté plainte. Avec `previous_links: false`, pour un secret qui a fui, les anciens liens et adresses de retour sont
  refusés et le reste est gardé. Voir [Changer le secret](doc/fr/configuration.md#changer-le-secret).
- Refuse `phil/standard-webhooks-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions d'avant ne sont plus acceptées.

### Ajouté

- `confirmation.link_lifetime`, sept jours par défaut, règle combien de temps le lien d'une confirmation marche, ce qui
  peut être moins long que son inscription n'est gardée : trois jours et sept jours, par exemple.
  `confirmation.expire_after` accepte maintenant moins de sept jours, jusqu'à cette durée.
- `retention.ended` supprime un abonnement ce temps après que la personne a quitté la liste, et oublie son adresse quand
  elle n'en a pas d'autre ; éteint par défaut. La preuve du consentement et les adresses supprimées restent. Voir
  [Les listes et les abonnés](doc/fr/subscriptions.md#les-listes-et-les-abonnés).
- `inactivity` demande à toute personne qui n'a rien fait depuis longtemps, douze mois par défaut, si elle veut rester,
  une seule fois, puis met fin aux abonnements de celles qui n'ont pas répondu 30 jours après le départ du message ;
  éteint par défaut. Un clic n'est pas une action. `Subscriptions::recordAction()` en garde une que le bundle ne voit
  pas. La table des abonnés gagne deux colonnes et un index : voir
  [Les abonnés silencieux](doc/fr/subscriptions.md#les-abonnés-silencieux) et
  [Mise à niveau depuis 0.10](doc/fr/storage.md#mise-à-niveau-depuis-010).

### Modifié

- **Rupture** pour un dépôt à vous : `SubscriberRepository` déclare `unconfirmed()`, `removeUnconfirmed()`, `ended()`,
  `removeEnded()`, `recordAction()`, `inactive()`, `markAskedToStay()`, `unanswered()` et `claimUnanswered()`. L'énum
  `ConsentSource` gagne les cas `Expiry`, `Renewal` et `Inactivity`, et `LinkPurpose` le cas `Stay`.
- **Rupture** pour un dépôt à vous : `DeliveryRepository` déclare `purge()`, et `EngagementRepository`
  `purgeRecipientClicks()`.
- **Rupture :** une copie de `subscribe.html.twig` ou de `preferences.html.twig` dans l'application doit contenir le
  champ caché `consent`, avec `fingerprint` pour valeur : voir
  [La preuve du consentement](doc/fr/subscriptions.md#la-preuve-du-consentement).
- **Rupture** pour un limiteur à vous : `ConfirmationThrottle::allowsConfirmation()` prend la liste en deuxième
  argument.
- **Rupture** pour un dépôt à vous : `DeliveryRepository::claim()` prend l'instant en deuxième argument, et
  `interrupt()` et `requeueInterrupted()` sont nouveaux. Un `match` sur `DeliveryStatus` a besoin du cas `Interrupted`.
- Chaque preuve de consentement garde le nom que sa liste avait à ce moment, donné par l'export dans `list` ;
  `list_name_now` est le nom actuel. Les preuves déjà écrites n'en ont pas. La table des preuves gagne la colonne
  `list_name` : voir [Mise à niveau depuis 0.10](doc/fr/storage.md#mise-à-niveau-depuis-010).
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Une personne qui demande deux listes de suite reçoit la confirmation de chacune : le délai entre deux confirmations
  comptait la personne, pas la liste, et la seconde demande attendait sans courriel.
- Un message envoyé une deuxième fois, après l'arrêt d'un *worker* avant qu'il ait noté le premier envoi, porte le même
  `Message-ID`, pour que la boîte reconnaisse la copie. La documentation le promettait pour les confirmations, et rien
  ne le faisait.
- Un profil arrivé à son plafond du jour ne dépense plus la cadence du domaine destinataire, et ses messages attendent
  tout de suite le lendemain, au lieu de redemander chaque minute.
- Un message dont le *worker* a été arrêté pendant l'envoi est clos comme `interrupted` après une heure, avec un
  avertissement, et son exécution se termine ; il restait `sending` pour toujours. Il ne repart pas de lui-même, car il
  est peut-être parti : `SendRuns::sendInterrupted()` le renvoie si vous le décidez. La table des envois gagne une
  colonne et un index : voir [Mise à niveau depuis 0.10](doc/fr/storage.md#mise-à-niveau-depuis-010).
- Les tables de la brique sont dans le schéma que Doctrine compare : l'écouteur qui les y ajoute n'était jamais
  enregistré, donc `doctrine:migrations:diff` n'écrivait rien pour elles, ou leur suppression une fois créées. Une
  application qui enregistrait elle-même `NewsletterSchemaListener` retire ce service.

## 0.10.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; une personne dont l'adresse a été prise pour une autre doit
s'abonner de nouveau, et la migration s'arrête si deux personnes ayant modifié une campagne ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.9](doc/fr/storage.md#mise-à-niveau-depuis-09). Sur PostgreSQL, il n'y a
rien à exécuter. Si une migration qui retirait les index uniques a été exécutée sur MySQL, supprimez les doublons écrits
depuis, puis le prochain diff les rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit les tables
avec leurs lignes ; d'ici là, les anciennes contraintes refusent toujours les doublons.

### Sécurité

- Sur MySQL et MariaDB, `muller@example.com` s'abonne après `müller@example.com` : l'écouteur de schéma ne donnait pas
  sa plateforme à `NewsletterSchema::configure()`, si bien que les tables créées par `doctrine:migrations:diff`
  ignoraient la casse et les accents. La deuxième adresse était prise pour la première, rien n'était écrit pour elle et
  aucune erreur n'était levée. Les clés prennent maintenant la collation `utf8mb4_bin` que la documentation promettait.
- Un compte ne lit, ne lie et n'efface que les abonnements de son propre identifiant externe, et non plus ceux d'un
  identifiant qui en diffère par la casse, les accents ou une espace finale.
- Avec `approval.four_eyes`, quand deux identifiants ne diffèrent que par la casse ou les accents, la deuxième personne
  à modifier une campagne est gardée et n'approuve plus la campagne qu'elle a modifiée. Deux identifiants qui ne
  diffèrent que par des espaces finales comptent pour un seul.

### Modifié

- Les dépendances de développement acceptent `phil/automations` 0.2, la version mineure que sa branche principale ouvre,
  comme la 0.1.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui empêchent d'écrire deux fois une
  liste, une personne abonnée, un lien ou un envoi, `phil_newsletter_*_u0` : chaque diff après le premier le faisait, et
  cette migration les enlevait sur MySQL et échouait sur PostgreSQL. Les tables les déclarent maintenant comme des index
  uniques, ce que Doctrine relit.

## 0.9.0-alpha - 2026-12-26

**À faire à la mise à niveau** : donner à chaque profil d'expéditeur une `identity`, sans laquelle rien n'est envoyé ;
exécuter la migration qui ajoute les tables `phil_newsletter_consent`, `phil_newsletter_soft_bounce` et
`phil_newsletter_campaign_editor`, les colonnes `sender_profile`, `layout` et `asked_at` de `phil_newsletter_send_run`,
`approved_layout` de `phil_newsletter_campaign` et `pending_external_id` de `phil_newsletter_membership`, et planifier
`phil:newsletter:purge-consents` chaque jour ; approuver de nouveau les campagnes qui nomment un gabarit ; passer
`addressVerified: true` à `Subscriptions::subscribe()` avec un `externalId` dont l'application a confirmé l'adresse, et
la personne qui modifie à `Campaign::edit()` sous `approval.four_eyes` ; avec `bounces.imap.delete`, donner aux rebonds
un dossier à eux ; nommer les sélecteurs DKIM de chaque profil, ou désactiver le nouveau contrôle, sans quoi l'exécution
d'envoi de chaque campagne est mise en pause avant son premier message ; régler `sites.<key>.base_url` pour chaque site
qui a une liste : sans elle, ses listes et ses campagnes sont refusées. Voir
[Mise à niveau vers 0.9](doc/fr/campaigns.md#mise-à-niveau-vers-09).

### Ajouté

- L'identification de l'expéditeur : `profiles.<name>.identity` contient son nom, son adresse postale et son moyen de
  contact, que montre chaque message, comme le demande la loi canadienne anti-pourriel. Un gabarit qui ne les montre pas
  les reçoit à la fin du message. Voir
  [L'identification de l'expéditeur](doc/fr/campaigns.md#lidentification-de-lexpéditeur).
- La preuve du consentement : la provenance, le texte montré, la version du formulaire et la date de chaque abonnement,
  confirmation et départ, dans la table `phil_newsletter_consent`, l'adresse sous forme d'empreinte à clé ; `Consents`
  la lit, `consent.form_version` et `consent.proof_years` la règlent, `phil:newsletter:purge-consents` supprime ce qui
  ne sert plus. Voir [La preuve du consentement](doc/fr/subscriptions.md#la-preuve-du-consentement).
- La page d'abonnement montre qui demande le consentement, pour quoi, et comment le retirer.
- Le contrôle avant envoi : avant qu'une campagne mette ses messages en file, le SPF, le DKIM et le DMARC de son profil
  d'expéditeur sont lus dans le DNS par `phil/mail-auth-check`, et la part de ses messages récents signalés comme
  pourriel est lue dans ses exécutions d'envoi. L'exécution d'un profil qui échoue est mise en pause, avec la raison
  `authentication` ou `complaints`, jusqu'à ce qu'un opérateur la reprenne. `before_sending` le règle,
  `before_sending: false` le désactive, et `profiles.<name>.authentication` nomme les sélecteurs DKIM, les inclusions
  SPF et le chemin de retour. Voir [Le contrôle avant envoi](doc/fr/campaigns.md#le-contrôle-avant-envoi).
- Un avertissement dans le journal, une fois par jour au plus pour chaque profil d'expéditeur, quand une confirmation ou
  un gabarit envoyé seul part alors que le SPF, le DKIM ou le DMARC de son profil échoue : le message part quand même.
  `before_sending` et `before_sending.authentication` le désactivent. Voir
  [Le contrôle avant envoi](doc/fr/campaigns.md#le-contrôle-avant-envoi).
- `SendingCheck` et son `SendingVerdict`, pour une page de l'application qui montre ce qui manque à un profil ;
  l'exception `SendingBlocked` ; `ComplaintLimit` ; `PauseReason::Authentication`.
- La recette Flex 0.9 nomme un sélecteur DKIM, et désactive le contrôle dans les environnements `dev` et `test`.
- Le contrôle de santé `newsletter`, avec `phil/monitoring-bundle` : `degraded` tant qu'une exécution d'envoi est mise
  en pause par le disjoncteur ou le contrôle avant envoi. Pendant ce temps, la file est vide et paraît en santé. Voir
  [Les exécutions d'envoi et le disjoncteur](doc/fr/campaigns.md#les-exécutions-denvoi-et-le-disjoncteur).
- `SendRunPaused` porte les messages envoyés, en échec, rebondis et signalés comme pourriel qui ont décidé la pause.
- `SuppressionReason` distingue une adresse qui a rebondi, une que le fournisseur garde sur sa propre liste, une qui a
  atteint la limite des rebonds souples, et une plainte ; `SuppressionRepository::reason()` la lit. Les trois premières
  étaient gardées comme `bounced`. Voir [Rebonds](doc/fr/bounces.md).
- `Subscriptions::undoLeave()`, qui rend une liste qu'une automatisation a retirée.

### Modifié

- **Rupture.** Un profil d'expéditeur sans `identity` n'envoie rien : ses campagnes sont mises en pause avec la raison
  `identification`, ses confirmations et ses gabarits envoyés seuls lèvent `SenderNotIdentified`, et la page
  d'abonnement de ses listes échoue.
- **Rupture.** `Subscriptions`, `SubscriptionController` et `NewsletterPrivacy` prennent de nouveaux arguments, et
  `ContentRenderer::template()` l'identité de l'expéditeur : une application qui les construit ou les appelle elle-même
  suit [Mise à niveau vers 0.9](doc/fr/campaigns.md#mise-à-niveau-vers-09).
- **Rupture.** `Subscriptions::subscribe()` et `join()` exigent une `ConsentEvidence`, leur troisième argument, qui
  contient le texte que la personne a accepté ou le motif de son consentement tacite, la nouvelle énumération
  `ImpliedConsent` : sans l'un ni l'autre, ils lèvent `InvalidNewsletterValue` et ne gardent rien. `$externalId` devient
  le quatrième argument de `subscribe()`. Une automatisation inscrit à une liste avec sa seule provenance. Voir
  [La preuve du consentement](doc/fr/subscriptions.md#la-preuve-du-consentement).
- **Rupture.** `Subscriptions::subscribe()` demande à un abonné actif ou en pause de confirmer une liste à double
  confirmation : une application qui a déjà son consentement appelle `join()`.
- **Rupture.** `SubscriberRepository` déclare `countSoftBounce()`, et `Subscriber::softBounce()` est retirée : le compte
  est celui du dépôt.
- **Rupture.** `Subscriptions::subscribe()` lie `$externalId` à l'abonné une fois l'adresse confirmée, ou tout de suite
  avec le nouvel argument `addressVerified: true` ; une liste sans double confirmation l'ignore sinon.
- **Rupture.** L'approbation vaut aussi pour le gabarit de la campagne : une campagne qui en nomme un s'approuve de
  nouveau quand il a changé, et une fois après la mise à niveau. `Campaign::approve()` et `start()`, `CampaignApproval`
  et `SendRuns::start()` prennent le nouveau `Layout` ; `SendRuns::current()` retourne `null` quand aucune exécution
  n'est en cours de mise en file, plutôt que d'en démarrer une.
- **Rupture.** Les *handlers* lèvent `MailNotSent` à la place de l'exception du transport.
- **Rupture.** `SubscriberRepository` déclare `linkExternalId()`, `forgetPendingExternalId()`, `messageAccepted()`,
  `saveSuppressed()` et `saveRefused()` ; `SendRunRepository`, `layout()`, `stalled()`, `askAgain()` et
  `countPausedAutomatically()`, et son `create()` prend la mise en page ; `SuppressionRepository`, `reason()`, et son
  `suppress()` prend une `SuppressionReason`. `DeliveryRepository::save()` change un envoi qui est là et n'en insère
  jamais. `Subscriber::delivered()` est retirée.
- `BounceHandler::handleEvent()` prend l'identifiant que le fournisseur donne au message, puis si le fournisseur a gardé
  le message pour un échec antérieur, en derniers arguments, facultatifs.
- `SendRuns::resume()` demande aussi à un *worker* de mettre en file le reste d'une campagne dont les messages n'y
  étaient pas tous.
- Exige `phil/bounce-parser` 0.2, qui lit le type du rebond d'un fournisseur.
- L'effacement d'un abonné garde la preuve de ses consentements, sous une empreinte à clé, le temps de la prescription.
- Exige `phil/mail-auth-check` et `symfony/translation-contracts`.
- `SendRuns::resume()` vérifie de nouveau le SPF, le DKIM et le DMARC du profil, et lance `SendingBlocked` quand l'un
  d'eux échoue.
- `SendRunRepository` déclare `totalOfProfile()` : un dépôt propre à l'application l'implémente.
- Exige `phil/mail-auth-check` 0.2, la version mineure qu'ouvre sa branche principale, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.8, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.7.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Une campagne dont la file avait refusé ou perdu le message `SendCampaign` restait `sending` pour toujours, sans
  personne pour l'envoyer : la planification la redemande après un quart d'heure, pendant la journée de son démarrage.
  Une étape d'automatisation réessayée après un tel refus met aussi son message en file. Voir
  [L'envoi](doc/fr/campaigns.md#lenvoi).
- Modifier ou retirer un gabarit pendant qu'une campagne part ne change plus les messages qui restent à envoyer :
  l'exécution garde la mise en page de son démarrage.
- `delete: true` effaçait tous les messages marqués supprimés dans le dossier des rebonds, y compris ceux qu'un autre
  client de courriel avait marqués : `UID EXPUNGE` n'efface plus que les messages traités, là où le serveur le connaît.
  Voir [La boîte des rebonds](doc/fr/bounces.md#la-boîte-des-rebonds).
- Un abonné parti, mis en pause, effacé ou dont l'adresse a rebondi pendant qu'un *worker* attendait le serveur de
  courriel ou le DNS voyait son ancien état réécrit : chaque écriture ne change plus que ce dont il s'agit.
- Défaire une automatisation qui a retiré un abonné d'une liste ne remet plus une personne partie d'elle-même depuis, et
  n'invente plus de consentement pour une personne qui n'était pas sur la liste.
- La documentation dit qu'un message *accepté par le transport*, et non livré, remet à zéro le compte des rebonds
  souples.
- Une liste qui prend un autre profil d'expéditeur n'emporte plus les messages qu'elle a envoyés ni leurs plaintes : une
  exécution d'envoi garde son profil, dans la nouvelle colonne `sender_profile`, et envoie, est contrôlée et reprend sous
  lui. Un profil était bloqué pour les plaintes d'un autre, ou libéré des siennes. Voir
  [Le contrôle avant envoi](doc/fr/campaigns.md#le-contrôle-avant-envoi).
- Un message retardé plusieurs fois compte pour un seul rebond souple : chaque avis comptait, et un seul message suffisait
  à supprimer une adresse. Voir [Rebonds](doc/fr/bounces.md).
- Un événement `bounce` ou `dropped` d'un fournisseur ne supprime l'adresse que si l'échec est définitif ou d'un type
  inconnu : une boîte pleine, un message refusé pour son contenu ou la réputation de l'expéditeur sont des rebonds
  souples, et une réponse automatique ne change rien. Une personne que le fournisseur tient pour désabonnée, le code 606
  de Mailgun, est désinscrite et son adresse n'est plus supprimée. Les quinze ponts Mailer qui rapportent des rebonds sont
  testés par leurs convertisseurs. Voir
  [Les webhooks des fournisseurs](doc/fr/bounces.md#les-webhooks-des-fournisseurs).
- Un rapport de rebond qui dit un message remis à un destinataire et refusé à un autre ne supprime plus l'abonné à qui
  il a été remis : seul compte ce que le rapport dit de l'abonné de l'envoi, et un rapport qui ne le dit pas est laissé
  à la revue. Voir [Rebonds](doc/fr/bounces.md#la-boîte-des-rebonds).

### Sécurité

- Abonner l'adresse d'une autre personne avec son propre `externalId` la liait à son compte : on lisait alors ses
  abonnements, ses clics et ses consentements par une demande d'accès, et on les effaçait. L'identifiant attend
  maintenant la confirmation. Voir
  [L'identifiant de l'application](doc/fr/subscriptions.md#lidentifiant-de-lapplication).
- La règle des quatre yeux laissait la personne qui réécrivait le brouillon d'une autre approuver ses propres mots :
  elle refuse maintenant toute personne qui a écrit ou modifié la campagne. Voir
  [Approbation](doc/fr/campaigns.md#approbation).
- Le gabarit d'une campagne approuvée pouvait changer avant son départ, et le nouveau texte partait sans approbation.
  Voir [Approbation](doc/fr/campaigns.md#approbation).
- `number_format` prenait n'importe quel nombre de décimales : un court gabarit épuisait la mémoire d'un *worker*, ou
  arrêtait l'aperçu, hors du `RenderBudget`. Il en écrit au plus 100. Voir
  [Les gabarits des administrateurs et des membres](doc/fr/campaigns.md#les-gabarits-des-administrateurs-et-des-membres).
- L'adresse d'un abonné n'atteint plus les journaux de Messenger quand un serveur de courriel la refuse : `MailNotSent`
  nomme le message, la classe de l'échec et son code.
- **Rupture.** Le corps d'une campagne tient en 262 144 octets au plus, `Campaign::MAX_BODY_BYTES`, la borne que son aperçu
  avait déjà : il est mis en page de nouveau pour chaque destinataire. Un corps plus long est refusé avec
  `InvalidNewsletterValue`, et celui qui est déjà gardé ne peut plus être lu : raccourcissez-le avant la mise à niveau.
- Les noms des colonnes que les dépôts DBAL insèrent sont vérifiés avant toute requête. Aucun ne venait d'une requête
  HTTP.
- Taper l'adresse d'un abonné actif dans le formulaire d'une liste à double confirmation l'y abonnait tout de suite, même
  à une liste qu'il avait quittée, et la preuve disait qu'il avait consenti : la confirmation lui est maintenant envoyée
  d'abord. Voir [Les listes et les abonnés](doc/fr/subscriptions.md#les-listes-et-les-abonnés).
- Un site sans `base_url`, ou dont elle est vide, est refusé par la nouvelle exception `SiteWithoutBaseUrl` : ses listes
  ne sont pas enregistrées, personne ne s'y inscrit, ses campagnes ne sont ni envoyées ni planifiées, et un message déjà
  en file n'est pas envoyé. Les liens de ses messages, jetons signés compris, prenaient l'hôte du routeur, qui peut être
  celui d'un autre site. Voir [Les sites](doc/fr/subscriptions.md#les-sites).
- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.8.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/standard-webhooks-bundle` 0.7, la version mineure publiée le
  2026-12-18, et aucune plus ancienne.

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`. `CVE-2026-156288` touchait les gabarits que ce paquet rend dans un bac à sable : le résultat d'un
  opérateur, comme `[objet] + []`, affichait un objet dont la politique ne permet pas `__toString()`.

## 0.8.0-alpha - 2026-12-18

### Ajouté

- `render_budget.max_value_bytes`, `render_budget.max_total_bytes` et `render_budget.max_loop_items` fixent ce qu'un
  rendu de gabarit en bac à sable peut dépenser ; les défauts restent 1 Mio par chaîne, 16 Mio en tout et 10 000
  éléments de boucle. `RenderBudget` les prend à sa construction, et `SandboxedTemplates` prend son `RenderBudget`.
  Voir [Campagnes](doc/fr/campaigns.md).
- `phil:newsletter:fetch-bounces` avertit quand `bounces.imap` est activée sans `bounces.verp` : la configuration est
  acceptée, mais les rapports de la boîte ne nomment aucun envoi signé et ne changent aucun abonné. Voir
  [Rebonds](doc/fr/bounces.md).

### Modifié

- Les dépendances de développement acceptent `phil/standard-webhooks-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, comme la 0.5.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Corrigé

- Un message de la boîte des rebonds que `phil/bounce-parser` ne reconnaît pas — un pourriel envoyé à l'adresse des
  rebonds, une réponse écrite par une personne — est de nouveau ignoré, comme avant la 0.7.0-alpha : `BounceHandler`
  répond `BounceOutcome::Ignored` et le message est marqué lu, ou supprimé avec `delete: true`, au lieu d'être mis de
  côté et `\Flagged`. Seuls les rapports que le parseur reconnaît mais qui ne nomment aucun envoi signé, ou qu'il laisse
  à la revue, sont mis de côté pour un opérateur. Voir [Rebonds](doc/fr/bounces.md).

### Sécurité

- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.7.0-alpha - 2026-12-16

Un rapport de la boîte des rebonds qui ne nomme aucun envoi signé ne change plus
un abonné, et `BounceMailbox` gagne une méthode.

### Modifié

- Exige `phil/markup` 0.4 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/standard-webhooks` 0.2, la version mineure publiée le 2026-12-16, comme la 0.1.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6 et `phil/standard-webhooks-bundle` 0.5, les
  versions mineures publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/mailer`, `symfony/mime`, `symfony/routing` et `symfony/security-core` en
  8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/mailer` `CVE-2026-149610` et `CVE-2026-151733` ; `symfony/mime` `CVE-2026-149604`
  (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608` ;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.
- Un message de la boîte des rebonds ne change un abonné que s'il nomme, par une étiquette VERP signée sous la clé du
  bundle, un envoi que le bundle a fait. N'importe qui peut écrire à cette boîte : une notification d'état de livraison
  ou un rapport d'abus qui nommait l'adresse d'un abonné la supprimait, arrêtait tout message vers elle et l'annonçait
  `bounced` ou `complained`. Un rapport qui ne nomme aucun tel envoi — sans `bounces.verp`, tout rapport — ne change
  plus rien : `BounceHandler` répond le nouveau `BounceOutcome::Review`, aussi pour les messages que
  `phil/bounce-parser` laisse à la revue, et `FetchBouncesHandler` met le message de côté par la nouvelle méthode
  `BounceMailbox::setAside()`, qu'une implémentation propre à l'application ajoute ; `ImapBounceMailbox` le marque lu
  et `\Flagged`, jamais supprimé, même avec `delete: true`. L'étiquette est lue dans l'adresse à laquelle le rapport
  est arrivé, sinon dans le chemin de retour du message que renvoie un rapport d'abus. Un événement de fournisseur,
  publié sur un webhook signé, est traité comme avant. Activez `bounces.verp` avec `bounces.imap`. Voir
  [Rebonds](doc/fr/bounces.md).
- Un gabarit en bac à sable ne peut plus épuiser la mémoire ni le temps d'un *worker* avant que sa sortie soit mesurée :
  une chaîne doublée par `set` quelques dizaines de fois, un `replace` ou un `join` qui multiplie son entrée, ou des
  boucles imbriquées sur de longues listes s'exécutaient sans borne jusqu'à ce que la sortie soit coupée à un
  mégaoctet. `RenderBudget`, une extension de l'environnement propre au bac à sable, vérifie pendant le rendu chaque
  chaîne que produit une concaténation, un filtre ou une sortie, blocs capturés compris (1 Mio), toutes ces chaînes
  ensemble (16 Mio) et les éléments que parcourent les boucles (10 000) ; `replace` et `join` mesurent leur résultat
  avant de le construire. Un gabarit qui dépasse son budget lève `InvalidNewsletterValue`. Voir
  [Les gabarits des administrateurs et des membres](doc/fr/campaigns.md#les-gabarits-des-administrateurs-et-des-membres).
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.6.0-alpha - 2026-12-11

### Ajouté

- `DeliveryStatus::Sending` et `DeliveryRepository::claim()` : un envoi encore à faire, en file ou en échec, est marqué
  comme en cours par une mise à jour conditionnelle, qui dit si elle a abouti. Une implémentation propre à
  l'application ajoute la méthode.
- `Membership::$confirmationSentAt` et `SubscriberRepository::markConfirmationSent()` : l'abonnement garde le moment
  où la confirmation d'une double confirmation est partie, dans la nouvelle colonne nullable `confirmation_sent_at` de
  `phil_newsletter_membership`, que l'écouteur du schéma ajoute. Une implémentation propre à l'application ajoute la
  méthode.
- `SendRuns::queuePending()` remet en file, par lots de 500, les envois d'une exécution qui restent à faire ;
  `resume()` l'appelle.

### Modifié

- `FetchBouncesHandler` lit la boîte des rebonds sous le verrou `phil_newsletter.bounce_mailbox`, et
  `SendConfirmationHandler` envoie la confirmation d'un abonnement sous un verrou qui lui est propre, tous deux tirés
  de `lock.factory` quand l'application le définit : un second *worker* qui reçoit le même message en même temps, ou
  la commande `phil:newsletter:fetch-bounces` à côté de la planification, ne traite rien, plutôt que de compter deux
  fois chaque rebond temporaire ou d'envoyer deux fois la confirmation. `symfony/lock` est suggéré.
  `doc/installation.md` dit ce que fait chaque *handler* d'un message traité deux fois.
- `SendDeliveryHandler` réserve l'envoi avant toute autre chose : quand deux *workers* reçoivent le même
  `SendDelivery`, seul celui dont la réservation aboutit le vérifie, l'envoie et le compte. Chaque issue enregistre
  l'envoi, y compris un message retenu par la fenêtre d'envoi ou le rythme, et une exception le rend tel qu'il était.
  Un *worker* arrêté entre la réservation et l'enregistrement laisse l'envoi à `sending`, qu'aucune nouvelle tentative
  n'envoie.
- `SendCampaignHandler` et `SendRuns::resume()` mettent les messages `SendDelivery` en file par lots de 500 par le
  `BatchDispatcher` de Messenger : un transport qui envoie plusieurs messages à la fois (Doctrine, Redis, AMQP, Amazon
  SQS) fait une requête par lot. Sur Doctrine et SQLite, 2 500 messages passent d'environ 1 s à environ 50 ms
  (`QueueingBench`). Un lot que le transport refuse fait échouer le *handler* ; la tentative suivante de Messenger sur
  `SendCampaign` remet en file les envois de l'exécution qui restent à faire avant de créer le reste, de sorte qu'un lot
  refusé ne laisse plus jusqu'à 500 envois sans message tant que l'exécution n'est pas mise en pause puis reprise.
- `SendConfirmationHandler` marque l'abonnement une fois la confirmation partie, et n'envoie rien pour un abonnement
  déjà marqué : un message que Messenger livre de nouveau après le départ du courriel ne l'envoie plus une seconde
  fois. S'abonner de nouveau enregistre un nouvel abonnement, sans marque, et demande donc une nouvelle confirmation.

## 0.5.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée à côté de cette version ; les versions antérieures ne sont plus acceptées.

## 0.5.1-alpha - 2026-12-02

### Corrigé

- Le pluriel `preferences.weeks` du catalogue `phil_newsletter+intl-icu` nomme la catégorie `one` à côté de son `=1`
  exact, comme le demandent les règles du pluriel de l'anglais et du français pour les nombres entiers et comme le
  cherche un outil de traduction ; le texte de `=1` reste, et `one` prend le singulier.

## 0.5.0-alpha - 2026-12-01

### Ajouté

- `bounces.remote_event_consumers`, une liste de routes de webhook dont `MailerEventConsumer` consomme les événements
  Mailer, une étiquette `remote_event.consumer` par route, pour que chaque profil d'expéditeur puisse envoyer ses
  événements par son propre compte et sa propre route chez le fournisseur. Un seul nom reste valide, comme
  `remote_event_consumers: <name>` ou sous l'ancienne clé `remote_event_consumer` ; un nom vide est refusé.
- Un transport Mailer qui dépasse la limite de son propre `rate_limiter`, le plafond du compte chez le fournisseur
  partagé par chaque paquet qui envoie par lui, est pris en charge : `SendDeliveryHandler` envoie le message de nouveau
  une fois que le limiteur le permet, par un `SendDelivery` retardé, sans échec compté dans l'envoi ou son disjoncteur
  et sans changer la livraison ; `SendConfirmationHandler` lève une `RecoverableMessageHandlingException` dont le délai
  est celui du limiteur. [Le plafond du fournisseur](doc/fr/configuration.md#le-plafond-du-fournisseur) le fixe à côté
  du rythme de chaque profil.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4 et `phil/standard-webhooks-bundle` 0.4, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté
  de ces bundles.
- L'horaire `newsletter` est avec état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.newsletter` de Symfony 8.2, pour qu'un processus qui
  redémarre reprenne là où le dernier s'est arrêté, envoie une fois une exécution manquée, et s'exécute sous le verrou
  `scheduler_newsletter` de `lock.factory` quand ce service existe. Le propre `scheduler.schedules.newsletter` de
  l'application l'emporte sur ces options ; la doc dit comment partager le pool et le verrou entre les hôtes.
  `NewsletterSchedule::NAME` contient le nom de l'horaire.
- Suggère `ext-intl`, avec lequel le traducteur formate les messages ICU des libellés qui suivent un compte.

### Corrigé

- Les libellés qui suivent un compte (`preferences.weeks`) sont des messages ICU du catalogue
  `phil_newsletter+intl-icu`, qui reçoivent `{count}` : un compte de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles du pluriel. Un nombre est imprimé dans le format de la locale (`1,000,000`, `1 000 000`). Une application
  qui remplace une de ces clés la déplace dans son propre catalogue `phil_newsletter+intl-icu`, en ICU MessageFormat.

## 0.4.1-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent. Avant lui, le bac à sable dans lequel `SandboxedTemplates` rend les gabarits
  des administrateurs et des membres laissait `join`, `first` et `last` lire les propriétés publiques d'un objet du
  contexte, et une affectation, un test ou un argument étalé appeler `__toString()` sans demander à la politique (avis
  du 2026-11-24). La liste d'autorisation est inchangée ; un test rend chacun de ces cas contre un objet du contexte et
  vérifie que rien n'en sort.

## 0.4.0-alpha - 2026-11-24

Une campagne est envoyée une fois approuvée, par défaut, et les tables gagnent une table, des colonnes et
un index. Voir [Mise à niveau vers 0.3](doc/fr/campaigns.md#mise-à-niveau-vers-03).

### Ajouté

- L'approbation avant l'envoi : `approval.required`, actif par défaut, `approval.role` (`ROLE_NEWSLETTER_APPROVER`) et
  `approval.four_eyes` ; `Campaigns::approve()` et `withdrawApproval()`, `Campaign::approve()`, `withdrawApproval()`
  et `isApproved()`, l'auteur d'une campagne, `CampaignApproval` avec qui l'a approuvée et quand, `ApprovalPolicy`,
  `ApprovalRefused` et l'événement `CampaignApproved`. Une modification d'une campagne retire son approbation ; une
  campagne planifiée dont l'heure est venue attend son approbation.
- Les envois : `SendRun`, un par tentative d'envoyer une campagne, son numéro, son état, ses comptes — en file,
  envoyés, échoués, sautés, rebondis, plaintes — et ses dates, `SendRunStatus`, `SendRunCounter`, le port
  `SendRunRepository` et `DbalSendRunRepository` sur la table `phil_newsletter_send_run`, et `SendRuns`, aux comptes
  duquel chaque processus ajoute en une instruction ; chaque livraison d'une campagne nomme son envoi, et aucun envoi
  n'écrit deux fois au même destinataire.
- Le disjoncteur d'un envoi, `circuit_breaker`, actif par défaut : `BreakerPolicy` met un envoi en pause une fois que,
  sur au moins `minimum` messages essayés depuis son début ou sa reprise, la part des plaintes, des rebonds ou des
  échecs de transport dépasse son seuil, et lève `SendRunPaused` avec sa `PauseReason` ; `SendRuns::resume()` par un
  opérateur remet en file ce que l'envoi retient et lève `SendRunResumed` ; `pause()` et `cancel()` pour un opérateur,
  et `SendRunCompleted` une fois que chaque message d'un envoi a été envoyé ou sauté. Un envoi en pause retient ses
  messages, en file.
- `DeliveryRepository::countOfRun()`, `pendingOfRun()` et `skipPendingOfRun()`.
- La migration à partir des tables de 0.2, testée sur MySQL 8.4 et PostgreSQL 17 à partir de tables contenant des
  lignes.
- `TextPart`, le `HtmlToTextConverterInterface` de Mime qui écrit la partie texte d'un message à partir de son HTML,
  l'adresse de chaque lien web entre chevrons après ses mots, l'en-tête, les styles et ce qui est caché omis, avec une
  cible de fuzzing.

### Modifié

- `NewsletterSchema::configure()` ajoute les colonnes et les index ordinaires qui manquent aux tables de l'infolettre,
  en plus des tables qui manquent à un schéma : la comparaison du schéma introspecté avec le schéma configuré est la
  migration.
- `Campaign::start()` refuse une campagne qui attend son approbation, à moins qu'on lui dise que l'approbation n'est
  pas exigée ; `Campaigns::sendNow()` commence un envoi et le nomme dans `SendCampaign`.
- `Campaigns` reçoit les `SendRuns`, puis une `ApprovalPolicy`, un vérificateur d'autorisation, un stockage de jeton et
  un répartiteur d'événements facultatifs ; `SendCampaignHandler` reçoit les `SendRuns` et si l'approbation est
  exigée ; `SendDeliveryHandler` et `BounceHandler` reçoivent les `SendRuns` comme dernier argument, facultatif.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3 et `phil/standard-webhooks-bundle` 0.2, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté
  de ces bundles.
- `SendDeliveryHandler` et `SendConfirmationHandler` reçoivent un `TransportInterface` de Mailer, le service
  `mailer.transports`, au lieu de `MailerInterface`.
- `ContentRenderer` tire la partie texte avec `TextPart` au lieu du `DefaultHtmlToTextConverter` de Mime, et ne décode
  plus les entités de ce que renvoie son convertisseur.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31, `phil/markup` 0.3,
  `symfony/event-dispatcher-contracts` 3.8, …) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4).

### Sécurité

- Un message de campagne ou une confirmation ne passe plus par `MailerInterface`, qui mettait un second message sur le
  bus quand l'application routait `SendEmailMessage` : l'adresse de l'abonné et le lien signé de confirmation ou de
  désabonnement attendaient dans le transport Messenger et son transport d'échec. Les gestionnaires envoient par les
  transports de Mailer, et un refus du transport fait échouer le gestionnaire, pour que Messenger réessaie son message,
  qui ne porte que des identifiants.
- La partie texte d'une campagne, d'une confirmation ou d'un message d'un gabarit garde l'adresse de chaque lien : le
  désabonnement, le centre de préférences et la confirmation d'un double consentement n'étaient que dans le `href` du
  HTML, si bien qu'un lecteur de la partie texte n'avait aucun moyen de se désabonner ou de confirmer.
- Chaque message porte un `TrackingHeader` qui désactive le suivi des ouvertures et des clics du fournisseur de
  courriel : un fournisseur qui suit par défaut n'ajoute plus de pixel par destinataire ni ne réécrit les liens, les
  liens signés compris, par son propre domaine ; `ClickTracker` seul compte les clics d'une campagne.
- Les clés des étiquettes VERP et des empreintes de suppression étaient dérivées de `secret` à la construction du
  conteneur, avant qu'une variable d'environnement ou `%kernel.secret%` ait sa valeur : elles étaient un HMAC de
  l'espace réservé que contenait la configuration, une valeur que n'importe qui pouvait calculer, qui changeait avec les
  paramètres de l'application. Un rebond forgé pouvait passer la vérification VERP, et les empreintes des adresses
  oubliées cessaient de correspondre après un changement de paramètres. `NewsletterKey::derive()` les construit à partir
  de la valeur de `secret` à l'exécution. Les rebonds des messages envoyés avant la mise à jour ne passent plus la
  vérification VERP, et une adresse oubliée qui a rebondi ou porté plainte avant celle-ci peut s'abonner de nouveau ;
  un site dont le `secret` était une valeur littérale garde ses clés.
- La recette Flex écrivait dans `.env` une valeur d'exemple de `NEWSLETTER_SECRET` : un site qui la gardait signait ses
  liens, ses étiquettes VERP et ses empreintes de suppression avec une clé connue de tous. La recette écrit la variable
  vide, avec un commentaire sur la façon de la remplir, et `NewsletterKey::check()`, qu'appelle `SignedLinks`, refuse
  une clé qui commence par `change-me` ou `changeme`, comme il refuse une clé de moins de 16 octets.
- Le limiteur des abonnements indexait ses comptes par le HMAC de l'adresse, du client et de l'abonné sous le secret
  lui-même, `%kernel.secret%` par défaut, la même empreinte que d'autres bundles gardaient pour la même adresse.
  `SubscriptionRateLimiter` dérive sa clé par HKDF-SHA256 sous `phil_newsletter.subscription_limiter`
  (`SubscriptionRateLimiter::USAGE`). Les comptes repartent à zéro à la mise à jour.

## 0.3.0-alpha - 2026-11-20

Le formulaire d'abonnement public est limité par défaut, si bien qu'un envoi accepté avant peut
recevoir la réponse `429`, et une confirmation d'un double consentement va au même abonné au plus une fois en cinq
minutes ; `subscription.rate_limit: false` désactive les limites.

### Ajouté

- `subscription.rate_limit`, actif par défaut : `per_ip` (`limit` 10, `interval` 1 heure), `per_address` (`limit` 5,
  `interval` 1 heure, sur chaque site) et `resend_delay` (5 minutes), comptés par le Rate Limiter de Symfony dans le
  pool de `rate_limiter_storage`, sous `lock.factory` quand il est défini, avec
  `Infrastructure\RateLimiter\SubscriptionRateLimiter` et le service `phil_newsletter.subscription_limiter`. Un
  abonnement refusé par un compte répond `429` avec le formulaire et `subscribe.error.too_many`, en anglais et en
  français. Un intervalle ou un délai qui n'est pas une durée positive est refusé à la construction du conteneur.
- `Application\Contract\ConfirmationThrottle`, le délai avant qu'une autre confirmation aille au même abonné, que
  `Subscriptions` reçoit comme dernier argument, et `SubscribeOutcome::ConfirmationDelayed` : un double consentement
  dont la confirmation a été envoyée dans le délai garde sa place, en attente, et n'envoie ni n'annonce rien.

### Modifié

- `SubscriptionController` reçoit le `SubscriptionRateLimiter` comme dernier argument.
- `phil/standard-webhooks-bundle` 0.2 est accepté à côté de 0.1 dans `require-dev`.

### Sécurité

- Le formulaire d'abonnement public n'avait ni limite ni délai par adresse : chaque envoi d'un double consentement
  envoyait une nouvelle confirmation à la même adresse, si bien que n'importe qui pouvait inonder une adresse qui ne
  l'avait jamais demandé et épuiser le quota de l'expéditeur. Les comptes et les réponses sont les mêmes, que l'adresse
  soit abonnée ou non.

## 0.2.0-alpha - 2026-11-18

Les identifiants, les sites, les clés, les clés d'adresse et les empreintes se comparent octet par octet sur MySQL et
MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/storage.md#mise-à-niveau-depuis-01).

### Ajouté

- `NewsletterSchema::BINARY_COLUMNS`, les colonnes qui se comparent octet par octet sur MySQL et MariaDB.

### Modifié

- `NewsletterSchema::configure()` reçoit la plateforme de la connexion comme deuxième argument, et l'écouteur de
  schéma la lui donne : sur MySQL et MariaDB, les colonnes de `NewsletterSchema::BINARY_COLUMNS` — identifiants, sites,
  clés de liste et de gabarit, `email_key`, `external_id` et les empreintes — prennent le jeu de caractères `utf8mb4`
  et la collation `utf8mb4_bin`. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.
- Il accepte `phil/markup` 0.3 à côté de 0.2.

### Corrigé

- Sous la collation par défaut de MySQL et MariaDB, qui confond les accents, l'adresse `müller@example.com` était
  refusée comme déjà abonnée une fois que `muller@example.com` l'était, et lue comme cet abonné ; les listes, les
  gabarits et les abonnés du site `Acme` étaient ceux d'`acme`.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `PhilNewsletterBundle` et sa configuration `phil_newsletter` : la clé des liens signés, la connexion, le site et
  l'adresse de base de chaque site, les profils d'expéditeur, les clics, les rebonds, les webhooks d'audience, le rôle
  de l'aperçu.
- Le domaine : `MailingList`, `Subscriber`, `Membership`, `Campaign`, `Delivery`, `Template`, `Site`, `SendWindow`,
  leurs énumérations, et les ports de dépôt sous `Domain\Contract`.
- `Subscriptions` : l'abonnement avec des adresses vérifiées par `phil/email-address`, le double consentement, la
  confirmation, l'adhésion, le départ d'une liste ou de toutes avec une raison anonyme, la pause, la reprise, l'oubli,
  chacun annoncé par `AudienceChanged` ; la requête qui abonne n'attend jamais le DNS.
- `SignedLinks` : les liens de confirmation, de désabonnement, de préférences et de clic, signés avec HMAC-SHA256,
  vérifiés en temps constant, bornés et avec une expiration.
- `ContentRenderer`, `SandboxedTemplates`, `RangeRefusal` et `LinkRewriter` : le Markdown par `phil/markup`, la mise
  en page de la maison, les gabarits des administrateurs et des membres rendus dans `Twig\Sandbox\Sandbox` avec une
  politique stricte, l'opérateur d'intervalle refusé et la sortie bornée.
- `Campaigns`, `SendCampaignHandler`, `SendDeliveryHandler`, `SendConfirmationHandler`, `DispatchDueCampaignsHandler`
  et `NewsletterSchedule` : des campagnes envoyées tout de suite ou à leur heure, une livraison par destinataire, les
  vérifications à l'envoi, les fenêtres d'envoi et le rythme par les délais de Messenger ; avec `check_mail_domain`, le
  gestionnaire de confirmation demande au DNS si le domaine de l'adresse reçoit du courriel, et un domaine sans
  enregistrement MX, A ni AAAA, ou avec un MX nul, ne reçoit aucune confirmation, son abonnement `refused` et un avis
  journalisé avec des identifiants seulement.
- `SenderProfile`, `SenderProfiles`, `MessageComposer` et `RateLimiterSendThrottle` : un transport par profil par
  `X-Transport`, le désabonnement en un clic de la RFC 8058, `List-Id`, des chemins de retour VERP, les métadonnées de
  Mailer, le rythme par domaine de destinataire et des plafonds quotidiens sur le limiteur de débit de Symfony.
- `ClickTracker` : des liens redirigés seulement vers les adresses que contient leur campagne, des clics au total ou
  par destinataire, les machines écartées par méthode, en-têtes de préchargement et délai.
- `BounceHandler`, `FetchBouncesHandler`, `ImapClient`, `ImapBounceMailbox` et `MailerEventConsumer` : les rebonds
  d'une boîte IMAP lue par `phil/bounce-parser` en TLS implicite sur le port 993 seulement, comme le recommande la
  RFC 8314, et des webhooks des fournisseurs, les rebonds temporaires jusqu'à un seuil, la suppression.
- `SubscriptionController`, `ClickController`, `PreviewController`, les routes, les pages et leurs textes anglais et
  français, et le contrôleur Stimulus de l'éditeur Markdown.
- Les déclencheurs `newsletter.subscribed`, `newsletter.confirmed`, `newsletter.unsubscribed`, `newsletter.paused`,
  `newsletter.resumed` et `newsletter.link_clicked`, et les actions `newsletter.send`, `newsletter.subscribe` et
  `newsletter.unsubscribe`, pour `phil/automations`.
- `NewsletterPrivacy` pour `phil/privacy-bundle`, et les webhooks d'audience par `phil/standard-webhooks-bundle`.
- Les dépôts Doctrine DBAL, `NewsletterSchema` et `NewsletterSchemaListener`, testés sur MySQL 8.4 et PostgreSQL 17 ;
  une cible de fuzzing pour les liens signés ; `lint:container` exécuté sur une application avec le bundle.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, sa configuration avec un site et un profil d'expéditeur,
  ses routes sous `/newsletter`, et `NEWSLETTER_SECRET` dans `.env`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
