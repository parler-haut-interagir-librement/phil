<!-- phil-dev source-sha256=1aa050146176857288197969f3e334350d531e0dfe873f31714ff60faa28bbb2 -->
# Renouvellement des jetons

`refresh.enabled` renouvelle le jeton d'accès avant son expiration, pour une application qui appelle une API au nom de
l'utilisateur. Demandez au fournisseur un jeton de renouvellement, d'habitude avec la portée `offline_access`.

## Le problème

Un fournisseur qui remplace les jetons de renouvellement considère qu'un jeton présenté deux fois a été volé, et révoque
la famille. Deux requêtes de la même session, envoyées ensemble à l'expiration du jeton d'accès, feraient exactement
cela. Un gestionnaire de session qui verrouille la session l'empêche, mais tous les gestionnaires ne verrouillent pas,
et une requête qui a lu la session avant le remplacement détient encore l'ancien jeton.

## Ce que fait le bundle

L'écouteur remplace l'écouteur natif sur le pare-feu. Quand une requête trouve son jeton d'accès à moins de
`refresh.leeway` secondes de son expiration :

1. Elle prend un verrou nommé d'après son jeton de renouvellement, en attendant jusqu'à `refresh.wait_timeout` secondes.
2. Si une autre requête a déjà utilisé ce jeton, elle applique le résultat publié et n'appelle rien.
3. Sinon, elle publie un résultat en attente, renouvelle, et publie le résultat avant de libérer le verrou. Quand la
   réserve ne garde pas le résultat en attente — son `save()` répond `false` —, le fournisseur n'est pas appelé et les
   jetons restent tels quels.

| Résultat | Effet sur chaque requête qui détient le jeton |
|---|---|
| Remplacé | Les nouveaux jetons sont appliqués à la session |
| Refusé par le fournisseur (`invalid_grant`) | Toute la session locale est invalidée, et `RefreshTokenRejected` le signale |
| Le fournisseur n'a sûrement pas traité l'appel : son document de découverte est illisible, la connexion ne s'est jamais ouverte, ou il a répondu `429` | Les jetons restent, et la prochaine tentative vient après 5 secondes |
| En attente : une requête renouvelle les jetons, ou le résultat s'est perdu | Les jetons restent, et le jeton de renouvellement n'est pas présenté tant que dure le résultat en attente, `refresh.outcome_ttl` secondes |

Tout autre échec est incertain : après un délai dépassé, une erreur du serveur ou un jeton d'identité impossible à
vérifier, le fournisseur a pu remplacer les jetons. Le résultat reste en attente, et la requête qui a appelé retire de
sa session le jeton de renouvellement. Le jeton d'accès sert jusqu'à son expiration, puis l'application demande une
nouvelle connexion : cela coûte moins qu'un jeton présenté deux fois, qui révoque la famille et met fin à la session.

Un cas demeure : quand le processus meurt pendant l'appel, la session garde son jeton de renouvellement, et le présente
de nouveau une fois le résultat en attente expiré.

Une requête qui renonce à attendre le verrou garde ses jetons et réessaie à sa requête suivante.

`TokensRefreshed` et `RefreshTokenRejected` sont distribués en dernier, une fois le résultat publié, appliqué à la
session et le verrou libéré. Un abonné qui lève une exception ne peut pas faire perdre des jetons que le fournisseur a
déjà remplacés : son exception parvient à l'appelant, comme pour tout autre événement du bundle, mais chaque requête qui
détient l'ancien jeton trouve toujours le résultat.

Les résultats vivent dans une réserve de cache pendant `refresh.outcome_ttl` secondes, chiffrés avec une clé dérivée du
jeton de renouvellement auquel ils répondent. La réserve seule ne révèle rien, et il n'y a aucune clé à gérer.

## Réglages

Gardez `lock_ttl` au-dessus du délai d'expiration du client HTTP, pour qu'un verrou ne puisse pas expirer pendant un
appel au fournisseur. Gardez `outcome_ttl` au-dessus de la plus longue requête que sert l'application : une requête
commencée avant le remplacement, qui écrit sa session après, laisse l'ancien jeton derrière elle, et la requête suivante
doit encore trouver le résultat.

## Durée de vie des verrous

Le verrou de renouvellement est tenu pendant l'appel au fournisseur, la seule étape qui peut durer : `lock_ttl`, 30
secondes par défaut, est dimensionné au-dessus du délai d'expiration du client HTTP pour cette raison. Si un appel le
dépasse malgré tout, le résultat en attente publié avant l'appel empêche que le jeton de renouvellement soit présenté
deux fois : la requête qui prend le verrou expiré trouve le résultat en attente, laisse ses jetons tels quels et
n'appelle pas le fournisseur. Le résultat en attente dure `outcome_ttl` secondes : gardez donc aussi `outcome_ttl`
au-dessus de `lock_ttl`, ce que font les valeurs par défaut, 120 et 30.

La garde contre la rediffusion des jetons de déconnexion tient son verrou, cinq secondes, pour une lecture et une
écriture de la réserve. Elle renouvelle le verrou et vérifie qu'il est toujours le sien avant l'écriture : une lecture
qui a dépassé le verrou, ou un stockage de verrous qui ne peut pas le confirmer, fait refuser la revendication, de sorte
qu'un jeton de déconnexion est refusé plutôt qu'accepté deux fois, et que le fournisseur le livre de nouveau plus tard.
Donnez à la réserve un délai d'expiration bien en dessous de cinq secondes.
