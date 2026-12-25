<!-- phil-dev source-sha256=2402e0accadce8a7a2f838a18b2e65fbd479cc423758a4c8b86463d22535b6e3 -->
# Mises en relation

`Phil\MatchmakingBundle\Application\Matchmaking` est le service principal ; `ContactCards` échange les contacts par
code QR. Quel membre peut appeler quelle méthode — l'auteur pour modifier, prolonger, fermer, accepter, refuser ou
noter une présence ; celui qui a répondu pour retirer sa réponse — relève des autorisations de l'application.

## Participation

Chaque étape, sauf fermer et refuser, demande d'abord à `Participation` si le membre peut participer, et lance
`ParticipationRefused` sinon.

- `guardian_consent` : un membre que `phil/guardian-consent` ne garde pas comme mineur participe. Un mineur sous l'âge
  du consentement participe une fois qu'un tuteur a accordé la fonction `guardian_feature` ; passé cet âge, une fois
  qu'il a confirmé ses propres choix. L'auteur et le partenaire sont tous deux vérifiés de nouveau quand la réponse est
  acceptée : un tuteur peut avoir retiré son consentement entre-temps.
- `adults_only` : seul un membre dont l'âge est connu et au moins égal à `adult_age` participe.

L'âge minimal d'une annonce, et celui de la configuration, s'appliquent en plus : un âge inconnu n'en atteint aucun.

## Publier

`draft()` garde une nouvelle recherche vue de son seul auteur ; `submit()` la publie, ou l'envoie aux modérateurs quand
`moderation` vaut `before_publication`. `draft()` et `edit()` prennent tous deux un `AcceptanceMode` facultatif ; sans
lui, une recherche garde le mode qu'elle avait, ou le `default_acceptance` du site. `edit()`, `extend()` et `close()`
suivent les règles de `phil/listings` : sous `before_publication`, une recherche publiée ou expirée retourne aux
modérateurs une fois modifiée. Une annonce d'une autre sorte, ou aucune, est une `UnknownListing`. `draft()` ne
remplace jamais une annonce : un identifiant déjà pris, même par une annonce du même auteur, est un `IdentifierTaken`.

## Chercher

`search()` prend une `PartnerQuery` : les critères voulus, une `PlacePreference` et combien de partenaires montrer,
20 par défaut, 100 au plus. Elle rend les recherches visibles, les plus récentes d'abord, dont les critères rejoignent
chacun de ceux voulus et dont le lieu convient à celui qui cherche, et jamais :

- la sienne ;
- une dont l'auteur et celui qui cherche se sont bloqués, dans un sens ou dans l'autre ;
- une dont celui qui cherche n'atteint pas l'âge minimal ; son âge est demandé une fois, et seulement quand une
  annonce en a un.

Chaque résultat est un `PartnerMatch` : l'identifiant de l'annonce, son titre, ses critères, son secteur sans le lieu
exact, son âge minimal et son expiration, jamais son auteur. Une recherche lit au plus 1 000 annonces visibles, pour
que son coût reste borné quel que soit le nombre d'annonces publiées.

`PlacePreference::online()` admet les annonces en ligne, `near($area)` celles du secteur, `nearOrOnline($area)` les
deux. Les secteurs se comparent sur leur seul libellé public, sans casse (`Montréal` rejoint `MONTRÉAL`, `Straße`
rejoint `STRASSE`).

## Une recherche qui s'élargit

`searchWidening()` prend une `WideningSearch` : depuis quand on attend, combien de partenaires montrer, et de une à
cinq `WideningStep`, chacune une `PartnerQuery` et les minutes à attendre avant qu'elle se lance, jamais moins que
l'étape d'avant. Les étapes dont l'attente est passée se lancent de la plus étroite à la plus large, et chacune
n'ajoute que les annonces que les plus étroites n'ont pas trouvées, en `WidenedMatch` qui nomme son étape :

```php
$found = $matchmaking->searchWidening($member, new WideningSearch(
    $waitingSince,
    20,
    new WideningStep(new PartnerQuery($wanted, PlacePreference::near('Laval'))),
    new WideningStep(new PartnerQuery($wanted, PlacePreference::near('Montréal')), 60),
    new WideningStep(new PartnerQuery($wanted, PlacePreference::nearOrOnline('Montréal')), 24 * 60),
));
```

L'application garde `$waitingSince` ; le bundle ne garde aucun état entre deux appels.

## Répondre et mettre en contact

`respond()` envoie une réponse : le consentement du membre à être mis en contact. La suite dépend de
l'`AcceptanceMode` de la recherche :

