<!-- phil-dev source-sha256=4d963d664a5d0e5675c8b7eba8ea04c3c8f1612eaad37e073a449140518dc1b9 -->
# Rappels

Un rappel de panier invite le client à revenir acheter : c'est un message électronique commercial au sens de la Loi
canadienne anti-pourriel (LCAP). La librairie n'en envoie qu'avec le consentement exprès du client, dit qui l'envoie,
et porte un lien pour retirer ce consentement.

## Demander le consentement

Demandez-le au passage en caisse, ou dans les préférences du client, par une case **laissée décochée** : le
consentement est le geste du client. La demande dit à quoi sert le rappel, qui le demande, et que le consentement peut
être retiré en tout temps (LCAP, art. 10(1)) :

> Envoyez-moi un rappel par courriel si je laisse mon panier en plan. Dice Shop, 1 Main Street, Montréal. Vous pouvez
> vous désabonner en tout temps.

Quand la case est cochée, enregistrez le consentement avec le libellé tel qu'il a été montré :

```php
$consents->give(EmailAddress::fromString($email), ConsentSource::Checkout, $wordingShown, $now);
```

`ReminderConsents` garde chaque changement, n'en remplace aucun : l'historique d'une adresse est la preuve à montrer.
Une adresse sans enregistrement n'a pas consenti. Le consentement tacite d'une relation d'affaires n'est jamais
présumé : la Loi nomme un achat ou une demande de renseignements, et un panier laissé en plan n'est sûrement ni l'un ni
l'autre. Le consentement exprès n'expire pas ; il tient jusqu'à son retrait, par les préférences
(`ConsentSource::Preferences`), à la demande du client faite autrement (`ConsentSource::Application`), par le lien de
désabonnement d'un rappel, ou par l'effacement de la personne (`ConsentSource::Erasure`).

## Surveiller un panier

Appelez `watch()` après chaque changement d'un panier dont le client a donné une adresse :

```php
$carts->watch($cart, $email, $now, $request->getLocale());
```

Le quatrième argument est la langue que le client a choisie, une locale comme `fr` ou `fr_CA`, `fr-CA` lu de même. Elle
est gardée avec le panier, et le rappel est écrit dans cette langue : la Charte de la langue française, telle que la
Loi 96 l'a modifiée, veut un document commercial en français, dans une autre langue seulement quand le client l'a
choisie. Un changement qui ne donne aucune langue garde celle donnée avant ; un panier surveillé sans langue est rappelé
dans celle de l'expéditeur, le français pour un commerce du Québec.

| Situation | Résultat |
|---|---|
| La commande n'est pas un panier | `false`, rien n'est gardé |
| L'adresse n'a pas consenti | `false`, rien n'est gardé d'elle |
| Le panier est nouveau pour la librairie | `true`, surveillé à partir de `$now` |
| Le panier est surveillé, pas encore rappelé | `true`, son délai repart de `$now`, l'adresse et la langue données en dernier sont gardées |
| Le panier a été rappelé, ou sa surveillance a pris fin | `false` : un rappel par panier |

Une adresse ou une langue qui n'en est pas une est refusée par `InvalidAbandonedCart`, dont le message ne la cite pas.

## Le balayage

`sweep($now)`, que `phil:abandoned-cart:sweep` lance à l'heure de l'horloge, prend les paniers ouverts restés intacts
pendant le délai, les plus anciens d'abord, 500 par défaut et 10 000 au plus par appel, sous un verrou à lui,
`phil_abandoned_cart.sweep`, pris à la `LockFactory` de `lock_factory` : un balayage lancé pendant qu'un autre tourne ne
fait rien et rend `SweepResult::busy()`, dont `ran` est faux. Le verrou dure cinq minutes et se renouvelle avant chaque
panier, pour qu'un balayage mort laisse partir le suivant. Pour chaque panier, dans cet ordre :

1. Un panier laissé plus longtemps que la fenêtre prend fin comme `Stale` : un rappel si tardif ne parlerait plus d'un
   panier en tête.
2. La commande est relue : annulée, la surveillance prend fin comme `Cancelled` ; disparue, en soumission ou passée,
   comme `NotACart` ; sans aucune ligne, comme `Emptied`.
3. Le consentement est relu : retiré depuis la dernière activité du panier, la surveillance prend fin comme
   `ConsentWithdrawn`, même si un nouveau consentement a suivi.
4. Sinon, le panier est marqué rappelé, avec les hachés de deux nouveaux jetons, puis remis à l'expéditeur.

Le panier est marqué avant l'envoi, pour qu'un échec ou un plantage ne mène jamais à un deuxième rappel. Un expéditeur
qui lance `ReminderNotSent` fait compter le panier comme en échec ; le balayage continue avec les autres. Le
`SweepResult` liste les paniers envoyés, en échec et terminés, par numéro de commande.

