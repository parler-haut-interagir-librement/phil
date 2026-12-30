<!-- phil-dev source-sha256=5c317b62f1bd9e8506431386f04d344e72bed4f568ab388d0c115ef3eb4e3858 -->
# Recevoir du courrier

## Le port

Chaque entrée passe par `InboundMailReceiver` :

| Méthode | Ce qu'elle fait |
|---|---|
| `receive($raw, $recipients)` | Garde le message et le traite aussitôt ; rend un `Receipt` |
| `keep($raw, $recipients)` | Garde le message pour un `process()` plus tard ; rend sa clé et s'il est neuf (`Kept`) |
| `process($key)` | Lit, achemine, trie et remet à son traitement le message gardé sous la clé ; rend un `Receipt` |

`$recipients` sont les destinataires d'enveloppe que l'entrée connaît — ceux à qui le serveur de courrier a livré.
Quand une entrée n'en donne aucun, les destinataires du message (`To` et `Cc`) en tiennent lieu. Un message plus gros
que `max_bytes`, ou un destinataire qui n'est pas une adresse, est refusé par `InvalidStoredMessage`.

Un `Receipt` dit ce qu'est devenu le message (`Outcome`), sa clé, le nom de sa route et les raisons (`Reason`) :

| Issue | Quand |
|---|---|
| `Delivered` | Remis au traitement de sa route |
| `Held` | Remis au traitement de sa route marqué retenu, avec les raisons |
| `Rejected` | Refusé : le traitement ne le voit jamais |
| `Ignored` | Envoyé par un programme, ou déjà incinéré |
| `Unrouted` | Aucune route ne prend l'un de ses destinataires |
| `Duplicate` | Un message de même clé a déjà été reçu |

## Le tube d'un serveur de courrier

`phil:inbound-mail:receive` lit un message sur son entrée standard, au plus `max_bytes` plus un octet, avec ses
destinataires d'enveloppe en options `--recipient`, et répond au serveur de courrier dans les codes de `sysexits.h` :

| Code | Quand |
|---|---|
| 0 | Le message est gardé et trié, rejet compris, pour qu'aucun retour ne parte vers un expéditeur contrefait |
| 65 | Le message est trop gros, ou un destinataire n'est pas une adresse |
| 67 | Aucune route ne prend le message : le serveur de courrier le renvoie comme utilisateur inconnu |
| 75 | Le magasin ou le traitement a échoué : le serveur de courrier réessaie plus tard |

## Un relais qui poste

`RawMimeRequestParser` reçoit les messages qu'un relais poste à la route du composant Webhook de Symfony :

```http
POST /webhook/phil_inbound_mail
Content-Type: message/rfc822
Phil-Inbound-Recipients: support@example.org, sales@example.org
Phil-Inbound-Signature: t=1764842400,v1=5f2c…

From: Ada <ada@example.net>
…
```

La signature est le HMAC-SHA256, en hexadécimal minuscule, de l'heure, de l'en-tête des destinataires tel qu'envoyé et
du corps, joints par des sauts de ligne, sous une clé tirée du secret du webhook par HKDF-SHA256 sur 32 octets avec
l'étiquette `phil_inbound_mail.webhook` :

```php
$key = hash_hkdf('sha256', $secret, 32, 'phil_inbound_mail.webhook');
$signature = 't='.$time.',v1='.hash_hmac('sha256', $time."\n".$recipients."\n".$body, $key);
```

Le secret compte au moins 32 octets. Une signature plus vieille ou plus récente que `webhook.tolerance` secondes, un
corps qui n'est pas un `message/rfc822`, un corps plus gros que `max_bytes` (lu jusqu'à un octet au-delà, quoi que dise
`Content-Length`) et un destinataire qui n'est pas une adresse sont refusés, par 401, 415, 413 et 400.

L'analyseur garde le message avant de répondre 202, et l'événement distant qu'il donne ne porte que la clé, pour que le
bus de messages ne tienne jamais une adresse ni une ligne du message. `InboundMailConsumer` le traite par sa clé, dans
la requête ou dans un worker, selon l'acheminement que l'application donne aux messages du composant Webhook. Un
message déjà gardé donne l'événement `duplicate`, que le consommateur ignore.

## Les webhooks des fournisseurs

