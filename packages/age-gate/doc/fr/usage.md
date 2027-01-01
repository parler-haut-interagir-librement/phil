<!-- phil-dev source-sha256=ff623fa7e0660567c59a6f079cf26ee26ac6ac80b5fba954bc4292184506d481 -->
<!-- phil-dev source-sha256=0 -->
# Utilisation

## Des tranches, jamais une date de naissance

Un site offre une seule liste de tranches, coupée à ses seuils : `new AgeBrackets(13, 16, 18)` offre `0-12`, `13-15`,
`16-17` et `18+`. `AgeBrackets::quebec()` coupe à 14 ans, l'âge à partir duquel un mineur consent seul au Québec, et à
18 ans, l'âge de la majorité. Chaque `AgeBracket` a une clé, comme `14-17` ou `18+`, à mettre dans le formulaire ; les
mots affichés à côté relèvent de vos traductions.

Offrez toutes les tranches quoi que demande le contenu, dans le même ordre, sans année préremplie : le formulaire ne
dit alors jamais quelle réponse ouvre une page. Ne demandez jamais de date de naissance, qui en dit plus que la
tranche et survit à la visite.

## Les barrières

Une `AgeGate` tient l'âge minimal d'un contenu ou d'une annonce, comme l'âge minimal d'une table de jeu. Son âge
minimal doit être l'un des seuils des tranches, pour que chaque tranche offerte suffise à la décider ; une barrière
à 0 s'ouvre à tous, sans rien demander.

`decide()` lit le signal du visiteur et rend une `AgeDecision` :

| Décision | Quand | Alors |
|---|---|---|
| `Allowed` | toute la tranche a atteint l'âge minimal, ou la barrière est à 0 | montrer le contenu |
| `Refused` | toute la tranche est sous l'âge minimal | montrer le refus |
| `SignalNeeded` | aucun signal encore | montrer les tranches |
| `Undetermined` | une tranche venue d'ailleurs chevauche l'âge minimal | demander un signal plus fort, ou refuser |

Seule `Allowed` ouvre : `allows()` le dit.

## La déclaration du visiteur

`AgeDeclarations` consigne la réponse du visiteur dans un `AgeSignalStore`, avec le moment donné par l'horloge. La
première réponse tient : répondre de nouveau rend le signal déjà consigné, si bien qu'un visiteur refusé à 14-17 qui
revient en arrière et choisit 18+ reste refusé pour la visite. Une réponse qui n'est pas l'une des tranches offertes
lève `InvalidAgeSignal` et ne consigne rien.

Gardez le stockage à la visite, comme la session, jamais le compte du visiteur : le signal n'est alors lié à rien
d'autre et disparaît avec la visite. Stockez ce qu'écrit `AgeSignal::toArray()` — la tranche, la méthode et le moment
— et relisez-le avec `AgeSignal::fromArray()`, qui refuse toute autre chose par `InvalidAgeSignal`. L'ordre
des trois champs ne compte pas.

## Les signaux venus d'ailleurs

Une plateforme peut donner une tranche, comme la tranche d'âge déclarée d'Apple, et une preuve d'âge peut en affirmer
une. Construisez un `AgeSignal` avec son `AssuranceMethod` — `Inference`, `Estimation` ou `Verification`, d'après
ISO/IEC 27566-1 — et passez-le à `AgeDeclarations::accept()` : il remplace le signal en place seulement quand sa
méthode est plus forte. Les barrières ne changent pas, et une tranche qui chevauche leur âge minimal les laisse
`Undetermined`. La bibliothèque elle-même ne lit jamais un visage ni une pièce d'identité.

## Normes

- ISO/IEC 27566-1:2025, le cadre de l'assurance de l'âge : des tranches et des seuils plutôt qu'un âge, et les
  méthodes de déclaration, d'inférence, d'estimation et de vérification.
- Les guides sur l'assurance de l'âge du Commissariat à la protection de la vie privée du Canada (2026-05-04) :
  l'assurance de l'âge n'est pas une condition d'accès par défaut, et elle ne recueille rien de plus que ce dont la
  décision a besoin.
