<!-- phil-dev source-sha256=a3213eaa9f9d46229f1640f4b72b37a58f7b2f06a9b677a49db23f834248ac91 -->
# Rebonds

Les règles de rebond décident ce qu'un rebond ou une plainte fait à son adresse, quelle que soit son arrivée :
un événement du webhook d'un fournisseur de courriel, un message brut que le serveur de courriel envoie à une commande,
ou un message de la boîte des rebonds. Chaque entrée transforme ce qu'elle reçoit en avis — un par adresse —, et
`BounceRules` décide chacun.

## Les règles

| Avis | Décision |
|---|---|
| Un rebond définitif : la boîte n'existe pas, ou un échec d'un type inconnu | `Suspend` |
| Un rebond temporaire — une boîte pleine, un message refusé pour son contenu ou la réputation de l'expéditeur — sous le seuil dans la fenêtre | `Count` |
| Le rebond temporaire qui atteint le seuil dans la fenêtre | `Suspend` |
| Une plainte ou une demande de départ, d'un expéditeur authentifié | `Unsubscribe` |
| Une plainte ou une demande de départ dont aucun authentificateur ne répond | `Review` |
| Un rapport non compris, ou qui ne nomme ni adresse ni destinataire | `Review` |
| Le même avis reçu de nouveau dans la fenêtre | `Duplicate`, et rien d'autre |

La fenêtre glisse : avec un seuil de 3 et une fenêtre de `P30D`, le troisième rebond temporaire en trente jours
suspend l'adresse. Une suspension ou un désabonnement oublie les rebonds temporaires comptés ; une révision les garde.

Un avis est désigné par son rapport, son genre et son adresse : le même rapport reçu de nouveau — un fournisseur qui réessaie son
webhook, un message envoyé deux fois à la commande — est un `Duplicate`. Un rapport est désigné par l'identifiant
d'événement du fournisseur, ou par l'empreinte du message brut. Beaucoup de fournisseurs désignent le message, et non
l'événement : un échec définitif après un retard est d'un autre genre, et est décidé lui aussi.

Une plainte ne désabonne que si l'expéditeur est authentifié, parce que n'importe qui peut écrire un rapport d'abus
dans la boîte des rebonds. Un rapport d'abus est authentifié quand l'authentificateur configuré en répond — par défaut
`AuthenticationResults` de `phil/bounce-parser`, qui lit le résultat DKIM que votre propre serveur de courriel a
consigné. Un événement du webhook d'un fournisseur est authentifié : le composant Webhook a vérifié la signature du
fournisseur avant que le bundle ne le voie.

## L'événement

Chaque décision, sauf `Duplicate`, est répartie comme un événement `BounceDecided`. Une infolettre, une liste de
contacts ou l'application l'écoute et applique la décision à ses propres enregistrements :

```php
use Phil\EmailAddressBundle\Domain\BounceDecision;
use Phil\EmailAddressBundle\Domain\Event\BounceDecided;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class ApplyBounceDecisions
{
    public function __construct(
        private Subscribers $subscribers,
    ) {
    }

    public function __invoke(BounceDecided $event): void
    {
        $subscriber = null !== $event->notice->recipientId
            ? $this->subscribers->get($event->notice->recipientId)
            : $this->subscribers->byFingerprint($event->notice->fingerprint);

        match ($event->decision) {
            BounceDecision::Suspend => $subscriber?->suspend(),
            BounceDecision::Unsubscribe => $subscriber?->unsubscribe(),
            BounceDecision::Review => $this->subscribers->flagForReview($subscriber),
            default => null,
        };
    }
}
```

L'événement porte l'avis : son genre, sa source, l'adresse telle que le rapport la donne, l'empreinte de sa forme
normalisée, l'identifiant du destinataire quand l'application l'a signé, et les rebonds temporaires comptés. Il reste
dans le processus.

Une décision est annoncée au moins une fois. Quand un écouteur lève une exception, l'avis n'est plus tenu pour décidé :
le même rapport reçu de nouveau — le fournisseur réessaie son webhook, la relève suivante relit le message — est décidé
et annoncé de nouveau, à tous les écouteurs, y compris ceux qui avaient réussi. Rendez vos écouteurs idempotents :
`$event->notice->key()` désigne l'avis. Un processus tué entre la revendication d'un avis et son annonce perd encore cet
avis, que les règles prennent alors pour un `Duplicate` jusqu'à la fin de la fenêtre.

