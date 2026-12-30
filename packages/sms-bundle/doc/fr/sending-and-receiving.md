<!-- phil-dev source-sha256=e7c53e027ec7787e8a9bb8c14aa7a7010ba067ebe14c74b9fdcf8b8fbee081db -->
# Envoyer et recevoir

## Segments

`Segments::count()` — et `SmsSender::preview()`, qui l'appelle — compte un texto comme les réseaux le facturent :

| Alphabet | Un segment | Chaque segment d'un texto concaténé |
|---|---|---|
| GSM-7, quand chaque caractère appartient à GSM 03.38 | 160 septets | 153 septets |
| UCS-2, sinon | 70 unités de code UTF-16 | 67 unités de code UTF-16 |

Un caractère de la table d'extension GSM — `€ [ ] { } \ ^ ~ |` et le saut de page — prend deux septets ; un caractère
hors du plan de base d'Unicode, un émoji par exemple, prend deux unités de code. Aucun n'est coupé entre deux
segments, si bien qu'un long texto peut prendre un segment de plus que ses unités divisées par 153 ou 67.

Le résultat, un `SegmentCount`, nomme l'alphabet, les unités, les segments et `ucs2Triggers` : les caractères qui ont
fait passer le texto en UCS-2, chacun une fois, dans l'ordre. `isUcs2BecauseOfOneCharacter()` est l'avertissement à
montrer : remplacer ce seul caractère réduit le coût de moitié ou plus. Un texto qui n'est pas en UTF-8, ou plus long
que 10 000 caractères, est refusé par `InvalidSms`.

### Les paramètres

Un modèle n'est pas le texto que les gens reçoivent : `{code}` prend huit septets, le code six, et un seul nom accentué
fait passer tout le texto en UCS-2. Donnez à `preview()` et à `send()` le modèle et ses paramètres, chacun sous son
marqueur entier :

```php
$template = 'Hello {name}, your code is {code}.';

$sender->preview($template, ['{name}' => 'Zoë', '{code}' => 482913])->segments;
$sender->send($number, $template, ['{name}' => 'Zoë', '{code}' => 482913]);
```

Les deux les remplacent de la même façon, puis comptent : ce que l'aperçu annonce est ce qui part. Les valeurs sont mises
telles quelles, en un seul passage, si bien qu'un nom écrit `{code}` reste un nom ; un marqueur sans valeur reste dans le
texto. Pour un message à plusieurs personnes, faites l'aperçu avec les valeurs de chacune, puisque leurs segments peuvent
différer. Un texto déjà traduit ou rendu n'a pas besoin de paramètres.

## Envoyer

`SmsSender::send(PhoneNumber $to, string $body, array $parameters = [])` envoie par le texter, après ces vérifications,
dans cet ordre :

1. le texto, ses paramètres en place, est en UTF-8, dit quelque chose et ne prend pas plus de
   `max_segments` segments (`InvalidSms`) ;
2. le numéro appartient à un plan de numérotation (`NumberRefused::notValid()`) ;
3. le numéro est mobile, ou fixe ou mobile, sauf si `require_mobile` vaut `false` (`NumberRefused::notMobile()`) ;
4. son titulaire n'a pas retiré son consentement (`RecipientOptedOut`).

Le texto part vers le numéro en E.164, sans son poste, depuis `from` ou l'expéditeur du transport. `SmsSent` part
ensuite avec le numéro, les segments et l'identifiant de message du transport — jamais le corps.

## Recevoir

L'application lit le message entrant de son fournisseur — chacun écrit le sien — en un `InboundSms` et le donne à
`SmsReceiver::receive()`. Un corps qui n'est pas en UTF-8, ou plus long que 2 000 caractères, est refusé.

Un **mot-clé** est le message entier, en toute casse, sans égard aux accents ni aux espaces et aux `. ! ? ¡ ¿` qui
l'entourent :

| Mot-clé | Mots |
|---|---|
| `Keyword::Stop` | STOP, STOPALL, STOP ALL, UNSUBSCRIBE, CANCEL, END, QUIT, REVOKE, OPT OUT, OPT-OUT, OPTOUT, ARRÊT, ARRÊT TOUT, FIN, ANNULER, QUITTER, DÉSABONNER |
| `Keyword::Start` | START, UNSTOP, ABONNER |
| `Keyword::Help` | HELP, INFO, AIDE |

