<!-- phil-dev source-sha256=dabad518bc641db73864e21a4a2e6087a00dfa51f8a2433d5388c0226ada375a -->
# Modèle de menaces

Ce que le bundle protège, de qui, comment, et ce qu'il laisse à l'application. Une boîte de réception est une adresse
où n'importe qui peut poster, au nom de n'importe qui : tout ce qui arrive vient d'un inconnu tant que sa signature ne
dit pas de qui.

## Ce qui est protégé

| Élément | Où il se trouve | Ce qui le protège |
|---|---|---|
| Les clés privées des acteurs | `phil_activitypub_keys`, avec le `KeyRing` | Scellées par le `secretbox` de libsodium sous `key_secret`, chacune liée à son acteur et à son numéro ; jamais dans une livraison qui attend dans une file, un journal ou une exception. |
| La parole des acteurs du site | Ce qui part par `Outbox` | Signée avec la clé de l'acteur, pour une adresse, un corps et un moment. |
| La parole des acteurs des autres serveurs | Ce que remet `ActivityReceived` | Une signature par la clé de l'expéditeur lui-même, lue sur son propre serveur. |
| Qui suit qui | `phil_activitypub_followers`, `phil_activitypub_follow_requests`, `phil_activitypub_following` | La collection des abonnés donne un nombre et aucun nom ; `Departure` efface les lignes d'un acteur. |
| Qui un groupe a relayé | `phil_activitypub_objects` | L'adresse de chaque auteur d'un autre serveur, jamais servie ni listée, et aucun texte. Elle reste après le départ de l'auteur : elle retient ce qui attend encore. |
| Les textes qui ne sont pas publics | `phil_activitypub_objects` | Livrés à leurs lecteurs seulement, jamais servis, listés ni annoncés, supprimés ou non. |
| Le réseau derrière l'application | — | Toute lecture et toute livraison passent par `phil/safe-http` : adresses publiques seulement, aucune redirection d'une livraison, temps et octets bornés. |

## Frontières de confiance

1. **D'un inconnu à la boîte de réception.** Le corps est borné par `max_bytes`, lu strictement, puis son serveur est
   vérifié selon la politique des serveurs, avant qu'une requête parte. Ensuite seulement une clé est lue, sur le
   serveur de l'acteur et nul autre, et la signature vérifiée. Les analyseurs sont [fuzzés](testing.md#fuzzing).
2. **D'un autre serveur au site.** Un serveur est cru pour ses propres acteurs et aucun autre : un document doit nommer
   l'adresse où il a été lu, une clé son détenteur sur le même serveur, un texte un auteur de son serveur.
   Il doit être servi en ActivityStreams, par l'origine demandée : un fichier qu'un inconnu y a téléversé, ou une
   redirection ouverte, ne parle pas pour le serveur.
3. **Du site aux lecteurs de ses textes.** Ce qui part ne se reprend pas : un `Delete` demande, et un serveur peut ne
   pas écouter.
4. **Du bundle à la base de données.** Crue pour l'intégrité, pas pour le secret des clés privées.
5. **`LocalActors`, `PageNotes` et les écouteurs.** Du code de l'application, digne de confiance.

## Menaces et défenses