## Le message

Avec `bounces.message_bus`, chaque décision est aussi transmise sous forme de `BounceDecidedMessage`, pour un handler
dans un worker. Le message porte des identifiants seulement — la décision, le genre, l'empreinte, l'identifiant du
destinataire et la clé de l'avis —, jamais l'adresse. Le handler retrouve l'adresse par son empreinte,
`EmailAddresses::fingerprint()` des adresses qu'il garde, ou par l'identifiant du destinataire.

```yaml
framework:
    messenger:
        routing:
            Phil\EmailAddressBundle\Application\Message\BounceDecidedMessage: async
```

## Le webhook d'un fournisseur

Le composant Webhook de Symfony reçoit la requête du fournisseur, vérifie sa signature et l'analyse par le pont Mailer
du fournisseur en un `MailerDeliveryEvent` ou un `MailerEngagementEvent`. Nommez le webhook dans
`bounces.remote_event_consumers` et le `MailerEventConsumer` du bundle consomme ses événements :

```yaml
framework:
    webhook:
        routing:
            mailer_provider:
                service: 'mailer.webhook.request_parser.<provider>'
                secret: '%env(MAILER_WEBHOOK_SECRET)%'

phil_email_address:
    bounces:
        remote_event_consumers: [mailer_provider]
        recipient_metadata: recipient
```

| Événement | Avis |
|---|---|
| `bounce`, `dropped` | selon le type que donne le fournisseur, ci-dessous |
| `deferred` | temporaire |
| `spam` | plainte, authentifiée |
| `unsubscribe` | demande de départ, authentifiée |
| `received`, `delivered`, `open`, `click` | aucun |

Symfony fait un même événement d'une boîte qui n'existe pas et d'un message refusé pour son contenu. Le type est lu dans
la charge du fournisseur, par `ProviderBounce` de `phil/bounce-parser` : ce qui peut passer est un rebond temporaire, un
échec définitif ou **d'un type inconnu** est un rebond définitif, et une réponse automatique ne donne aucun avis. Quel
que soit le nom que lui donne le fournisseur, un état 4.x.x ou 5.7.x peut passer. Une personne que le fournisseur tient
pour désabonnée — le code 606 de Mailgun — donne une demande de départ, et son adresse n'est pas suspendue.

| Pont | Passager | Définitif | Autre |
|---|---|---|---|
| Postmark | `Transient`, `SoftBounce`, `DnsError`, `Blocked`, `SpamNotification`, `VirusNotification`, `DMARCPolicy`, `SMTPApiError`, `TemplateRenderingFailed` | `HardBounce`, `BadEmailAddress`, `ManuallyDeactivated`, `Unknown`, `Unconfirmed` | `Unsubscribe` : désabonnement ; `AutoResponder`, `AddressChange`, `ChallengeVerification`, `Subscribe`, `OpenRelayTest`, `InboundError` : rien |
| Mailgun | code 625 (liste de mauvaise qualité) ; `rejected` | les autres codes, et 605 (déjà rebondie) | 606 : désabonnement ; 607 : plainte |
| SendGrid | type `blocked` ; classé `Technical`, `Content`, `Reputation`, `Frequency/Volume`, `Mailbox Unavailable` ; abandonné pour son en-tête, son gabarit, son domaine ou `Expired` | `Invalid Address`, `Unclassified` ; abandonné pour `Bounced Address` ou `Invalid` | `Unsubscribed Address`, `Group Unsubscribe` : désabonnement ; `Spam Reporting Address` : plainte |
| Brevo | `soft_bounce`, `blocked`, `error` | `hard_bounce`, `invalid_email` | `blocked` pour une personne désabonnée : désabonnement |
| Mailjet | `hard_bounce` faux ; `content`, `spam`, `policy issue`, `system` ; `quota exceeded`, `greylisted`, `relay/access denied`, `duplicate in campaign` | les autres erreurs avec `hard_bounce` vrai ; `preblocked`, `blacklisted` | `spam reporter` : plainte |
| Resend | `Transient` ; une boîte pleine, un message trop gros, un contenu refusé ; `email.failed` pour le quota, la clé ou le domaine du compte | `Permanent`, `Undetermined`, `email.suppressed`, un autre `email.failed` | |
| Mailchimp | `soft_bounce` | `hard_bounce`, `reject` | |
| MailerSend | `activity.soft_bounced`, `activity.deferred` | `activity.hard_bounced` ; `activity.suppressed` pour une adresse qui a rebondi, bloquée ou retenue, ou pour une raison inconnue | `activity.suppressed` pour un destinataire désabonné : désabonnement ; pour un plaignant : plainte |
| AhaSend | | `message.bounced`, `message.failed`, `message.suppressed` | |
| Azure | `Quarantined`, `FilteredSpam` | `Bounced`, `Suppressed`, `Failed` | |
| Mailomat | `not_accepted` quand le compte n'a plus de courriels à envoyer | `failure_perm`, un autre `not_accepted` | |
| Mailtrap | `soft bounce`, `suspension` (le compte a atteint sa limite) ; catégorie `spam` ou `greylisting` | `bounce`, `reject` | `reject` pour un désabonnement : désabonnement ; pour du pourriel : plainte |
| Scaleway | | `email_mailbox_not_found`, `email_dropped`, `email_blocklisted` | |
| Sweego | `soft-bounce`, `soft_bounce` | `hard_bounce` | |
| TurboSMTP | | `bounced`, `dropped` | `dropped` pour un destinataire désabonné : désabonnement ; pour un destinataire qui s'est plaint : plainte |