Ces mots sont au moins ceux que la FCC, aux États-Unis, tient pour un retrait quoi que demande l'expéditeur
([47 CFR 64.1200(a)(10)](https://www.ecfr.gov/current/title-47/section-64.1200)), et ceux que
recommandent les politiques canadiennes des numéros courts, en anglais et en français. Un accent ne compte pas, que le
téléphone l'envoie avec sa lettre ou comme un signe après elle, et les mots d'OPT OUT peuvent être séparés par
n'importe quels espaces.

Ne demandez pas de répondre ANNULER ou CANCEL pour annuler une réservation : ce mot arrête tous les textos.

« please stop » est un message, pas un mot-clé : une personne qui veut arrêter et écrit une phrase est lue par
l'application, qui peut retirer le consentement par `Consents::optOut()`.

STOP retire le consentement aussitôt ; START le redonne ; HELP ne change rien. Chaque mot-clé reçoit sa réponse, si
elle est configurée, depuis le numéro auquel le texto a été envoyé, sinon depuis `from` : la réponse à STOP est le seul
texto qu'un numéro qui a retiré son consentement peut encore recevoir. `SmsReceived` part ensuite avec le texto et son
mot-clé, mot-clé ou non.

Un fournisseur livre un texto de nouveau quand il n'a pas eu de réponse, parfois après que la personne a écrit autre chose.
Donnez à `InboundSms` l'identifiant du texto chez le fournisseur comme `id`, et l'heure de son **envoi** comme
`receivedAt` quand le fournisseur la dit :

- un texto dont l'`id` a déjà été lu ne change aucun consentement, et un STOP toujours en vigueur est redit aux
  écouteurs ;
- un START envoyé avant le dernier retrait, ou dans la même seconde, ne redonne pas le consentement ;
- un STOP retire le consentement, même très en retard.

Un STOP ou un START arrivé trop tard n'a pas de réponse, puisqu'elle serait fausse. `SmsReceived` part quand même : un
écouteur qui agit sur un START demande d'abord `Consents::isOptedOut()`. Sans `id`, et avec l'heure de livraison comme
`receivedAt`, un ancien START livré de nouveau ne se distingue pas d'un nouveau.

### Un START et un STOP à la fois

Après une panne, un fournisseur peut livrer un START et un STOP ensemble, à deux processus. Les deux sont enregistrés, et
le STOP l'emporte sauf si le START a été envoyé à une seconde ultérieure : `Consents` applique cette règle à l'historique
chaque fois qu'il lit le consentement, sans verrou. Le dernier enregistrement de `history()` peut alors être un START qui
n'a rien redonné : demandez `isOptedOut()`, jamais le dernier enregistrement. Un écouteur de `RecipientOptedIn` qui
reprend quelque chose le demande aussi, puisqu'un STOP a pu suivre.

## Consentement

`Consents` garde le consentement de chaque numéro, sous sa forme E.164. Un numéro que personne n'a retiré a consenti :
l'application demande le consentement avant le premier texto, comme le demande la loi, et peut l'enregistrer par
`optIn()` et `ConsentSource::Application`.

Chaque changement est enregistré, un changement sans effet aussi — un second STOP garde sa propre preuve — avec
l'instant, la source (`Keyword`, `ProviderReport`, `Application` ou `Erasure`) et la preuve : le message envoyé,
`remote-event:` suivi de l'identifiant du rapport du fournisseur, ou ce que l'application a écrit, jusqu'à 2 000 caractères.
`history()` les rend, le plus ancien d'abord.

`RecipientOptedIn` ne part que quand le consentement change. `RecipientOptedOut` peut venir plus d'une fois pour un
numéro, avec `repeated` à vrai après la première : le retrait est enregistré avant l'appel des écouteurs, et un second
STOP rappelle celui qui est tombé. Un écouteur qui écrit à quelqu'un ou qui compte lit d'abord `repeated`.

## Rapports des fournisseurs

Pour chaque nom de `remote_event_consumers`, le bundle enregistre un consommateur de `symfony/remote-event`. Des
événements distants du webhook de ce nom, il lit les `SmsEvent` :

| Événement | Ce que fait le bundle |
|---|---|
| `SmsEvent::UNSUBSCRIBED` | Retire le consentement du destinataire, avec la source `ProviderReport` |
| `SmsEvent::DELIVERED`, `SmsEvent::FAILED`, `SmsEvent::CLICKED` | Envoie `DeliveryReported` |

Le numéro du destinataire est lu avec `default_region` quand le fournisseur l'écrit sans son indicatif. Tout autre
événement, et un rapport qui ne nomme aucun numéro d'un plan, est laissé de côté plutôt que refusé : le fournisseur ne
ferait que le renvoyer.