| Menace | Défense |
|---|---|
| Parler pour quelqu'un d'autre | La signature doit être faite par la clé de l'acteur de l'activité. La clé d'un autre serveur est refusée avant d'être lue. |
| Faire passer un fichier téléversé pour un acteur | Un acteur ou une clé ne se lit qu'en `application/activity+json`, ou en `application/ld+json` avec le profil ActivityStreams, et jamais après une redirection vers une autre origine. |
| Changer une requête signée | La méthode, l'adresse entière et l'empreinte du corps doivent être signées ; l'empreinte est recalculée depuis le corps. |
| Renvoyer une requête interceptée | Sa date doit être valable, et une signature n'est reçue qu'une fois : son empreinte est gardée pendant le double de `signature_max_skew`. |
| Ramener une requête à l'ancienne signature | Un en-tête `Signature-Input` ne laisse que la RFC 9421. L'enlever laisse une signature RFC 9421 que l'ancienne version ne lit pas. |
| Cacher une seconde signature derrière une première | Les en-têtes doivent décrire une seule signature ; un composant ou un paramètre nommé deux fois est refusé. |
| Employer une clé volée | Une clé dont la date `expires` ou `revoked` est passée est refusée, et la clé est relue à chaque requête, pour qu'une rotation compte tout de suite. |
| Une activité relayée dans un `Announce` | Elle n'est jamais prise pour celle de son auteur : l'écouteur reçoit le relais comme expéditeur. Les signatures Linked Data ne sont pas lues. |
| Faire croire qu'un acteur est parti | Un `Delete` dont la signature ne peut pas être vérifiée ne compte que si le serveur de l'acteur répond `410` à son adresse. |
| Atteindre le réseau privé par une adresse d'un document | `phil/safe-http` résout et fixe chaque hôte, et refuse les adresses privées ; `http://localhost` n'est joint qu'en débogage. |
| Remplir la mémoire ou le temps | Les corps, les documents, leur profondeur, les durées et les pages sont bornés. |
| Contourner un blocage | Les sous-domaines, les majuscules, les ports et un point final se lisent de la même façon, à l'arrivée comme au départ. Une valeur bloquée ou permise qui n'est pas un domaine est refusée à la construction. |
| Recevoir par un autre serveur une fois bloqué | Un acteur dont la boîte de réception est sur un autre hôte que le sien est refusé, et une boîte partagée sur un autre hôte n'est pas employée. Le serveur de l'acteur et celui de la boîte sont tous deux vérifiés, à la mise en file et de nouveau quand un worker envoie. |
| Partager vers un serveur que le lecteur n'a pas choisi | Le bouton nomme l'hôte où mène le lien, pas ce qui a été écrit, et un formulaire envoyé depuis un autre site est refusé par `403`. |
| Un script dans une adresse | Les adresses d'un texte et ses mentions doivent être en https. |

## Ce qui est laissé à l'application

- **`framework.trusted_hosts`.** Le bundle rebâtit l'adresse signée depuis le `Host` de la requête. Un site qui répond
  pour n'importe quel hôte accepterait une requête signée pour un autre, et envoyée ici avec le `Host` de cet autre.
  Voir [Installation](installation.md#lhôte-du-site).
- **`store: doctrine` en production.** En mémoire, les signatures déjà vues sont celles d'un seul processus : un
  second, ou un redémarrage, les oublie.
- **Le HTML des autres.** Le contenu d'une réponse est donné comme il est arrivé. Nettoyez-le, avec
  `symfony/html-sanitizer` par exemple, avant de le montrer ; et quand un programme ou un modèle de langage le lit,
  c'est une donnée, jamais une consigne.
- **La modération.** Une signature dit qui a écrit, pas que c'est bienvenu.
- **La même activité deux fois.** Le bundle ne tient aucun registre des identifiants d'activités : un serveur peut
  livrer de nouveau, avec une nouvelle signature, ce qu'il croit perdu. Rendez les écouteurs idempotents par l'`id` de
  l'activité.
- **Une limite de débit sur les boîtes de réception.** Chaque requête qui nomme un serveur permis coûte une lecture de
  sa clé, ou deux, et un inconnu qui signe peut laisser autant de demandes d'abonnement qu'il a d'acteurs.
- **Le secret.** Qui détient `key_secret` et une copie de la base signe pour tous les acteurs. Après une fuite,
  changez le secret et refaites toutes les clés.

## Risques acceptés

- Un serveur resté à draft-cavage signe ce que ce brouillon permet ; un attaquant qui peut changer les réponses d'un
  serveur peut amener le site à signer selon l'ancien brouillon, jamais à laisser une requête sans signature.
- `federate_votes` montre qui a voté à tout serveur qui reçoit le vote : l'option est désactivée par défaut.
- `delivery: immediate` laisse voir à l'expéditeur d'un abonnement, par le temps de la réponse, si son serveur a été
  joint.
