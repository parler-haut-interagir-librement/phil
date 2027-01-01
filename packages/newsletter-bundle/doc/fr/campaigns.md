<!-- phil-dev source-sha256=c689f029619014c88bf00adfb53c0e9f9c3adfdfae08142c52dfd25095ecc164 -->
# Campagnes

Une `Campaign` est un message à une liste, ou à un segment de celle-ci : un sujet, un préentête — la ligne que les
clients de courriel montrent après le sujet —, un corps en Markdown, le gabarit qui le met en page, le profil
d'expéditeur avec lequel il part, la façon dont ses clics sont comptés, et son auteur. Elle se modifie tant qu'elle est
un brouillon, est approuvée, planifiée ou envoyée tout de suite, et est envoyée une seule fois. Son corps tient en
262 144 octets au plus (`Campaign::MAX_BODY_BYTES`), puisqu'il est mis en page de nouveau pour chaque destinataire ; un
corps plus long est refusé avec `InvalidNewsletterValue`.

```php
use Phil\NewsletterBundle\Application\Campaigns;
use Phil\NewsletterBundle\Domain\Model\Campaign;

$campaign = new Campaign($id, $site, $list->id, 'November news', $markdown, preheader: 'Three new games', author: $user->getUserIdentifier());
$campaignRepository->save($campaign);

$campaigns->approve($campaign);       // by the signed-in user of the approving role
$campaigns->sendNow($campaign);
$campaigns->schedule($campaign, new DateTimeImmutable('2026-11-20 09:00'));
$campaigns->cancel($campaign);
$campaigns->results($campaign->id);   // deliveries by state, clicks by link
```

## Approbation

Avec `approval.required`, activé par défaut, une campagne part une fois approuvée : `sendNow()` refuse avec
`InvalidNewsletterValue` une campagne qui attend son approbation, et une campagne planifiée dont l'heure est venue
attend, planifiée, d'être approuvée, puis démarre à la minute suivante de la planification.

`Campaigns::approve()` enregistre qui a approuvé la campagne et quand, sous la forme d'un `CampaignApproval` :
l'identifiant d'utilisateur de l'utilisateur connecté, tel que la sécurité de Symfony le donne, et l'instant de
l'horloge. Elle lève `ApprovalRefused` quand l'utilisateur n'a pas le rôle de `approval.role`, `ROLE_NEWSLETTER_APPROVER`
par défaut, ou n'est pas connecté. `CampaignApproved` est distribué une fois l'approbation sauvegardée.

Avec `approval.four_eyes`, l'approbateur doit être quelqu'un qui n'a ni écrit ni modifié la campagne : une campagne sans
auteur n'est alors jamais approuvée. Le bundle ne connaît les personnes qui l'ont modifiée que si l'application les
nomme ; donnez donc à `edit()` l'utilisateur connecté, chaque fois :

```php
$campaign->edit($subject, $markdown, $preheader, null, null, null, ClickTracking::Aggregate, editor: $user->getUserIdentifier());
$campaignRepository->save($campaign);
```

Une modification sans `editor` n'est pas refusée, et la règle laisse alors la personne qui l'a faite l'approuver. Sans
la règle, une personne peut approuver ce qu'elle a écrit.

L'approbation vaut pour la campagne telle qu'elle est, dans sa mise en page telle qu'elle est. `Campaign::edit()` la
retire, pour que ce qui part soit ce qui a été approuvé ; `Campaigns::withdrawApproval()` la retire volontairement.
Quand le gabarit que nomme la campagne a été modifié, ajouté ou retiré depuis, `sendNow()` lève
`InvalidNewsletterValue`, et une campagne planifiée attend, avec une erreur dans le journal : approuvez-la de nouveau.
Un brouillon ou une campagne planifiée est approuvé ; une campagne en cours d'envoi, envoyée ou annulée ne l'est pas.

L'auteur, les personnes qui ont modifié la campagne et l'approbateur sont des identifiants d'utilisateur de
l'application, d'au plus 191 caractères, gardés dans les tables de la campagne ; ils nomment des membres de l'équipe,
jamais des abonnés. Une personne qui demande l'effacement de ses données dans l'application peut y être nommée : le
bundle ne l'efface pas.

