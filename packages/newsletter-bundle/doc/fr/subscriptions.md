<!-- phil-dev source-sha256=27087cd6e5fc57c0719a6cf8046aaa6862b5c8bc5a037717302f37a081fa384b -->
# Abonnements

## Les listes et les abonnés

Une `MailingList` appartient à un site et a une clé, utilisée dans l'adresse du formulaire d'abonnement, un nom, une
indication de double confirmation, et son profil d'expéditeur. Un `Subscriber` est une personne sur un site : son
adresse, l'identifiant par lequel l'application la connaît quand elle en donne un — l'identifiant externe —, et son
état. Sa place sur chaque liste est une `Membership`.

| `SubscriberStatus` | Signifie |
|---|---|
| `pending` | Attend la confirmation d'une double confirmation |
| `active` | Reçoit ce qu'envoient ses listes |
| `paused` | Ne reçoit rien jusqu'à la fin de la pause, puis reçoit de nouveau sans qu'on le lui demande |
| `unsubscribed` | A quitté chaque liste |
| `bounced` | L'adresse ne reçoit plus de courriel : plus jamais écrite |
| `complained` | A signalé un message comme pourriel : plus jamais écrite |

```php
use Phil\NewsletterBundle\Application\Subscriptions;
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;

$consent = new ConsentEvidence(ConsentSource::Application, $textShown);

$outcome = $subscriptions->subscribe($list, 'ada@example.com', $consent, externalId: $user->getId(), addressVerified: true);
$subscriptions->confirm($subscriberId, $list->id);
$subscriptions->join($subscriberId, $otherList, $consent);
$subscriptions->leave($subscriberId, $list->id, UnsubscribeReason::TooFrequent);
$subscriptions->pause($subscriberId, new DateTimeImmutable('+4 weeks'));
$subscriptions->resume($subscriberId);
```

`subscribe()` et `join()` demandent d'abord [la preuve du consentement](#la-preuve-du-consentement). `subscribe()`
valide ensuite l'adresse avec `phil/email-address` — sa syntaxe, son domaine de premier niveau et les domaines jetables
— et lève `SubscriptionRefused` avec les problèmes et une suggestion en cas de faute de frappe. Il n'interroge jamais le
DNS : la requête qui abonne n'attend pas un résolveur. Une adresse qui a rebondi ou s'est plainte n'est abonnée à rien
et ne reçoit rien. Une liste à double confirmation garde l'abonnement en attente et envoie la confirmation par Messenger
; son lien signé marche sept jours, `confirmation.link_lifetime`. Cela vaut aussi pour un abonné actif ou en pause, puisque n'importe qui peut
taper son adresse dans le formulaire : il garde ses autres listes pendant que la nouvelle attend, et une liste jamais
confirmée ne garde pas abonnée une personne qui quitte les autres. `join()` n'envoie aucune confirmation : appelez-le
pour un abonné que l'application connaît et dont elle a le consentement, comme le fait le centre de préférences.
L'abonnement garde le moment du départ de la confirmation : un message que Messenger livre de nouveau n'envoie rien de
plus, et s'abonner de nouveau lance une nouvelle confirmation. Chaque changement est sauvegardé, puis annoncé par un
événement `AudienceChanged`.

**Une inscription que personne ne confirme expire.** Encore en attente 30 jours après la demande, ou refusée parce que
son domaine ne reçoit pas de courrier, elle est supprimée, avec l'adresse si la personne n'a confirmé aucune autre
liste. La preuve garde la demande et sa fin, sous une empreinte à clé. `confirmation.expire_after` règle le délai,
jamais plus court que celui du lien, et `null` les garde toutes. La planification `newsletter` le fait chaque heure ; sans le Scheduler, lancez
`phil:newsletter:purge` chaque jour.

