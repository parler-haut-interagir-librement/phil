<!-- phil-dev source-sha256=ad6465c02ea95723b47ee6c9fb6e4259ff801ce3803b2b94e7c11cafa888a2e2 -->
# Notifications, temps réel et vie privée

## Notifications

Avec phil/notifications-bundle enregistré, le bundle déclare le type de notification `phil_conversation.message`, ou
celui que nomme `notifications.type`, avec les canaux `site` et `email`, les notifications non lues d'une même
conversation étant regroupées en une seule. Chaque message conservé est notifié à ses destinataires qui n'ont pas mis la
conversation en sourdine, moins ceux qu'une mesure de phil/user-blocks en écarte, l'auteur étant l'acteur.

La notification porte les identifiants de la conversation et du message, jamais le corps. Quand elle est montrée,
`ConversationSubjects` nomme la conversation — son sujet, ou les noms de ses participants actifs — et renvoie à sa page
quand les routes du bundle sont importées ; une conversation effacée depuis n'a pas de libellé. Le bundle donne
le titre et le corps de `phil_conversation.message` en anglais et en français, dans le domaine `phil_notifications` ; un
type renommé par `notifications.type` demande les siens, `<type>.title` et `<type>.body`, dans les traductions de
l'application.

## Temps réel

Avec MercureBundle et `realtime.enabled: true`, chaque message conservé est publié sur un hub Mercure comme une mise à
jour privée, sur les sujets de son auteur et de chaque destinataire actif — `urn:phil:conversation:<identifiant>`, ou
`topic_prefix` suivi de l'identifiant :

```json
{"conversation": "0192f0c1-5c5e-7a3b-9e1d-0123456789ab", "message": "0192f0c1-6a00-7b3b-9e1d-0123456789ab", "sequence": 42}
```

La mise à jour nomme le message, jamais son corps. La page d'une conversation s'abonne au sujet propre au lecteur, par
la fonction `mercure()` de MercureBundle, qui donne aussi au navigateur le témoin qui l'autorise ; le contrôleur
Stimulus `phil--conversation-bundle--thread` charge alors les derniers messages depuis la page du bundle, qui vérifie de
nouveau que le lecteur participe à la conversation, quand une mise à jour de cette conversation arrive, puis soumet le
formulaire qui la marque comme lue jusqu'à ce message, avec son jeton CSRF. Une mise à jour d'une autre conversation est
ignorée, et un chargement qui échoue laisse les messages tels qu'ils étaient.

Quand la connexion au hub revient après une coupure, le navigateur demande les mises à jour qui suivent la dernière
qu'il a reçue, son `Last-Event-ID` ; le hub les rejoue depuis son historique, sauf si cet historique ne contient plus
cette mise à jour ou si le hub n'en garde aucun, et rien dans la page ne le dit. Le contrôleur charge donc les derniers
messages chaque fois que la connexion s'ouvre, la première fois comprise, et les montre quand l'un d'eux est plus récent
que la page : un message envoyé pendant la coupure est montré quoi que le hub ait gardé. Une page de messages plus
anciens reste sur ce qu'elle montre. Un hub qui répond par une erreur, comme pendant son redémarrage, fait renoncer le
navigateur ; le contrôleur rouvre alors la connexion après 5 secondes, un délai doublé à chaque échec jusqu'à une
minute. Une application qui remplace `_messages.html.twig` garde `id="message-{{ message.sequence }}"` sur chaque
message, par quoi le contrôleur reconnaît le plus récent.

L'application autorise chaque participant à s'abonner à son seul sujet. Un hub injoignable — ou le hub intégré de
FrankenPHP hors d'une requête qu'il sert, dans une commande ou un consommateur Messenger — est journalisé comme un
avertissement et ne fait pas échouer le message : il est conservé, et la page le montre quand elle est rechargée. Un
*worker* qui écrit des messages publie par un hub qui a sa propre URL.

Le hub est un hub Mercure 1.1.10 ou plus récent, ou FrankenPHP 1.14.3 ou plus récent pour son hub intégré, la directive
`mercure` de son Caddyfile : cette version embarque Mercure 1.1.10. Sur Mercure 1.1.7 à 1.1.9, un seul abonné peut
ralentir toute la publication du hub par un *URL Pattern* forgé (GHSA-rfxm-m5vr-5j49, haute), sans jeton quand le hub
accepte les abonnés anonymes ; les versions antérieures ont leurs propres failles. Les failles sont dans le hub et dans
FrankenPHP, donc aucune version de symfony/mercure ni de MercureBundle ne les ferme ; une image construite sur une
étiquette flottante comme `dunglas/frankenphp:1` prend les correctifs lorsqu'elle est reconstruite avec `--pull`.

## Vie privée

Avec phil/privacy-bundle installé, `ConversationPrivacy` participe à ses demandes d'accès et d'effacement, par les
interfaces de `Phil\PrivacyBundle\Application\Contract`, la personne concernée étant l'identifiant du participant. Une
personne concernée qui ne peut pas être un participant, une adresse courriel, ne détient rien ici.

L'exportation, dans le module `conversations`, donne :

| Clé | Ce qu'elle contient |
|---|---|
| `conversations` | Chaque conversation à laquelle la personne a participé : son identifiant, son genre et son sujet, son arrivée et son départ, si elle l'a mise en sourdine |
| `messages` | Chaque message qu'elle a écrit, ouvert : sa conversation, son identifiant, son instant et son corps |
| `reception` | Qui elle laisse lui écrire |

L'effacement vide le corps et l'auteur de chacun de ses messages — les autres gardent la conversation, le message étant
montré comme effacé — et le sujet de chaque conversation qu'elle a ouverte, supprime ses participations, ses réglages et
l'empreinte de la paire de chacune de ses conversations directes, et supprime les conversations restées sans personne
avec leurs messages. Un groupe perd donc son sujet avec la personne qui l'a ouvert. Son rapport dit `Redacted` pour
`phil_conversation`, qui perd cette empreinte et ce sujet, et pour
`phil_conversation_message`, et `Deleted` pour les participants et les réglages de réception. Les blocages se lisent et
s'effacent dans phil/user-blocks, par `UserBlocks::restrictionsOf()` et `forgetMember()`.