Un pont que Symfony livre sans convertisseur d'événements, ou un pont propre à l'application, donne des types inconnus :
ses événements `bounce` et `dropped` sont définitifs, sauf si leur raison contient un état qui peut passer.

Avec `recipient_metadata`, l'identifiant du destinataire est lu dans les métadonnées que l'application a posées sur le
message.

## Un message brut

Le serveur de courriel envoie chaque message de l'adresse des rebonds à la commande, qui lit l'entrée standard — ou un
fichier —, l'analyse avec `phil/bounce-parser` et affiche une décision par ligne, jamais une adresse :

```text
# /etc/postfix/master.cf
bounces  unix  -  n  n  -  -  pipe
  user=app argv=/srv/app/bin/console phil:email-address:read-bounce
```

```sh
bin/console phil:email-address:read-bounce var/bounces/2026-11-20.eml
```

La commande lit au plus un octet au-delà de la limite de l'analyseur, qui lit alors ce qu'il peut. Elle se termine par
un succès pour tout message que l'analyseur a lu, afin que le serveur de courriel ne renvoie pas le rebond du rebond ;
elle échoue seulement quand le fichier ne peut pas être lu.

## La boîte des rebonds

`BounceMailbox` est le port de la boîte où reviennent les rebonds : un adaptateur va chercher les messages pas encore
traités et acquitte chacun une fois ses avis décidés. Un message dont la décision lève une exception n'est pas acquitté
et est relu par la relève suivante.

```sh
bin/console phil:email-address:poll-mailbox --limit=100
```

Le bundle fournit `MaildirBounceMailbox`, pour un serveur de courriel qui livre l'adresse des rebonds dans un Maildir :
il lit `new/`, le plus ancien d'abord, et déplace un message acquitté dans `cur/` avec l'indicateur « vu ».

```yaml
phil_email_address:
    bounces:
        maildir: '/var/mail/bounces'
```

Le bundle ne lit lui-même aucune boîte IMAP. Une boîte gardée sur un autre serveur parvient au Maildir par les outils
qui récupèrent déjà le courrier : fetchmail ou getmail l'interroge en IMAP et dépose chaque message dans le Maildir, et
un serveur Postfix lui livre l'adresse de retour par sa livraison locale (`home_mailbox = Maildir/`). Le port
`BounceMailbox` est la place d'un adaptateur IMAP dans un paquet distinct : il se brancherait par `bounces.mailbox`,
sans changer les commandes ni les règles.

## Le chemin de retour

Avec `bounces.verp`, le bundle lit l'étiquette du chemin de retour avec lequel chaque message a été envoyé,
`bounces+TAG@example.net`. Une étiquette signée avec la clé — `Verp::encodeSigned()` de `phil/bounce-parser` — désigne
le destinataire : l'avis porte son identifiant, et les règles comptent les rebonds temporaires du destinataire même
quand le rapport ne nomme aucune adresse. Une étiquette qui n'est pas signée avec la clé est ignorée.