- `Instant` : la réponse met les deux membres en contact tout de suite et revient acceptée. On demande si l'auteur
  peut encore participer avant d'envoyer la réponse, pour qu'un refus ne laisse aucune réponse derrière lui.
- `Application`, par défaut : la réponse est une candidature, en attente jusqu'à la décision de l'auteur ou jusqu'à
  son délai, `answer_days` après son envoi.

Un identifiant qu'a déjà une autre réponse est un `ResponseRefused` avec `identifier_taken`, et cette réponse reste
telle quelle.

`accept()` met les deux membres en contact, rend une `Introduction` et lance `PartnersIntroduced` ; dès lors
l'application peut ouvrir une conversation entre eux et montrer au partenaire le lieu exact. `decline()` refuse une
candidature, avec un `DeclineReason` de `DeclineReason::choosable()` — complet, horaire, ne convient pas, autre — ou
aucun, et lance `ResponseDeclined`. `declineReason()` donne le motif au seul candidat : l'auteur et tout autre lisent
null. `withdraw()` retire une réponse ; retirer une réponse acceptée lance `IntroductionEnded`.

Chaque réponse reçoit un `ResponseRecord` : son auteur, son délai, sa décision, son motif de refus et sa présence. Une
réponse envoyée avant qu'on garde ces traces en reçoit une, sans délai, à sa prochaine décision.

## Présence

Après la rencontre, l'auteur note par `noteAttendance()` si un partenaire mis en contact est venu, s'est excusé ou
était absent ; une note plus récente la remplace. `attendance()` la donne au seul auteur. Le bundle ne compte rien et
ne montre aucun score : une rencontre manquée ne suit jamais un membre vers une autre recherche.

## Temps de réponse

Avec `response_time: true`, l'application donne un service `ResponseTimeOptIns` qui dit quels membres ont choisi de le
montrer ; il est éteint tant qu'un membre ne l'allume pas. `responseTimeOf()` donne alors le `ResponseTime` de l'auteur
de la recherche : la médiane de ses 20 dernières décisions sur des candidatures, une fois qu'il en a décidé 3, et
`hours()` arrondi vers le haut pour « répond d'habitude en moins de N heures ». Une candidature laissée échoir compte
avec le temps qu'elle a attendu jusqu'à son délai.

## Des contacts échangés par code QR

`ContactCards` échange les contacts comme on lit les badges à une rencontre, avec le consentement des deux côtés :

1. `offer($member)` rend un code à afficher en image QR. Le montrer est le consentement du membre à donner son contact
   à quiconque le lit tant qu'il fonctionne : 15 minutes par défaut, `contact_code_minutes`.
2. L'application de celui qui lit le code lui demande de confirmer qu'il donne son propre contact en retour, puis
   appelle `exchange($code, $id, $scanner)`. Le code doit porter la signature du site et ne pas avoir expiré ; les deux
   membres doivent encore participer, et aucun ne doit avoir bloqué l'autre — le même refus dans les deux sens.
3. `mayShowContact($viewer, $other)` dit si l'un peut voir le contact de l'autre : ils ont échangé, et aucun n'a
   bloqué l'autre depuis. Les coordonnées montrées relèvent de l'application.

Lire de nouveau le code du même membre rend l'échange qu'ils partagent ; un identifiant qu'a déjà l'échange d'autres
membres est un `IdentifierTaken`. `annotate()` garde une note d'au plus
500 caractères que seul son auteur lit ; `forget()` retire l'échange pour les deux ; `exchangesOf()` liste ceux d'un
membre, les plus récents d'abord.

Un code est l'adresse de la page `contact_url`, signée par l'`UriSigner` de Symfony :
`https://example.com/contact?_expiration=1797000000&_hash=…&member=ann`, l'identifiant du membre et une heure Unix. La
clé est dérivée de `contact_secret` (le secret du noyau par défaut), pour que l'`uri_signer` du framework, qui signe
sous le secret du noyau toute adresse que l'application lui demande, ne puisse pas en fabriquer un. La page remet
l'adresse entière à `exchange()`, qui ne lit que la graphie que son offre signe. Un code ne porte aucune donnée
personnelle hors l'identifiant.

## Expiration et candidatures échues

`sweep()` expire les recherches publiées dont l'expiration est venue et, pour chacune à moins de `reminder_days` de son
expiration qui peut encore être prolongée, lance une fois `ListingExpiresSoon`. Il refuse ensuite les candidatures
dont le délai est passé par `DeclineReason::NoAnswer` et lance `ResponseDeclined` pour chacune. Un passage lit
100 annonces et 100 candidatures par défaut, 1 000 de chaque au plus. `phil:matchmaking:sweep --limit=…` le lance et
n'écrit que des nombres.