Les analyseurs de trois fournisseurs gardent le message brut de la même façon, et donnent les mêmes événements distants
à `InboundMailConsumer`. Chacun a son propre nom de webhook, et le secret du webhook dit ce qu'il vérifie :

| Webhook | Analyseur | Secret | Ce qui est posté |
|---|---|---|---|
| `phil_inbound_mail_postmark` | `PostmarkRequestParser` | `utilisateur:mot de passe` de l'authentification de base de l'URL, d'au moins 32 octets | Le JSON de Postmark, avec *Include raw email content* activé : `RawEmail` et `OriginalRecipient` |
| `phil_inbound_mail_mailgun_mime` | `MailgunRequestParser` | La clé de signature des webhooks HTTP de Mailgun | Le `forward()` d'une route vers une URL qui finit par `mime` : `body-mime` et `recipient`, signés par `timestamp`, `token` et `signature` |
| `phil_inbound_mail_ses` | `SesRequestParser` | Les ARN des sujets SNS permis, séparés par des virgules | Les notifications SNS de l'*action SNS* de SES, en Base64 ou en UTF-8 |

Les identifiants de Postmark sont comparés en temps constant. La signature de Mailgun est le HMAC-SHA256 de l'horodatage
et du jeton, et un horodatage hors de `webhook.tolerance` est refusé. Les messages de SNS sont signés avec la clé RSA
d'un certificat tiré de `sns.<région>.amazonaws.com` par HTTPS et gardé pour la vie de l'analyseur, les versions 1
(SHA1) et 2 (SHA256) toutes deux vérifiées ; un sujet absent du secret est refusé avant tout téléchargement. La
confirmation d'abonnement d'un sujet permis est confirmée en tirant son `SubscribeURL`, et une notification autre que
`Received` est laissée de côté. Un message que SES a rangé dans S3, de plus de 150 Ko, arrive sans contenu et est refusé
avec 422 : son action écrit dans S3, que l'application lit.

## Une boîte IMAP

Avec `imap`, `phil:inbound-mail:fetch` lit les messages non lus d'un dossier sur TLS implicite, le certificat du
serveur vérifié, sans l'extension IMAP de PHP, jusqu'à `imap.limit` à la fois. Chaque message est gardé, puis marqué lu
— ou supprimé avec `imap.delete` —, puis traité : un message que le magasin refuse est marqué aussi, pour qu'il ne
revienne pas à chaque lecture ; un traitement qui échoue laisse le message gardé et non traité, et la commande échoue.
Lancez-la selon un horaire, chaque minute par exemple, avec le Scheduler de Symfony ou cron.

## Traité ou non

Le magasin note un message traité dès que son issue est connue. Un message qui revient — relevé, passé au tube ou posté
de nouveau — est traité de nouveau s'il ne l'a jamais été, comme après l'échec d'un traitement ; un message traité est
en double. `phil:inbound-mail:replay` traite de nouveau des messages : ceux des clés qu'on lui donne, ou avec
`--unprocessed` ceux reçus il y a plus de `--older-than` (`PT15M`) et jamais traités, au plus `--limit` (100, jusqu'à
1 000).

## La clé et le magasin

La clé d'un message est le SHA-256 de son `Message-ID` et de ses destinataires, pour qu'un message relevé deux fois, ou
posté de nouveau par un relais qui réessaie, soit le même message ; un message sans `Message-ID` prend la clé de ses
octets. Le magasin garde un message par clé : le premier l'emporte.

`FilesystemRawMessageStore` écrit un fichier par clé, dans un sous-répertoire de ses deux premiers caractères, lisible
par son seul propriétaire, sa date de modification étant le moment où le message est arrivé. Le fichier est écrit à côté
de sa place puis lié à elle, pour que deux workers gardent un message une fois et que rien ne lise un fichier à moitié
écrit. Scellé par le composant KeyManagement, le fichier contient une clé de données neuve enveloppée par la clé
maîtresse, et ne s'ouvre que sous sa propre clé : un fichier copié sous une autre clé ne s'ouvre pas.

`phil:inbound-mail:incinerate` retire les messages reçus depuis plus longtemps que `store.retention`. Un message
incinéré avant d'avoir été traité est ignoré avec la raison `Incinerated`.

## Les routes

