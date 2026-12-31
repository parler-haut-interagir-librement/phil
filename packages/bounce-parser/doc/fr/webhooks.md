<!-- phil-dev source-sha256=53993f002e0a2b984d0d1b55d4e1a03c97c02094152d26d6e1c63bfa9e3a1399 -->
# Webhooks

Un fournisseur de courriel envoie ses échecs à un webhook. L'événement qu'en font les ponts Mailer de Symfony dit que
le message a rebondi ou a été abandonné, pas si l'adresse est mauvaise : cela reste dans la charge, dans les mots de
chaque fournisseur. `Webhook\ProviderBounce` les lit.

```php
use Phil\BounceParser\Webhook\ProviderBounce;
use Phil\BounceParser\Webhook\ProviderVerdict;

// $event est un Symfony\Component\RemoteEvent\Event\Mailer\MailerDeliveryEvent, rebondi ou abandonné
$verdict = ProviderBounce::of($event->getPayload(), $event->getReason());

if (ProviderVerdict::Permanent === $verdict) {
    // ne plus écrire à l'adresse
}
```

Appelez-le seulement pour un message rebondi ou abandonné : un report, une plainte ou un désabonnement a son propre
événement.

| `ProviderVerdict` | Sens |
|---|---|
| `Permanent` | L'adresse n'acceptera jamais le message, ou le fournisseur ne dit pas pourquoi il a échoué |
| `Passing` | Un échec qui peut passer, ou qui concerne le message, son expéditeur ou le compte |
| `Automatic` | Aucun échec : une réponse automatique, une demande d'abonnement, un essai |
| `Complaint` | Non envoyé : le destinataire a signalé un message précédent comme indésirable |
| `Unsubscribe` | Non envoyé : le destinataire s'est désabonné ; l'adresse elle-même fonctionne |

Un échec définitif peut aussi dater du passé : certains fournisseurs tiennent leur propre liste d'adresses qui ont
rebondi, et ne leur écrivent plus. `ProviderBounce::wasSuppressed($event->getPayload())` est alors vrai : le message
n'est jamais parti ; il faut donc retirer l'adresse de la liste du fournisseur, pas seulement de la vôtre, avant de lui
écrire de nouveau. Postmark (`ManuallyDeactivated`), Mailgun (605), SendGrid (`Bounced Address`), Mailjet
(`preblocked`, `blacklisted`), Mailtrap, Azure, Resend, MailerSend, AhaSend et Scaleway (`email_blocklisted`) le disent ; pour les
autres, c'est faux.

## Ce que dit chaque fournisseur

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

Un échec définitif est relu : quand son code d'état est celui d'un échec passager, `4.x.x`, ou
[concerne le message](status-codes.md) — un refus par politique, `5.7.x`, ou une boîte pleine, `5.2.2` —, il peut
passer. Sans code détaillé, le code de réponse simple décide, `4xx` contre `5xx`. Une charge qu'aucun fournisseur du
tableau n'envoie est définitive, sauf avec un tel code.
