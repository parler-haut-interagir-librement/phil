<!-- phil-dev source-sha256=53532de814240fff0ce378a5b8f1d03c19a8c547e6f638b4751c45172c48f48a -->
# Faire tourner

## L'inventaire

`SecretDefinition` déclare un secret :

| Argument | Sens | Par défaut |
|---|---|---|
| `name` | 1 à 64 lettres minuscules, chiffres, points, tirets et soulignés ; aussi le nom de son fichier. | — |
| `retirement` | Quand ses clés précédentes quittent l'anneau : voir [Retrait](#retrait). | — |
| `maxAge` | L'âge au-delà duquel une rotation est due ; nul, il tourne sur demande ou sur compromission seulement. | nul |
| `propagation` | Le temps qu'une clé en scène met à atteindre chaque instance avant que l'une signe avec elle. | aucun |
| `generator` | Comment le matériau est produit : `RandomBytes` (32 octets) ou `RandomText` (43 caractères base64url). | `RandomBytes` |
| `impact` | Ce qu'une rotation casse, pour la personne qui la mène, 1 000 caractères au plus. | vide |
| `placement` | Si une clé créée attend qu'une personne la place — chez un fournisseur, dans un coffre — avant sa mise en scène. | faux |
| `testers` | Les vérifications `KeyTesterInterface` lancées avant qu'une clé en scène signe. | aucun |
| `rewrap` | Le `RewrapProgressInterface` que lit `afterRewrap()`. | nul |

`Inventory` garde 256 secrets au plus, chacun déclaré une fois : une liste plutôt qu'un compte.

## L'anneau de clés

Un `KeyRing` garde les clés d'un secret dans un ordre fixe :

1. la clé **courante**, qui signe ; il y en a exactement une ;
2. la clé **en scène**, placée partout, qui vérifie ;
3. les clés **précédentes**, de la plus récente à la plus vieille, qui vérifient jusqu'à leur retrait, sauf si elles ont
   été compromises ;
4. la clé **en attente**, créée mais pas encore placée, qui ne signe ni ne vérifie.

Une rotation au plus est en vol — une clé en scène ou en attente — et un anneau garde 32 clés au plus. Aucune
rotation ne commence dans un anneau de 24 clés ou plus : les dernières places sont pour les compromissions, qu'une
rotation ne doit pas pouvoir bloquer. Chaque `Key` a
une version, jamais donnée deux fois dans un anneau, et les moments où elle a été créée, mise en scène, promue,
rétrogradée et compromise. `verifying()` donne les clés contre lesquelles une signature est vérifiée, `materials()` leurs
matériaux dans cet ordre, et `lookupKeys()` toutes les clés sauf celle en attente, clés compromises comprises, pour une
recherche à clé.

Un anneau est immuable. Chaque étape donne un nouvel anneau, une révision plus loin, et un magasin ne l'enregistre que
par-dessus la révision où il a été lu : un second processus qui applique la même étape reçoit `StaleKeyRing`, relit
l'anneau et trouve l'étape faite.

## Les quatre étapes

| Étape | Ce qu'elle fait | Quand elle n'a rien à faire |
|---|---|---|
| `create()` | Ajoute une clé en attente, le temps de la placer. Refusée sur un anneau plein. | Une rotation est en vol. |
| `stage()` | La clé en attente vérifie partout. | Aucune clé n'est en attente. |
| `test()` | Interroge les testeurs du secret sur la clé en scène ; ne change rien. | Refusée : aucune clé n'est en scène. |
| `promote()` | La clé en scène signe ; la courante devient précédente. Refusée avant `stagedAt + propagation`, sur une clé en attente, et quand un testeur refuse. | Aucune rotation n'est en vol. |
| `retire()` | Les clés précédentes dont la politique le dit quittent l'anneau. | Aucune n'est due. |

Une étape qui n'a rien à faire rend l'anneau tel quel, pour qu'un message rejoué par une file ne fasse aucun tort.
Chaque étape envoie son événement — `KeyCreated`, `KeyStaged`, `KeyPromoted`, `KeyRetired` —, qui nomme le secret et
les versions, jamais un matériau.

## Retrait