Une route prend les messages d'une adresse et de chacune de ses sous-adresses — `support@example.org` prend
`support+orders@example.org`, la sous-adresse `orders` étant remise au traitement —, ou de chaque adresse d'un domaine
(`*@example.org`). Les adresses se comparent en minuscules. Les routes sont essayées dans leur ordre et la première qui
prend l'un des destinataires l'emporte.

## Le tri

Les vérifications se font dans cet ordre :

1. Un message dont `Auto-Submitted` n'est pas `no` est ignoré : répondre à un programme peut lancer une boucle.
2. Un message qu'aucune route ne prend est sans route.
3. Les `Authentication-Results` des serveurs de confiance donnent un verdict pour le domaine de l'auteur, le domaine de
   la seule adresse `From` du message :
   - **fail** quand DMARC a échoué — le message est rejeté ;
   - **pass** quand DMARC a réussi pour le domaine de l'auteur, ou que DKIM ou SPF a réussi pour le domaine de l'auteur
     ou un parent ;
   - **none** sinon, ou quand le message n'a pas de `From` ou en a plusieurs — le message est retenu, ou rejeté quand
     `unauthenticated` vaut `reject`.
4. Un auteur authentifié que l'annuaire des expéditeurs ne connaît pas est retenu, rejeté ou accepté, selon
   `unknown_sender`.
5. Un destinataire qui porte un jeton de réponse à la signature fausse retient le message.
6. Un message coupé par une limite du lecteur est retenu, `truncated`, comme celui qu'un autre logiciel pourrait lire
   autrement, par exemple une multipartie à deux frontières : une pièce jointe pourrait s'y cacher. Un message dont les
   parties s'imbriquent plus profondément que `max_depth` l'est aussi, `too_deeply_nested`, pour qu'un modérateur
   distingue une poupée russe d'un gros message.
7. Chaque pièce jointe est analysée, celles d'un message transféré (`message/rfc822`) aussi : une pièce infectée
   rejette le message, une pièce qui n'a pas pu être analysée le retient.

Un message rejeté s'arrête là ; ses pièces jointes ne sont pas analysées. Tout autre message atteint son traitement,
retenu quand une vérification a échoué, avec chaque raison une fois dans l'ordre trouvé.

Sans la liste des suffixes publics, un domaine ne s'aligne sur celui de l'auteur que s'il est le même ou un parent : un
parent contrôle ses sous-domaines, jamais l'inverse, si bien qu'`example.org` répond pour `news.example.org`, tandis que
ni un enfant ni un frère — deux sites d'un même hébergeur — ne répond pour un autre. Avec `public_suffix_list`, deux
domaines s'alignent quand leurs domaines organisationnels sont les mêmes, comme le dit l'alignement souple de DMARC
(RFC 7489) : `mail.example.co.uk` et `news.example.co.uk` appartiennent tous deux à `example.co.uk`, tandis que deux
sites sous un suffixe public comme `github.io` restent distincts. Les domaines internationalisés sont comparés sous leur
forme ASCII. Un résultat DMARC du serveur de confiance est lu d'abord.

## Les adresses de réponse

Avec `reply_secret`, `ReplyAddresses` écrit et lit des adresses qui portent un fil :

```php
$replyTo = $replyAddresses->for('support@example.org', 'ticket-42');
// support+r-ticket-42-3f1c0a9b7d2e5f60@example.org
```

La signature est un HMAC-SHA256 de l'adresse de base et du fil, coupé à 64 bits, sous une clé tirée du secret. Un fil
compte de 1 à 36 lettres minuscules, chiffres et traits d'union — un UUID y tient —, et tout est en minuscules, puisque
des serveurs en chemin peuvent abaisser la partie locale. Une partie locale plus longue que les 64 caractères que
permet SMTP est refusée. Une réponse à une telle adresse donne au traitement `$message->thread` ; une adresse
contrefaite est retenue.

## Le message que reçoit un traitement

Un traitement implémente `InboundMailHandlerInterface` et reçoit une `Delivery` : le message, la route qu'il a prise
(`route`, avec le destinataire et sa sous-adresse), s'il est retenu (`held`), et les raisons (`reasons`). Le
`InboundMessage` :