**Un abonnement que la personne a quitté est gardé tant que vous ne dites pas combien de temps.** Avec
`retention.ended`, `'30 days'` par exemple, la même planification et la même commande le suppriment ce temps après le
départ de la liste, et oublient la personne quand elle n'a plus d'autre abonnement : son adresse, les messages qu'elle a
reçus et ses clics. Ce qui doit y survivre est gardé à part, sous une empreinte à clé :
[la preuve du consentement](#la-preuve-du-consentement) avec son retrait, et la suppression d'une adresse qui a rebondi
ou s'est plainte. Une automatisation annulée plus tard que cela ne retrouve plus la personne.

## Les abonnés silencieux

Une adresse que personne ne lit plus finit en piège à pourriels. Le bundle peut demander, une seule fois, à toute
personne qui n'a rien fait depuis longtemps si elle reste, puis arrêter :

```yaml
phil_newsletter:
    inactivity:
        ask_after: '18 months'
        stop_after: '30 days'
```

C'est éteint par défaut. Une fois allumé, la planification `newsletter`, ou la commande `phil:newsletter:purge`, met en
file le message « Voulez-vous rester ? » pour chaque abonné qui peut recevoir et qui a une liste active. Le message
nomme ses listes, porte un lien vers une page avec un bouton, et dit quand tout s'arrête sans réponse. Ce délai part du
moment où le message est parti : personne n'est désabonné sans lui. Chaque liste prend alors fin avec une preuve de
provenance `inactivity`, un événement `AudienceChanged`, et `retention.ended` si vous le réglez.

Une action, c'est ce que la personne fait elle-même : confirmer, rejoindre ou quitter une liste, faire une pause,
revenir, enregistrer ses préférences ou répondre au message. Dire qu'elle reste est un consentement exprès, gardé comme
preuve pour chaque liste sous la provenance `renewal`.

Ce qui ne compte pas : **un clic**, parce que la plupart des gens lisent sans laisser de trace et que les clics
mesureraient le suivi de vos campagnes ; ouvrir une page sans se servir de son bouton, parce que les analyseurs de
courriel le font ; ce que fait une automatisation ; une inscription demandée et jamais confirmée, parce que n'importe
qui peut taper une adresse. Quand l'application voit ce que le bundle ne voit pas, une réponse par exemple, elle le dit :

```php
$subscriptions->recordAction($subscriberId);
```

Le message part avec le profil d'expéditeur de la première liste de la personne, dans sa fenêtre et à sa cadence :
l'allumer sur une vieille liste étale donc les messages sur des jours. Celui qui n'a pas pu partir en 30 jours est remis
en file. Pour les abonnés gardés avant la version 0.11, dont la dernière action n'est pas connue, la date de leur
dernier abonnement en tient lieu.

Un site écrit son propre message dans un gabarit de clé `stay_subscribed`, rendu dans le bac à sable avec `list_name`,
les listes séparées par des virgules, `stay_url`, `stop_on`, une date comme `2027-02-01`, `preferences_url`,
`unsubscribe_url`, `site` et `sender`.

## L'identifiant de l'application

`externalId` lie un abonné à une personne de l'application : ses demandes d'accès et d'effacement, les déclencheurs des
automatisations et les webhooks passent par lui. N'importe qui peut taper l'adresse d'une autre personne ; il n'est donc
lié qu'une fois l'adresse reconnue comme celle de la personne :

- avec `addressVerified: true`, tout de suite, même quand l'abonné est déjà là sans identifiant : ne le passez que pour
  une adresse que l'application a confirmée elle-même, comme celle du compte connecté ;
- sans lui, sur une liste à double confirmation, quand le lien de la confirmation est utilisé ; d'ici là, les événements
  ne portent aucun identifiant externe. Quand deux demandes attendent pour la même liste avec des
  identifiants différents, ou l'une sans aucun, rien ne dit à laquelle la personne répond : aucun n'est lié. Un départ
  oublie celui qui attend ;
- sans lui, sur une liste sans double confirmation, jamais.

Un identifiant déjà lié n'est jamais remplacé. Une limite demeure : une personne qui confirme une demande qu'elle n'a
pas faite, pour une liste qu'elle veut bien, lie son adresse à qui l'a faite. Une application qui a des adresses
vérifiées l'évite en n'abonnant qu'avec celles-ci.

## Les limites du formulaire

Le formulaire d'abonnement public est limité par défaut : chaque envoi peut faire parvenir une confirmation à une adresse
dont le titulaire n'a rien demandé, et dépense le quota et la réputation de l'expéditeur. `subscription.rate_limit` compte,
avec le limiteur de débit de Symfony, dans le groupe de `rate_limiter_storage`, sous `lock.factory` quand l'application en
définit un :

| Compte | Valeur par défaut | Refusé |
|---|---|---|
| Par adresse de client, ou par réseau IPv6 /64 | 10 par heure, fenêtre glissante | `429`, `Too many attempts: please try again later.` |
| Par adresse saisie, sur chaque site, abonnée ou non | 5 par heure, fenêtre glissante | `429`, la même page |
| La confirmation d'une double confirmation, par abonné et par liste | une toutes les 5 minutes, seau à jetons | Aucune confirmation n'est envoyée ; la page remercie comme toujours |

L'adresse saisie est dépouillée de ses espaces et mise en minuscules, pour que ses graphies partagent leur compte, et
elle est comptée qu'elle soit abonnée ou non : les réponses n'apprennent à personne qui est sur une liste. Un refus par le
compte du client ne dépense rien de celui de l'adresse. Les clés des comptes sont des empreintes à clé, sous une clé dérivée du secret par HKDF-SHA256 sous
`phil_newsletter.subscription_limiter` : le
stockage ne contient aucune adresse, ni IP ni courriel. Un abonnement refusé par le délai garde sa place, en attente, et
n'annonce rien ; `subscribe()` répond `SubscribeOutcome::ConfirmationDelayed`. Une personne qui s'abonne de nouveau après
le délai reçoit une nouvelle confirmation.

```yaml
phil_newsletter:
    subscription:
        rate_limit:
            per_ip: { limit: 20, interval: '30 minutes' }
            per_address: { limit: 3, interval: '1 day' }
            resend_delay: '15 minutes'
```

`rate_limit: false` désactive les trois limites, pour une application qui limite le formulaire avant le bundle, par
exemple à son mandataire inverse. L'adresse du client est lue par `Request::getClientIp()` : derrière un mandataire,
définissez `framework.trusted_proxies`, sinon chaque client compte comme le mandataire. Faites pointer
`rate_limiter_storage` vers un groupe que chaque serveur Web partage, comme Redis : un groupe propre à chaque serveur
compte chaque serveur à part. Les intervalles et le délai suivent le format du composant Rate Limiter, comme
`15 minutes` ; une valeur qui n'est pas une durée positive est refusée à la construction du conteneur.

## La vérification du domaine dans le worker

Avec `check_mail_domain: true`, la valeur par défaut, le worker qui gère `SendConfirmation` demande au DNS si le domaine
de l'adresse reçoit du courriel avant d'envoyer la confirmation :

| Ce que dit le DNS | Ce qui se passe |
|---|---|
| Des enregistrements MX, ou un enregistrement A ou AAAA | La confirmation est envoyée. |
| Aucun enregistrement MX, A ni AAAA, ou un MX nul (RFC 7505) | Aucune confirmation ; l'abonnement à la liste devient `refused`, et un avis est journalisé. |
| La recherche échoue ou expire | La confirmation est envoyée : un échec ne dit rien du domaine. |

L'avis nomme l'abonné et la liste par leurs identifiants et la réponse du DNS (`no_record` ou `null_mx`), jamais
l'adresse, comme chaque message et chaque ligne de journal du bundle. Un abonnement refusé n'est pas annoncé. S'abonner
de nouveau commence une nouvelle confirmation, et une nouvelle vérification : un domaine dont les serveurs de courriel
manquaient pendant un temps est accepté dès qu'ils répondent. Une adresse à littéral IP n'est pas vérifiée. Une personne
qui confirme, ou qui part, pendant que le DNS est interrogé garde ce qu'elle a choisi.

Un transport qui refuse la confirmation lève `MailNotSent`, que Messenger réessaie : elle ne nomme ni l'adresse ni ce
que le serveur a répondu.

Le message lui-même ne porte que les identifiants de l'abonné et de la liste ; ce dont le worker a besoin est lu dans le
stockage quand il le gère.

## Les pages

| Page | Ce qu'elle fait |
|---|---|
| Abonnement | Un formulaire avec l'adresse, un jeton CSRF et un champ caché que les robots remplissent, sous [les limites du formulaire](#les-limites-du-formulaire). Il donne la même réponse quoi qu'il soit advenu de l'adresse, pour que personne n'y apprenne qui est abonné. Au-dessus du bouton, le texte du consentement dit qui le demande, pour quoi et comment le retirer. |
| Confirmation | Un bouton qui confirme ; suivre le lien seul ne confirme rien, puisque les analyseurs de courriel suivent les liens. |
| Désinscription | Un choix entre la liste du message et toutes les listes, et une raison facultative. |
| Rester | Les listes d'un abonné inactif, et un bouton qui dit qu'il reste ; ouvrir la page seulement ne répond rien. Voir [Les abonnés silencieux](#les-abonnés-silencieux). |
| Centre de préférences | Les listes du site à cocher, une pause d'une, de quatre ou de douze semaines, le retour, le départ de tout. |

Les pages sont des gabarits Twig sous `@PhilNewsletter/pages/`, qui étendent `@PhilNewsletter/pages/layout.html.twig` ;
remplacez cette mise en page dans `templates/bundles/PhilNewsletterBundle/pages/layout.html.twig` pour porter celle du
site. Leurs textes sont dans le domaine de traduction `phil_newsletter`, en anglais et en français. Un lien qui n'est
pas celui de l'infolettre, ou qui a expiré, reçoit un `404`. Les pages ne sont jamais mises en cache, jamais indexées et
n'envoient aucun référent.

## La preuve du consentement

La LCAP (art. 13) met la preuve du consentement à la charge de l'expéditeur. Chaque changement en laisse une ligne, que
rien ne modifie ensuite, dans la table `phil_newsletter_consent` :

| Élément | Ce qui est gardé |
|---|---|
| Quoi | `requested` quand une double confirmation attend, `given` ou `withdrawn` |
| Liste | Son nom à ce moment, depuis la version 0.11 |
| Provenance | `form`, `confirmation`, `preferences`, `unsubscribe`, `automation`, `application`, `erasure`, `expiry` pour une demande que personne n'a confirmée, `renewal` quand un abonné inactif reste, ou `inactivity` quand il n'a pas répondu |
| Texte | Ce que la page montrait, dans la langue du visiteur, avec l'identité de l'expéditeur |
| Motif | Pourquoi le consentement est tacite, quand aucun texte n'a été montré |
| Version | Le `consent.form_version` du moment |
| Date | L'instant du changement |

Chaque page renvoie l'empreinte du texte qu'elle a montré, dans le champ caché `consent`. Quand une liste a été
renommée, ou que l'expéditeur, la langue ou la version du formulaire a changé, pendant que la page était ouverte, elle
répond `422`, ne garde rien et montre le nouveau texte. **Un gabarit du site doit garder ce champ**, `fingerprint` dans
son contexte : sans lui, l'inscription est refusée, comme l'ajout d'une liste depuis les préférences. Quitter une liste
n'en dépend jamais. Une page de confirmation sans lui confirme encore, avec son titre pour seul texte de la preuve.

L'adresse y est gardée comme une empreinte à clé, jamais en clair : on retrouve l'historique d'une adresse que l'on
connaît, pas les adresses.

```php
use Phil\NewsletterBundle\Application\Consents;

foreach ($consents->history($site, 'ada@example.com') as $record) {
    $record->act;                       // ConsentAct::Given
    $record->evidence->source;          // ConsentSource::Form
    $record->evidence->wording;         // "By subscribing, you agree…"
    $record->evidence->formVersion;     // 2026-12
    $record->evidence->implied;         // ImpliedConsent, or null
    $record->at;
    $record->listName;                  // the name of the list at that time, or null
}
```

Une application qui abonne depuis son propre formulaire dit ce que la personne a accepté :

```php
use Phil\NewsletterBundle\Domain\Enum\ConsentSource;
use Phil\NewsletterBundle\Domain\ValueObject\ConsentEvidence;

$subscriptions->subscribe($list, $email, new ConsentEvidence(ConsentSource::Application, $textShown, 'signup-3'));
```

Une personne à qui aucun texte n'a été montré peut avoir consenti tacitement. L'application nomme alors le motif, l'un de
ceux de la LCAP (par. 10(9)) :

```php
use Phil\NewsletterBundle\Domain\Enum\ImpliedConsent;

$subscriptions->subscribe($list, $email, new ConsentEvidence(ConsentSource::Application, implied: ImpliedConsent::BusinessRelationship));
```

| `ImpliedConsent` | Quand |
|---|---|
| `BusinessRelationship` | Un achat ou un contrat depuis deux ans au plus, une demande de renseignements depuis six mois au plus |
| `NonBusinessRelationship` | Un don, du bénévolat ou une adhésion depuis deux ans au plus |
| `PublishedAddress` | La personne a publié l'adresse bien en vue, sans refuser les messages, et ceux-ci concernent ses fonctions |
| `DisclosedAddress` | La personne a donné l'adresse à l'expéditeur, sans refuser les messages, et ceux-ci concernent ses fonctions |

Sans texte ni motif, `subscribe()` et `join()` lèvent `InvalidNewsletterValue` et ne gardent rien. Les deux ensemble sont
refusés aussi. Seule une automatisation, dont la source est `ConsentSource::Automation`, inscrit à une liste avec sa
seule provenance.

**Un consentement tacite expire** : deux ans après l'achat, le don ou la fin de l'adhésion, six mois après la demande de
renseignements. Le bundle ne connaît pas ces dates et ne retire rien de lui-même : l'application appelle `leave()` à
temps, ou demande avant un consentement exprès.

La preuve survit à l'effacement de l'abonné, qui y ajoute un retrait, le temps que dure le recours. La commande
`phil:newsletter:purge-consents`, à planifier chaque jour, supprime les historiques dont le consentement est retiré
depuis plus de `consent.proof_years` années ; celui d'un consentement en vigueur reste. Un nouveau `secret` ne
retrouve les historiques d'avant que par `previous_secrets` : voir
[Changer le secret](configuration.md#changer-le-secret).

## La désinscription en un clic

Chaque message d'une campagne porte `List-Unsubscribe` et `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, comme le
demande la RFC 8058 : le bouton de désinscription d'un client de courriel envoie un `POST` avec
`List-Unsubscribe=One-Click` au lien signé, qui retire l'abonné de la liste du message et répond `200` avec un corps
vide. Le lien n'expire pas. Un abonné sans aucune liste est désinscrit.

## Les raisons de partir

Un abonné qui part peut dire pourquoi : trop de messages, sans intérêt, jamais inscrit, une autre raison. La raison est
comptée par site, liste et jour, sans rien qui nomme la personne qui l'a donnée.

```php
$engagement->unsubscribeReasons($site, new DateTimeImmutable('-30 days'));   // ['too_frequent' => 12, ...]
```

## Les sites

Un site autonome a un seul site, `default`, ou celui que nomme `site`. Une application qui en sert plusieurs remplace le
service `CurrentSite` par un service qui lit le site de la requête ; les listes, les abonnés et les campagnes sont alors
séparés par site, et un gabarit sans site est partagé par tous. La même adresse sur deux sites fait deux abonnés.

Chaque site a besoin de son adresse de base, `sites.<key>.base_url`, `default` compris : les liens de ses messages
portent des jetons signés, et un worker n'a aucune requête d'où tirer un hôte. Plutôt que d'écrire l'hôte du routeur,
qui peut être celui d'un autre site, le bundle lance `SiteWithoutBaseUrl`, qui nomme l'option à régler, quand l'adresse
manque ou est vide :

| Quand | Ce qui est refusé |
|---|---|
| Une liste est enregistrée par le `MailingListRepository` du bundle | La liste |
| Une personne s'inscrit à une liste enregistrée auparavant | L'inscription ; rien n'en est gardé |
| Une campagne est envoyée ou planifiée | La campagne, qui reste telle quelle |
| L'heure d'une campagne planifiée auparavant arrive | Elle reste planifiée, avec une erreur au journal chaque minute ; les autres démarrent |
| Un worker traite un message mis en file auparavant | Le message, que Messenger ne retente pas ; son envoi reste en file |

Une fois l'adresse réglée, redémarrez les workers. Les messages refusés sont dans le transport d'échec de Messenger,
quand l'application en a un : `messenger:failed:retry` les envoie. Sans lui, mettez en pause puis reprenez l'exécution
d'envoi de la campagne, qui remet en file ce qu'elle garde encore.
