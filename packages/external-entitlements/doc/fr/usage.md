<!-- phil-dev source-sha256=ff0aa9cb613b07d36f8dcb337d60045a70cf22638c9ddd5d85f670de98e8ca03 -->
# Utilisation

## Associer les niveaux aux fonctions

Une `FeatureMap` dit, pour une source, quelles fonctions chaque niveau accorde, et lesquelles tout soutien qui paie
détient, quel que soit son niveau. Les niveaux sont les identifiants de la plateforme : les identifiants des paliers de
Patreon, lus dans la campagne du créateur, les identifiants de nœud des paliers de GitHub, les identifiants des paliers
d'Open Collective, et le niveau que `KofiPayment::level()` fait d'un nom de palier de Ko-fi. Les sources et les
fonctions sont des clés de lettres minuscules, de chiffres, de points, de deux-points, de tirets et de soulignés, qui
commencent par une lettre.

```php
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\Ledger;

$ledger = new Ledger(
    $store,
    FeatureMap::of('patreon', [
        '10223' => ['early-access'],
        '10224' => ['early-access', 'name-in-credits'],
    ], anyPaid: ['supporters-chat']),
);
```

Un registre prend une table par source. Une adhésion d'une source sans table est refusée.

## Recevoir un webhook

`PatreonWebhook` vérifie la signature du corps brut avant de le lire, puis rend l'adhésion que l'événement rapporte,
ou null pour un événement sur autre chose, comme une publication. Le registre met les droits du membre en accord avec
elle et rend ce qui a changé.

```php
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Patreon\PatreonWebhook;

$webhook = new PatreonWebhook($webhookSecret);

try {
    $membership = $webhook->receive(
        $request->getContent(),
        $request->headers->get(PatreonWebhook::EVENT_HEADER),
        $request->headers->get(PatreonWebhook::SIGNATURE_HEADER),
    );
} catch (RejectedWebhook) {
    return new Response('', 403);
}

foreach (null === $membership ? [] : $ledger->apply($membership, $clock->now()) as $change) {
    // $change->kind is Granted, Extended, Shortened or Ended; $change->after is the entitlement saved.
}
```

Un corps dont la signature concorde mais dont la ressource de membre enfreint l'API de Patreon lève `InvalidPayload`,
avec l'endroit.

`GitHubSponsorsWebhook` s'utilise de la même façon, et `KofiWebhook` prend le champ `data` du formulaire que Ko-fi
envoie. Open Collective ne signe aucun webhook : relisez-le plutôt. La page de chaque plateforme dit comment ses
documents sont lus.

## Comment une adhésion devient des droits

| État | Fonctions de ses niveaux | Fonctions déjà détenues |
|---|---|---|
| `Active` | Détenues jusqu'au prochain paiement, ou sans fin quand il est inconnu ou déjà passé | Celles qui ne sont plus accordées prennent fin maintenant |
| `Lapsed`, `Cancelled` | Détenues jusqu'à la fin de la période payée | Gardées jusqu'à la fin de la période payée ; celles qui ne sont plus accordées gardent la fin qu'elles avaient |
| `Revoked` | Aucune | Prennent fin maintenant |
| `None` | Aucune | Prennent fin maintenant |

Quand une adhésion échue ou annulée ne dit pas quand sa période payée finit, un droit qui a une fin la garde, et un
droit sans fin prend fin maintenant. Une fin déjà détenue n'est jamais avancée par une adhésion qui en dit une plus
proche : un paiement livré en retard, ou deux fois, ne retire rien à la période payée depuis. Seul `Revoked`, un
remboursement, y met fin. Une fonction accordée de nouveau après sa fin recommence, à partir de maintenant.
Un niveau changé à un paiement, comme sur Ko-fi, prend effet avec ce paiement : les fonctions de l'ancien niveau
gardent la fin jusqu'à laquelle elles étaient payées, jamais repoussée par la nouvelle période.

Appliquer deux fois la même adhésion ne change rien la seconde fois.

## Relire une campagne

`Ledger::reconcile()` prend chaque membre d'une source. Il les lit tous avant d'en appliquer un seul : une liste qui
échoue à mi-chemin ne met fin au droit de personne. Un membre gardé dans le magasin et absent de la liste est traité
comme annulé, sans fin de paiement connue.

```php
use Phil\ExternalEntitlements\Exception\SourceUnavailable;
use Phil\ExternalEntitlements\Patreon\PatreonMembers;

$members = new PatreonMembers($httpClient, $creatorAccessToken, $campaignId);

try {
    $changes = $ledger->reconcile('patreon', $members->members(), $clock->now());
} catch (SourceUnavailable) {
    // Patreon did not answer, answered other than 200, or the pages did not end: try again later.
}
```

Le jeton d'accès du créateur exige la portée `campaigns.members`. `GitHubSponsors` et `OpenCollectiveMembers`
relisent GitHub Sponsors et Open Collective de la même façon ; Ko-fi n'a rien à relire, et ses droits prennent fin avec
le mois payé. Lancez la relecture d'une tâche planifiée, par
exemple chaque nuit et une heure après un webhook qui n'a pu être traité.

## Vérifier l'accès

```php
$ledger->has('patreon', $patreonMemberId, 'early-access', $now);
$ledger->features('patreon', $patreonMemberId, $now); // ['early-access', 'supporters-chat']
```

L'application relie ses utilisateurs à leurs identifiants de membre sur chaque plateforme, par exemple quand un
utilisateur se connecte avec Patreon ou GitHub ; pour Ko-fi, l'identifiant de membre est `KofiPayment::memberId()` de
l'adresse courriel de l'utilisateur.
