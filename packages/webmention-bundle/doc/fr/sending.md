<!-- phil-dev source-sha256=3c5b66ffd93caf562e4ccc48fae272d281d66ac8cf2ecb6e3bb62a751dd3017c -->
# Envoi

## Le point de réception d'une cible

`EndpointDiscovery::discover()` lit la cible par `phil/safe-http`, ses redirections suivies, et trouve son point de
réception dans l'ordre que donne la recommandation :

1. le premier en-tête `Link` avec `rel="webmention"`, la relation comparée sans casse parmi les autres du lien ;
2. sinon le premier élément `link` ou `a` de la page avec cette relation, dans l'ordre du document, la page n'étant lue
   que si elle est en HTML ou en XHTML, et que son arbre ne prendrait pas trop de mémoire ou de temps.

Le point de réception est résolu par rapport à l'adresse qui a répondu, après les redirections ; un point vide est
cette adresse. Il n'est gardé que si c'est une adresse `http` ou `https` publique. L'`Endpoint` dit où il a été trouvé
— `DiscoveredBy` `LinkHeader`, `LinkElement` ou `AnchorElement` —, pour qu'un envoi raté puisse s'expliquer.

## L'envoi

`Sender::send($source, $target)` découvre le point de réception, puis y poste `source` et `target`, encodés en
formulaire. Un `POST` ne suit aucune redirection. Le `SendResult` donne la cible, le point de réception, le statut et
l'issue :

| `SendOutcome` | Quand |
|---|---|
| `Accepted` | Le point de réception a répondu `2xx` |
| `NoEndpoint` | La cible n'en nomme aucun, ne répond pas `2xx`, ou en nomme un qui n'est pas public |
| `Refused` | Le point de réception a répondu un autre statut |
| `Failed` | Le point de réception n'a pas répondu, ou a répondu par une redirection |

## Les cibles d'un contenu

`Sender::sendFor($source, $html, $previousHtml = '')` lit les liens `a` et `area` du contenu, résolus par rapport à la
source, et envoie à chaque cible publique d'un autre hôte que celui de la source, une fois par adresse sans son
fragment, `max_targets` au plus ; un contenu dont l'arbre prendrait trop de mémoire ou de temps n'en nomme aucune :

- **Publication** : le contenu seul.
- **Mise à jour** : le contenu et sa version précédente, pour qu'une page que la nouvelle version ne lie plus soit
  prévenue, et que son récepteur retire la mention.
- **Suppression** : la page répond `410`, et l'application envoie pour son dernier contenu, pour que chaque récepteur
  retire sa mention.

`Sender::targets()` donne les mêmes cibles sans envoyer, pour une application qui les envoie depuis une file, un message
par cible.

L'envoi lit d'autres sites et leur poste : lancez-le depuis un processus de fond, après la publication de la page,
plutôt que pendant la requête qui la publie.