| Politique | Une clé précédente quitte l'anneau |
|---|---|
| `RetirementPolicy::immediately()` | Dès qu'elle est remplacée. |
| `RetirementPolicy::after($window)` | Une fois la fenêtre passée depuis son remplacement : au moins la vie du plus long jeton qu'elle a signé, 90 jours pour un témoin « se souvenir de moi » qui ne tourne pas à l'usage. |
| `RetirementPolicy::afterRewrap($window)` | Une fois la fenêtre passée et quand `RewrapProgressInterface::remaining()` dit que plus rien n'est chiffré sous elle, comme des graines TOTP. |
| `RetirementPolicy::forever()` | Jamais : une liste de recherche à clé — adresses supprimées, pseudos brûlés — se cherche sous chaque clé qu'elle a eue. |

Une clé compromise ne se retire jamais.

Une fenêtre bien plus longue que l'âge maximal remplit l'anneau, et les rotations s'arrêtent à 24 clés : `P90D` avec un
âge maximal de deux jours garde plus de quarante clés précédentes. `SecretDefinition::outrunsRetirement()` signale une
telle définition.

## Avancer

`advance()` prend chaque étape due, dans l'ordre, et dit lesquelles dans un `Advance` :

1. l'anneau initialisé quand le magasin n'en garde aucun (`Step::Initialized`) ;
2. les clés précédentes retirées quand leur politique le dit (`Step::Retired`) ;
3. une clé en attente mise en scène, sauf si le secret attend qu'une personne la place (`Step::Waiting`) ;
4. une clé en scène promue une fois son délai de propagation passé (`Step::Waiting` avant) et ses testeurs d'accord
   (`Step::Refused` avec leurs raisons sinon) ;
5. une rotation créée une fois la clé courante plus vieille que `maxAge` (`Step::Created`).

Lancez-la chaque jour pour chaque secret de l'inventaire, depuis un planificateur ou une tâche cron. Un secret qui n'a
besoin ni de placement ni de délai de propagation tourne en une seule exécution : créé, mis en scène, promu et, avec
`immediately()`, son ancienne clé retirée.

## Compromission

`compromise($secret)` remplace la clé courante tout de suite, sans délai de propagation : par la clé en scène si elle
vérifie déjà partout, sinon par une clé neuve, courante tout de suite ; une clé en attente est abandonnée. La clé
compromise reste dans l'anneau pour de bon, une clé précédente avec son `compromisedAt`, qui ne signe ni ne vérifie plus
jamais.

`compromise($secret, wholeRing: true)` tient chaque clé de l'anneau pour connue : toutes sont compromises, et une clé
neuve signe. Chacune envoie `SecretCompromised`, avec les versions compromises et la version qui signe désormais.

`compromiseEach($secrets, $wholeRing)` prend plusieurs secrets, chacun pour soi : un anneau illisible, un magasin qui ne
peut pas écrire ou un anneau plein n'arrête aucun des autres. Elle donne une `Compromise` par secret : avec son anneau,
les clés qui ont fui ne vérifient plus ; sans anneau, elles **vérifient encore**, et `$failure` dit pourquoi. Un secret
qu'un autre processus a dépassé est essayé une fois de plus. Si ce processus a remplacé la clé courante, celle qui a fui
est maintenant une clé précédente : le secret est en échec, à compromettre de nouveau avec tout son anneau. Un écouteur
qui lève une exception laisse l'anneau compromis, avec son échec.

`compromiseInventory()` le fait pour chaque secret initialisé de l'inventaire, tout son anneau, pour la compromission de
l'opérateur. `compromiseAll()` fait de même, puis lève le premier échec une fois chaque secret essayé.

Une exception qui n'est pas du paquet — d'un testeur, d'un magasin, d'un écouteur — devient une `ForeignFailure`, qui
garde sa classe et son endroit et laisse son message, où un client a pu écrire une clé.

Ce qu'une compromission casse, c'est l'`impact` du secret : chaque session, lien ou message signé sous la clé compromise
est refusé dès lors.

## État

`status($secret)` donne un `SecretStatus` : si l'anneau est initialisé, la version courante et depuis quand, son âge en
secondes, quand une rotation est due et si elle est **due**, si elle est **en retard** — sept jours après son moment dû
et son délai de propagation —, la rotation en vol et depuis quand, le prochain retrait, et les clés compromises gardées.
`report()` donne l'état de chaque secret de l'inventaire, pour une alerte sur un secret trop vieux.