| Configuration | Par défaut | Bornes |
|---|---|---|
| `delay_minutes` : intact pendant ce temps avant le rappel | 600 (10 heures) | 30 minutes à 7 jours |
| `window_days` : jamais rappelé au-delà de ce nombre de jours intact | 7 | 1 à 30, plus long que le délai |
| `reopen_hours` : durée pendant laquelle le lien rouvre le panier | 48 | 1 à 168 |
| `retention_days` : durée de conservation d'un panier rappelé, son lien de désabonnement actif | 90 | 60 à 3 650 |

### Les délais par défaut

Les quatre valeurs par défaut sont des choix du paquet, faits sans source qui les fixe, sauf le plancher de la
conservation ; une application règle les siennes dans les bornes.

| Délai | Par défaut | Pourquoi |
|---|---|---|
| `delay_minutes` | 10 heures | Assez long pour qu'un client qui revient de lui-même le même jour ne soit pas rappelé, assez court pour que le panier soit encore en tête ; il reprend à chaque changement du panier |
| `window_days` | 7 jours | Après une semaine intact, un rappel porte sur un panier oublié, et les prix ou le stock ont pu changer |
| `reopen_hours` | 48 heures | Le lien ouvre un panier sans connexion : il fonctionne assez longtemps pour être suivi depuis le courriel, et expire peu après |
| `retention_days` | 90 jours | La LCAP garde le lien de désabonnement actif pendant 60 jours après le message (art. 11(3)), le plancher sous lequel le paquet refuse de descendre ; un mois de plus couvre un clic tardif |

`OrderEndListener` arrête la surveillance au moment d'`OrderPurchased` ou d'`OrderCancelled`, pour qu'aucun rappel ne
suive un achat fait entre deux balayages. `end()` fait de même pour toute autre raison de l'application.

## Écrire le rappel

L'expéditeur reçoit un `Reminder` : le numéro de commande, pour lire les lignes dans l'`OrderRepository` ; l'adresse ;
le jeton de retour au panier et son échéance ; le jeton de désabonnement et son échéance ; la `SenderIdentity` ; et la
langue gardée avec le panier, `null` quand le client n'en a donné aucune. Le message :

- est écrit dans la langue du rappel, celle de l'expéditeur quand elle est `null` ;
- nomme le commerce, donne son adresse postale et un moyen de le joindre (LCAP, art. 6(2)) ;
- porte le lien de désabonnement, facile à trouver et à utiliser (art. 11), et, quand l'expéditeur peut les poser, dans
  les en-têtes `List-Unsubscribe` et `List-Unsubscribe-Post` de la RFC 8058 ;
- porte le lien de retour au panier ;
- n'offre aucun rabais : un rabais pour un panier laissé apprend aux clients à le laisser.

Les jetons font 32 caractères de base 64 sûre pour les URL, montrés seulement dans le rappel.

## Les deux liens

`reopen($token, $now)` donne le numéro de commande du panier à remettre dans la session du visiteur, sans le connecter,
ou `null` pour un jeton inconnu ou expiré, une surveillance terminée, ou une commande qui n'est plus un panier. Il
fonctionne plus d'une fois jusqu'à son échéance, parce que les filtres de courriel ouvrent souvent un lien avant le
client.

`unsubscribe($token, $now)` retire le consentement de l'adresse sur-le-champ — la Loi donne dix jours ouvrables au plus
— et l'enregistre comme `ConsentSource::Unsubscribe`, chaque fois qu'il est suivi. Il fonctionne jusqu'à la purge du
panier rappelé, même une fois le panier acheté. Routez-le en POST, derrière une page de confirmation ou comme le POST en
un clic de la RFC 8058, pour qu'un filtre de courriel qui ouvre le lien ne désabonne personne. Les autres paniers
ouverts de l'adresse prennent fin à leur balayage. Un nouveau consentement ne les garde pas ; seul un panier surveillé
de nouveau après le retrait, avant son balayage, est encore rappelé. Une surveillance terminée ne reprend pas.

## La purge

`purge($now)`, que lance `phil:abandoned-cart:purge`, efface les surveillances devenues inutiles, 1 000 par défaut et 10
000 au plus par appel : celles terminées sans rappel, et celles rappelées depuis plus longtemps que la conservation. Le
registre des consentements est gardé : c'est la preuve. `purgeConsents($now)`, que la même commande lance ensuite dans
la même limite, n'efface l'historique d'une adresse qu'une fois son consentement retiré depuis plus longtemps que
`consent_proof_years`, trois ans par défaut — voir [Demandes sur les renseignements personnels](privacy.md#leffacement).