| Propriété | Ce qu'elle contient |
|---|---|
| `key`, `receivedAt` | La clé du message et son moment d'arrivée |
| `recipients` | Les destinataires d'enveloppe, ou ceux du message |
| `from` | La première boîte de `From`, telle qu'écrite |
| `subject` | L'objet décodé |
| `messageId`, `inReplyTo`, `references` | Les identifiants, sans chevrons ; les 100 dernières références |
| `thread` | Le fil d'une adresse de réponse signée |
| `text`, `html` | Le texte et le HTML du message, ni exécutés ni nettoyés |
| `reply` | Le texte sans le message cité ni la signature |
| `attachments` | Chaque pièce jointe avec son analyse et sa décision ; `keptAttachments()` liste celles que garde la politique d'analyse |
| `attachments[].provenance` | Les messages transférés par lesquels une pièce jointe est passée, du plus extérieur au plus intérieur : auteur, objet, `Message-ID` et date tels qu'écrits |
| `authentication`, `verdict` | Les résultats de confiance et leur verdict |
| `part` | Le message lu par phil/mime-reader |

`threadSubject()` donne l'objet sans ses préfixes de réponse et de transfert (`Re:`, `Fwd:`, `TR :`, `RÉF :`, `AW:`,
`SV:`, `Re[2]:` et d'autres, répétés), ses espaces réduites, en minuscules : deux messages d'un même fil le partagent
probablement. `ThreadSubject::same()` compare ainsi deux objets ; un objet vide n'en égale aucun.

La réponse est coupée au premier en-tête de citation (`On … wrote:`, `Le … a écrit :`, sur une ligne ou deux),
séparateur de transfert ou de message d'origine, bloc d'en-têtes d'Outlook (`From:` puis `Sent:`, `De :` puis `Envoyé
:`), ligne de soulignés, délimiteur de signature (deux traits d'union et une espace) ou bloc de lignes citées qui va
jusqu'à la fin. Un en-tête de citation ne coupe pas quand le message qu'il annonce est cité avec `>` et que du texte suit
une ligne citée, avant toute autre de ces marques : la réponse est écrite entre les citations, et elle les garde. Quand
la coupe ne laisse rien, comme dans une réponse écrite sous la citation, tout le texte est la réponse.

Un message peut être remis deux fois — un worker arrêté, une livraison réessayée — : un traitement crée son contenu une
fois par clé. Une exception qu'il lève passe et laisse le message dans le magasin ; le tube répond 75 et le serveur de
courrier réessaie. Gardez la clé et le contenu dans une seule transaction, les deux ou aucun, sinon un échec entre les
deux range le message deux fois ou jamais ; `HelpdeskReplies` le fait.

## Les réponses à une demande du service d'assistance

Avec phil/helpdesk-bundle et `helpdesk`, `HelpdeskReplies` est un traitement prêt à l'emploi : une route le nomme.

```yaml
phil_inbound_mail:
    helpdesk:
        requesters: App\Mail\Requesters # a RequesterDirectoryInterface: an address to a participant
    routes:
        - { name: support, address: 'support@example.org', handler: Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies }
```

Il laisse à la modération un message retenu, un message d'un auteur que l'annuaire ne connaît pas et un message sans
texte. Un message dont le service d'assistance a noté le `Message-ID`, ou la clé quand il n'a pas de `Message-ID` que le
service puisse noter, est déjà rangé. Sinon, il cherche la demande, dans
l'ordre :

1. le fil d'une adresse de réponse signée, l'identifiant de la demande ;
2. `In-Reply-To`, puis la dernière des `References`, parmi les `Message-ID` que le service d'assistance a notés avec
   `noteMail()` ;
3. l'objet : la dernière demande du demandeur changée dans `helpdesk.subject_window` et non fermée, dont l'objet est
   celui du courriel une fois leurs préfixes retirés. C'est une correspondance probable : `RequestFoundBySubject` est
   diffusé, avec la clé et la conversation de la demande, pour qu'un agent vérifie.

La réponse — ou tout le texte, quand la réponse est vide — devient la réponse du demandeur, et le `Message-ID`, ou
la clé, est noté.
Un courriel qui ne trouve aucune demande en ouvre une dans `helpdesk.queue`, sous son objet. Le service d'assistance
vérifie que la demande est celle du demandeur : une réponse qui nomme la demande de quelqu'un d'autre, ou une demande
fermée, ouvre sa propre demande.

## Les événements

`InboundMailScreened` est diffusé pour chaque message traité ou trouvé en double, avec sa clé, son issue, sa route et
ses raisons : aucune adresse et aucun contenu. Un écouteur qui a besoin du message le lit dans le magasin par sa clé.