## Le corps et sa mise en page

Le corps est du Markdown, compilé et assaini par `phil/markup` à son niveau `all` : aucun script, aucun attribut
d'événement, rien qu'un message ne doive contenir. Il est ensuite mis en page :

- par la mise en page de la maison, `@PhilNewsletter/email/layout.html.twig` : une colonne, lisible sans images, ses
  styles en ligne, les liens vers le centre de préférences et de désinscription au bas ;
- ou par un gabarit que nomme la campagne, écrit par un administrateur ou un membre, produit dans le bac à sable.

Une mise en page lit `subject`, `preheader`, `content` — le corps, déjà assaini —, `list_name`, `site`,
`unsubscribe_url`, `preferences_url` et `sender` — son `name`, son `mailing_address` et son `contact`. Voir
[L'identification de l'expéditeur](#lidentification-de-lexpéditeur).

La partie texte du message est tirée de son HTML par `TextPart`, qui écrit l'adresse de chaque lien web entre chevrons
après ses mots : un lecteur de la partie texte trouve quand même les liens de désinscription, du centre de préférences
et, dans une confirmation, de confirmation. L'en-tête, les styles et ce qui est caché, le texte de préaperçu compris,
sont omis. `ContentRenderer` accepte en dernier argument un autre `HtmlToTextConverterInterface` de Mime ; il retourne
du texte décodé.

## Les gabarits des administrateurs et des membres

Un `Template` est un sujet et une source Twig, pour un site ou, sans site, partagé par tous. Il met en page des
campagnes, est envoyé seul par une automatisation, ou remplace la confirmation d'une double confirmation sous la clé
`confirmation`.

Il n'est jamais produit par le Twig de l'application. `SandboxedTemplates` le produit dans un `Twig\Sandbox\Sandbox`,
sur un environnement à part où rien n'est enregistré, sous une `SecurityPolicy` stricte :

| Permis | |
|---|---|
| Balises | `apply`, `for`, `if`, `set`, `with` |
| Filtres | `abs`, `capitalize`, `date`, `default`, `e`, `escape`, `first`, `join`, `last`, `length`, `lower`, `nl2br`, `number_format`, `replace`, `round`, `slice`, `striptags`, `title`, `trim`, `upper`, `url_encode` |
| Fonctions, méthodes, propriétés | aucune |

Le contexte contient des chaînes, des nombres, des listes et le corps assaini. L'opérateur d'intervalle `1..1000000` est
refusé quand un gabarit se compile, pour qu'aucun gabarit ne boucle plus de fois que ses données n'ont d'éléments ; une
source contient 64 Kio au plus. `RenderBudget` borne ce qu'un rendu dépense pendant qu'il s'exécute, avant que la sortie
soit mesurée, pour qu'un gabarit n'épuise ni la mémoire ni le temps d'un *worker* — une chaîne doublée vingt fois par
`set`, un `replace` ou un `join` qui multiplie son entrée, des boucles imbriquées sur de longues listes :

| Budget d'un rendu | Défaut | Option |
|---|---|---|
| Chaque chaîne que produit une concaténation, un filtre ou une sortie, blocs capturés compris | 1 Mio | `render_budget.max_value_bytes` |
| Toutes ces chaînes ensemble | 16 Mio | `render_budget.max_total_bytes` |
| Éléments que parcourent les boucles, toutes ensemble | 10 000 | `render_budget.max_loop_items` |
| La sortie | 1 Mio | — |

`replace` et `join` mesurent leur résultat avant de le construire, et `number_format` écrit au plus 100 décimales. Un
gabarit qui dépasse son budget, ou qui enfreint la politique, lève `InvalidNewsletterValue` ; `check()` avertit un
éditeur avant la sauvegarde du gabarit. Les gabarits compilés sont gardés pour le message suivant, jusqu'à 64, et
oubliés à `reset()`.

Le bundle exige Twig 3.32.1 ou plus récent : avant la 3.31.1, `join`, `first` et `last` pouvaient lire les propriétés
publiques d'un objet du contexte qui n'est pas itérable, et une affectation, un test ou un argument étalé pouvait
appeler `__toString()` sans consulter la politique ; avant la 3.32.1, le résultat d'un opérateur, comme `[objet] + []`,
le pouvait aussi. Un test fait le rendu de chacun de ces cas contre un objet du contexte et vérifie que rien de l'objet
n'en sort.

## L'éditeur Markdown

`@PhilNewsletter/editor/markdown.html.twig` est une zone de texte avec une barre d'outils — titre, gras, italique,
lien, liste, citation — et un aperçu, par le contrôleur Stimulus `phil--newsletter-bundle--markdown-editor` :

```twig
{{ include('@PhilNewsletter/editor/markdown.html.twig', {name: 'body', value: campaign.body, preview_url: path('phil_newsletter_preview')}) }}
```

L'aperçu envoie le texte par `POST` à `phil_newsletter_preview`, qui ne répond qu'au rôle configuré, et montre le message
mis en page dans un cadre en bac à sable sans scripts, derrière un `Content-Security-Policy: sandbox`. Sans JavaScript,
la zone de texte reste le champ que le formulaire envoie.

## L'envoi

Envoyer une campagne démarre une exécution d'envoi et envoie un message `SendCampaign` qui nomme la campagne et
l'exécution. Son *handler* demande les destinataires au `SegmentResolver` — chaque abonné de la liste qui peut recevoir,
lu par pages de 500 — et crée un envoi par destinataire, sous l'exécution, dont l'identifiant est tiré de la campagne et
de l'abonné, de sorte que traiter le message de nouveau ne met rien en file deux fois et qu'aucune exécution ultérieure
de la campagne n'envoie deux fois au même destinataire ; chaque nouvel envoi reçoit un message `SendDelivery`. Les
messages partent par lots de 500 par le `BatchDispatcher` de Messenger : un transport qui envoie plusieurs messages à
la fois — Doctrine, Redis, AMQP, Amazon SQS — fait une requête par lot plutôt qu'une par destinataire. Une fois
qu'ils sont tous en file, l'exécution garde leur nombre. La planification `newsletter` démarre les campagnes planifiées
chaque minute.

Chaque message d'une exécution prend le gabarit tel qu'il était à son démarrage : modifié ou retiré pendant que les
messages partent, il ne change que ceux de la campagne suivante.

Quand la file refuse ou perd le message `SendCampaign` lui-même, la campagne resterait `sending` sans personne pour
l'envoyer. La planification la redemande après un quart d'heure, puis chaque quart d'heure, tant que ses messages ne
sont pas tous en file et que son exécution a démarré il y a moins de 24 heures. Une plus ancienne est laissée en paix,
car ses nouvelles ont pu vieillir : mettez son exécution en pause et reprenez-la pour l'envoyer, ou annulez-la.

Quand le transport refuse un lot, le *handler* échoue et Messenger réessaie `SendCampaign`. La nouvelle tentative
trouve l'exécution encore en cours de mise en file et remet d'abord en file, par `SendRuns::queuePending()`, chaque
envoi de l'exécution qui reste à faire — ceux du lot refusé, dont les messages ne sont jamais partis —, puis crée et
met en file le reste. Un envoi mis en file deux fois part une seule fois : le *worker* qui le réclame le premier
l'envoie. Une fois que Messenger abandonne, la planification redemande la campagne, comme ci-dessus. Un envoi dont le
message à lui s'est perdu reste `queued`, et son exécution n'est jamais terminée : mettez-la en pause, puis reprenez-la,
et `SendRuns::resume()` remet en file chaque envoi qu'elle retient et qui reste à faire.

Chaque `SendDelivery` vérifie de nouveau l'abonné : celui qui a quitté la liste, s'est mis en pause, a rebondi ou s'est
plaint entre-temps est ignoré, tout comme tout le monde quand la campagne a été annulée. Hors de la fenêtre d'envoi du
profil, le message est renvoyé avec un délai jusqu'à la prochaine ouverture ; au-delà du rythme du profil pour le
domaine du destinataire, ou de son plafond quotidien, après l'attente que donne le limiteur de débit. Un transport qui a
dépassé la limite de son propre limiteur de débit — voir
[Le plafond du fournisseur](configuration.md#le-plafond-du-fournisseur) — renvoie le message dès que ce limiteur le
permet, sans échec compté et sans que l'envoi change. Un échec de transport laisse l'envoi à réessayer, et
`MailNotSent` est levée pour les nouvelles tentatives de Messenger : elle nomme le message, la classe de l'échec et son
code, jamais les mots du serveur, qui citent souvent l'adresse et iraient au journal. Un abonné en pause dont la pause
est terminée reçoit de nouveau.

Avant toutes ces vérifications, le *worker* réserve l'envoi : il passe à `sending` seulement s'il est encore en file ou
en échec, et seul le *worker* dont la réservation aboutit continue. Quand deux *workers* reçoivent le même
`SendDelivery` — un message que Messenger livre de nouveau, un doublon sur le transport —, l'autre le laisse, pour
qu'aucun abonné ne reçoive le message deux fois et que la campagne ne le compte qu'une fois. Chaque issue enregistre
l'envoi, ce qui met fin à la réservation : envoyé, ignoré, en échec, ou remis en file pour une tentative plus tard ; une
exception le rend tel qu'il était. Un *worker* arrêté entre la réservation et l'enregistrement laisse l'envoi à
`sending`. Après une heure, la planification le clôt comme `interrupted`, qui compte comme ignoré, pour que l'exécution
se termine, et le journal reçoit un avertissement avec l'exécution et leur nombre : personne ne sait si le message est
parti. `SendRuns::sendInterrupted($runId)` renvoie ceux d'une exécution, avec le même `Message-ID`, quand vous le
décidez. Sans le Scheduler, appelez vous-même `Campaigns::closeInterrupted()`.

## Les exécutions d'envoi et le disjoncteur

Un `SendRun` est une tentative d'envoi d'une campagne : son numéro, à partir de 1, et un identifiant tiré de la campagne
et de ce numéro ; son état, `running`, `paused`, `completed` ou `cancelled` ; combien de messages elle a mis en file ;
ce qu'il est advenu d'eux — `sent`, `failed` (chaque tentative que le transport a refusée ; un message envoyé après une
nouvelle tentative compte dans les deux), `skipped`, `bounced` et `complained` — ; et quand elle a démarré, fini la mise
en file, été mise en pause et pris fin. Chaque *worker* ajoute à ces comptes dans le stockage, en une seule instruction,
et un état ne change qu'à partir de l'état dans lequel il a été lu, pour que les *workers* d'une même exécution ne se
fassent rien perdre les uns aux autres. Les messages ne portent que des identifiants : l'envoi, la campagne,
l'exécution.

```php
use Phil\NewsletterBundle\Application\SendRuns;
use Phil\NewsletterBundle\Domain\Enum\SendRunCounter;

foreach ($sendRuns->ofCampaign($campaign->id) as $run) {
    $run->status;                           // SendRunStatus
    $run->queued;
    $run->count(SendRunCounter::Sent);
    $run->pauseReason;                      // PauseReason, while it is paused
}

$sendRuns->pause($runId);                   // an operator holds it
$sendRuns->resume($runId);                  // an operator sends again what it holds
$sendRuns->cancel($runId);                  // what it had not sent is skipped
```

Une exécution est terminée une fois que chaque message qu'elle a mis en file a été envoyé ou ignoré ; `SendRunCompleted`
est distribué.

**Le disjoncteur.** Après chaque message compté, l'exécution est relue : dès qu'au moins `circuit_breaker.minimum`
messages ont été tentés depuis son démarrage ou sa dernière reprise, elle est mise en pause quand la part des messages
envoyés signalés comme pourriel dépasse `complaint_rate`, que la part de ceux qui ont rebondi dépasse `bounce_rate`, ou
que la part des tentatives que le transport a refusées dépasse `transport_failure_rate` — lus dans cet ordre, en
pourcentage ; un transport qui a dépassé la limite de son limiteur de débit n'a rien refusé et ne compte dans aucune.
`SendRunPaused` est distribué avec le `PauseReason` et les comptes qui l'ont décidée, `sent`, `failed`, `bounced` et
`complained`, pour que l'application avertisse un opérateur. Les
rebonds et les plaintes d'un envoi viennent de la boîte des rebonds ou du webhook du fournisseur, et chacun est compté
une seule fois.

Une exécution en pause n'envoie rien : chacun de ses messages qu'un *worker* reçoit reste en file. Rien ne la reprend
sauf un opérateur : `SendRuns::resume()` remet en file ce que l'exécution retient, en file ou en échec, par lots de
500, distribue `SendRunResumed`, et le disjoncteur compte à partir de là. Il n'y a ni reprise automatique, ni montée
progressive du rythme après elle, ni essai sur une partie du public avant le reste : une application qui les veut les
construit sur ces services. `SendRuns::pause()` retient pour un opérateur une exécution en cours, avec la raison
`operator` ; `cancel()` termine une exécution en cours ou en pause et ignore ce qu'elle n'avait pas envoyé.

`circuit_breaker: false` désactive le disjoncteur ; les exécutions comptent, se terminent et répondent toujours à un
opérateur.

Une exécution en pause retient ses messages alors que la file paraît vide et en santé. Avec `phil/monitoring-bundle`
installé, le contrôle de santé `newsletter` est `degraded` tant qu'une exécution est mise en pause par le disjoncteur ou
par le contrôle avant envoi, jusqu'à ce qu'un opérateur la reprenne ou l'annule ; une exécution qu'un opérateur a mise
en pause n'est pas signalée.

## Le contrôle avant envoi

Un destinataire qui ne se fie pas à un expéditeur met ses courriels au pourriel, et chaque campagne envoyée ainsi abaisse
la réputation du domaine. Avant qu'une campagne mette ses messages en file, `SendingCheck` lit :

- **le SPF, le DKIM et le DMARC** du domaine de `from`, dans le DNS, avec `phil/mail-auth-check` : un enregistrement SPF
  sous ses dix recherches avec les inclusions attendues, une clé utilisable à chaque sélecteur DKIM, un enregistrement
  DMARC, et un chemin de retour aligné sur le domaine ou une signature DKIM sur laquelle s'appuyer. Un profil qui ne
  nomme aucun sélecteur DKIM échoue, car les grands fournisseurs de courriel exigent une signature DKIM des envois en
  nombre ;
- **les plaintes** : parmi les messages envoyés par les exécutions que son profil a démarrées dans les `complaint_days`
  derniers jours, dès qu'il y en a `complaint_minimum`, la part signalée comme pourriel, qui ne dépasse pas
  `complaint_rate`, en pourcentage.

Un profil qui échoue est bloqué : l'exécution est mise en pause avant son premier message, ses messages sont mis en file
et retenus, et `SendRunPaused` est distribué avec la raison `authentication` ou `complaints`. Une recherche DNS qui
échoue le bloque comme un enregistrement absent.

```php
use Phil\MailAuthCheck\Status;
use Phil\NewsletterBundle\Application\Exception\SendingBlocked;
use Phil\NewsletterBundle\Application\Sending\SendingCheck;

$verdict = $sendingCheck->profile('news');  // or campaign($campaign->id)
$verdict->canSend();
$verdict->blockedBy;                        // PauseReason, or null
$verdict->sent;                             // of late, and $verdict->complained

foreach ($verdict->findings as $finding) {
    if (Status::Fail === $finding->status) {
        $finding->message;                  // what to publish, and where
    }
}

try {
    $sendRuns->resume($runId);
} catch (SendingBlocked $blocked) {
    $blocked->verdict;                      // the DNS is not fixed yet
}
```

`SendRuns::resume()` relit le SPF, le DKIM et le DMARC et refuse de reprendre tant que l'un d'eux échoue. Elle ne relit
pas les plaintes : l'opérateur qui reprend l'exécution les a jugées, et le disjoncteur surveille le reste de
l'exécution. La campagne suivante du profil est retenue à son tour tant que la part reste au-dessus de la limite.

Une exécution garde le profil sous lequel elle démarre, et envoie, est contrôlée et reprend sous lui jusqu'à son dernier
message. Une liste ou une campagne qui nomme un autre profil change les exécutions à venir : ses messages passés et
leurs plaintes restent au profil qui les a envoyés. Un autre profil ne libère donc pas une exécution en pause : corrigez
celui qu'elle garde, dans la configuration ou le DNS, puis reprenez-la. Un profil retiré de la configuration fait
échouer les exécutions qui le gardent.

Le contrôle lit le DNS chaque fois, dans le *worker* qui démarre la campagne ou la requête qui reprend une exécution, et
ne garde rien. Il ne retient que les campagnes, et une exécution déjà en cours n'est pas contrôlée de nouveau. La
signature DKIM elle-même n'est pas lue : nommez les sélecteurs avec lesquels le transport signe vraiment. Une
application qui lit le DNS autrement définit son propre `Phil\MailAuthCheck\Contract\TxtResolver`, ou son propre
`Phil\MailAuthCheck\MailAuthCheck` pour ajouter des vérifications.

La confirmation d'un abonnement et un gabarit envoyé seul partent toujours. Quand le SPF, le DKIM ou le DMARC de leur
profil échoue, le journal reçoit un `warning` avec le profil, les codes et ce qu'il faut publier, jamais l'adresse. Le
DNS est lu pour cela une fois par jour au plus pour chaque profil, compté dans le groupe de `rate_limiter_storage`.

`before_sending.authentication: false` laisse le DNS de côté, pour les campagnes et pour cet avertissement, pour un
poste de développement ou un domaine vérifié ailleurs ; `before_sending: false` ne laisse que l'[identification de
l'expéditeur](#lidentification-de-lexpéditeur), qu'aucune option ne désactive.

## Les profils d'expéditeur

Un profil est l'origine d'un message et sa façon de partir : l'expéditeur, l'adresse de réponse, l'unique transport de
Mailer qu'il utilise — choisi avec l'en-tête `X-Transport` ; il n'y a aucune rotation entre les transports —, sa fenêtre
d'envoi, son plafond quotidien et son rythme par domaine de destinataire, compté pour chaque domaine à part sur le
limiteur de débit de Symfony, dans un groupe de cache que les *workers* partagent. Une liste nomme son profil ; une
campagne peut en nommer un autre ; un gabarit envoyé seul part avec le profil par défaut.

Chaque message porte l'expéditeur du profil, `List-Unsubscribe` et `List-Unsubscribe-Post`, `List-Id`,
`Precedence: bulk` pour une campagne, l'identifiant de l'envoi comme métadonnée de Mailer, que le webhook d'un fournisseur renvoie,
et, avec `bounces.verp`, un chemin de retour qui nomme l'envoi. Son `Message-ID` vient de l'envoi et reste le même s'il
repart. Certains fournisseurs mettent le leur à la place.

## L'identification de l'expéditeur

La loi canadienne anti-pourriel (LCAP, art. 6) veut que chaque message commercial dise qui l'envoie. L'`identity` d'un
profil contient les trois éléments : le nom, l'adresse postale et un moyen de joindre l'expéditeur, tous valides au moins
60 jours après l'envoi. Elle vient de la configuration, hors de portée de ceux qui écrivent les campagnes.

```yaml
phil_newsletter:
    profiles:
        news:
            from: 'news@example.com'
            identity:
                name: 'Example Inc.'
                mailing_address: '1 Main Street, Montréal QC H2X 1Y4'
                contact: 'hello@example.com'
```

La mise en page de la maison et la confirmation la montrent au bas du message. Un gabarit d'un administrateur l'écrit où
il veut, avec `{{ sender.name }}`, `{{ sender.mailing_address }}` et `{{ sender.contact }}` ; celui qui ne montre pas les
trois au complet la reçoit à la fin du message.

Un profil sans `identity` n'envoie rien :

- l'exécution d'une campagne est mise en pause avant son premier message, avec la raison `identification`, et ne reprend
  pas tant que l'identité manque ;
- la confirmation d'un abonnement et un gabarit envoyé seul lèvent `SenderNotIdentified` dans le *worker* :
  Messenger ne les relance pas et les garde dans son transport d'échecs, d'où ils repartent une fois l'identité
  configurée ;
- la page d'abonnement échoue, puisqu'une demande de consentement dit elle aussi qui la fait.

L'aperçu de l'éditeur ne refuse rien.

## Mise à niveau vers 0.9

- **La table `phil_newsletter_campaign_editor` et quatre colonnes s'ajoutent aussi** : `pending_external_id` de
  `phil_newsletter_membership`, `approved_layout` de `phil_newsletter_campaign`, `layout` et `asked_at` de
  `phil_newsletter_send_run`. Exécutez la migration avant le déploiement : les abonnements et les campagnes les lisent
  et y écrivent.
- **Une campagne approuvée avant la mise à niveau et qui nomme un gabarit s'approuve de nouveau** : son approbation ne
  dit rien du gabarit. Celle qui prend la mise en page de la maison reste approuvée.
- **`Subscriptions::subscribe()` ne lie `$externalId` qu'une fois l'adresse confirmée.** Une application qui sait que
  l'adresse est celle de la personne passe `addressVerified: true` ; une liste sans double confirmation ignore sinon
  l'identifiant. Voir [L'identifiant de l'application](subscriptions.md#lidentifiant-de-lapplication).
- **Sous `approval.four_eyes`, passez à `Campaign::edit()` la personne qui modifie**, son dernier argument : le bundle
  ignore sinon qui a changé la campagne. Voir [Approbation](#approbation).
- **Le code qui attrape `TransportExceptionInterface` autour des *handlers* attrape `MailNotSent`.**
- Un dépôt propre à l'application implémente les nouvelles méthodes de `SubscriberRepository`, de `SendRunRepository` et
  de `SuppressionRepository` ; `DeliveryRepository::save()` change un envoi que `create()` a gardé et n'en insère
  jamais, et `Subscriber::delivered()` disparaît, remplacée par `messageAccepted()`. `suppress()` prend une
  `SuppressionReason`.
- `SendRuns::current()` retourne `null` plutôt que de démarrer une exécution ; `Campaign::start()` et `approve()`
  prennent le `Layout`.
- **Chaque profil d'expéditeur dit qui envoie.** Donnez à chacun une `identity`, avec son `name`, son `mailing_address`
  et son `contact`, avant de déployer : sans elle, aucune campagne, aucune confirmation ni aucun gabarit ne part, et la
  page d'abonnement échoue. Aucune option ne désactive cette règle.
- **Les tables `phil_newsletter_consent` et `phil_newsletter_soft_bounce` s'ajoutent**, et la colonne `sender_profile`
  de `phil_newsletter_send_run`. Exécutez la migration avant le déploiement : les abonnements, les départs, les rebonds
  et les campagnes y écrivent. Voir [Mise à niveau depuis 0.8](storage.md#mise-à-niveau-depuis-08) pour le profil des
  exécutions déjà là. Planifiez `phil:newsletter:purge-consents` chaque jour. Les abonnés déjà là n'ont aucune
  preuve : le bundle n'en invente pas. Voir [La preuve du consentement](subscriptions.md#la-preuve-du-consentement).
- **`Subscriptions::subscribe()` et `join()` exigent la preuve du consentement**, une `ConsentEvidence` qui contient le
  texte que la personne a accepté ou le motif de son consentement tacite ; sans elle, ils lèvent
  `InvalidNewsletterValue`. C'est le troisième argument des deux, et `$externalId` devient le quatrième de
  `subscribe()` : nommez-le, ou déplacez-le. Voir
  [La preuve du consentement](subscriptions.md#la-preuve-du-consentement).
- Un gabarit `subscribe.html.twig` remplacé par l'application montre `consent`, le texte gardé comme preuve, près du
  bouton.
- `Subscriptions` prend le `ConsentRepository` après l'`EngagementRepository` ; `SubscriptionController`, les
  `SenderProfiles`, le traducteur et la version du formulaire avant le limiteur ; `NewsletterPrivacy`, les `Consents` ;
  `ContentRenderer::template()`, la `SenderIdentity`. Le bundle les relie tous ; seule une application qui les construit
  elle-même change ses appels.

- **Le contrôle avant envoi est activé par défaut.** Nommez les sélecteurs avec lesquels le fournisseur signe dans
  `profiles.<name>.authentication.dkim_selectors` de chaque profil, publiez le SPF et le DMARC de son domaine, puis
  lisez `SendingCheck::profile()` avant la première campagne. Mettez `before_sending: false` dans les environnements qui
  n'envoient aucun vrai courriel, `dev` et `test`, et pour envoyer comme avant.
- **Chaque site a besoin de son `base_url`.** Une liste, une inscription ou une campagne d'un site absent de `sites`
  est refusée par `SiteWithoutBaseUrl` ; les liens de ses messages prenaient jusqu'ici l'hôte du routeur. Réglez
  `sites.<key>.base_url` pour chaque site qui a une liste. Voir [Les sites](subscriptions.md#les-sites).
- **Un abonné actif confirme lui aussi une liste à double confirmation.** `Subscriptions::subscribe()` l'y ajoutait tout
  de suite. Une application qui a déjà son consentement appelle `join()`. Voir
  [Les listes et les abonnés](subscriptions.md#les-listes-et-les-abonnés).
- **Le type du rebond d'un fournisseur est lu.** Seul un échec définitif ou inconnu d'un événement `bounce` ou `dropped`
  supprime l'adresse. Voir [Les webhooks des fournisseurs](bounces.md#les-webhooks-des-fournisseurs).
- Un dépôt propre à l'application implémente `SubscriberRepository::countSoftBounce()`, et oublie les avis comptés dans
  `remove()` ; `Subscriber::softBounce()` disparaît, le compte étant celui du dépôt.
- `SendRunRepository` déclare `totalOfProfile()` et garde `SendRun::$senderProfile`, `SendRuns` prend le `SendingCheck`,
  le `MailingListRepository` et les `SenderProfiles` comme derniers arguments, facultatifs, et `SenderProfile` les sélecteurs DKIM, les inclusions SPF, le chemin de retour et
  l'identité comme derniers arguments, facultatifs.
- `DbalMailingListRepository`, `Subscriptions` et `Campaigns` prennent le `NewsletterUrls` en argument facultatif, et
  `Campaigns` un journal après lui : le code qui les construit lui-même le passe pour avoir le refus.

## Mise à niveau vers 0.3

- **L'approbation est exigée par défaut.** Un brouillon ou une campagne planifiée de 0.2 n'est plus envoyé, ni démarré à
  son heure, tant qu'un utilisateur de `approval.role` ne l'a pas approuvé. Donnez ce rôle aux personnes qui approuvent,
  ou mettez `approval.required: false` pour envoyer comme avant.
- **Les tables gagnent une table, des colonnes et un index.** Exécutez la migration que décrit
  [Mise à niveau depuis 0.2](storage.md#mise-à-niveau-depuis-02) avant que les *workers* de 0.3 démarrent.
- `Campaigns` prend les `SendRuns` comme sixième argument, puis une `ApprovalPolicy` facultative, le vérificateur
  d'autorisation, le stockage des jetons et le répartiteur d'événements. `SendCampaignHandler` prend les `SendRuns` et
  l'indication que l'approbation est exigée ; `SendDeliveryHandler` et `BounceHandler` prennent les `SendRuns` comme
  dernier argument, facultatif. Le bundle les câble tous ; seule une application qui les construit elle-même change ses
  appels.
- `Campaign::start()` prend l'indication que l'approbation est exigée, `true` par défaut ; `Campaign::restore()` prend
  l'approbation comme dernier argument, facultatif ; les constructeurs de `Campaign` et de `Delivery` prennent l'auteur
  et l'exécution d'envoi comme derniers arguments, facultatifs.
- `SendCampaign` nomme l'exécution d'envoi comme deuxième argument, facultatif. Un message mis en file par 0.2, sans
  elle, est traité sous l'exécution de la campagne qui met encore en file, ou sous une nouvelle.
- `DeliveryRepository` déclare `countOfRun()`, `pendingOfRun()` et `skipPendingOfRun()`, et `SendRunRepository` est un
  nouveau port : un dépôt propre à l'application les implémente.
