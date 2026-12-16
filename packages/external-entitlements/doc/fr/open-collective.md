<!-- phil-dev source-sha256=be6e92c69cf5f5df2b65b09e311764505a64bcd97c0a15f82d1f15bd2d0c6efa -->
# Open Collective

Open Collective ne signe aucun de ses webhooks, si bien que l'adaptateur ne les lit pas : un corps de webhook que
n'importe qui pourrait forger ne prouve aucun paiement. L'adaptateur relit le collectif par l'API GraphQL v2 d'Open
Collective ; une application qui reçoit un webhook peut relire à ce moment, plutôt que de se fier à son corps.

## La liste des contributeurs

`OpenCollectiveMembers` lit les contributions reçues par un collectif qui sont récurrentes et actives,
`onlyActiveSubscriptions`, par pages de 100.

| D'une contribution | Lu comme |
|---|---|
| `fromAccount.id` | L'identifiant de membre |
| `tier.id` | Un niveau ; une contribution sans palier ne détient que les fonctions de tout soutien qui paie |
| `nextChargeDate` | La fin de la période payée |
| `frequency` valant `ONETIME` | Laissée de côté : un paiement, pas une adhésion |

Un compte peut financer plusieurs paliers : ses contributions sont d'abord lues en entier, et donnent une seule
adhésion avec chaque niveau, payée jusqu'au plus tardif des prochains paiements. Chaque adhésion est `Active` : une fois
son prochain paiement passé, ses droits restent ouverts jusqu'à la relecture suivante, comme avec Patreon.

```php
use Phil\ExternalEntitlements\OpenCollective\OpenCollectiveMembers;

$changes = $ledger->reconcile('open-collective', new OpenCollectiveMembers($httpClient, 'my-collective', $token)->members(), $now);
```

Les contributions sont publiques, si bien que le jeton personnel est facultatif ; il relève la limite de requêtes et
est envoyé dans `Personal-Token`. La liste ne suit pas les redirections, attend 10 secondes par défaut, s'arrête après
1000 pages, et est indisponible quand Open Collective répond avec des erreurs.
