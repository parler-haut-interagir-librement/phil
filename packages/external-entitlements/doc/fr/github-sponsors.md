<!-- phil-dev source-sha256=113f10834e9692d172c1811507146d2d6e3ca7ca48fadc05512489b9b763cdb3 -->
# GitHub Sponsors

L'adaptateur lit le webhook `sponsorship` et l'API GraphQL de GitHub. Le membre est l'identifiant numérique du
commanditaire, un utilisateur ou une organisation, et le niveau l'identifiant de nœud du palier.

## Un webhook de commandite

`GitHubSponsorship` lit le contenu d'un événement `sponsorship`.

| `action` | Lu comme |
|---|---|
| `created`, `edited`, `tier_changed` | `Active`, avec le palier comme niveau et sans fin connue |
| `pending_cancellation` | `Cancelled`, la période payée finissant à `effective_date` |
| `cancelled` | `Cancelled`, sans fin connue |
| `pending_tier_change`, toute autre | Aucun changement : null |

GitHub renouvelle une commandite mensuelle jusqu'à son annulation, si bien qu'une commandite active tient sans fin.
Une annulation est annoncée pour la prochaine date de facturation : les fonctions tiennent jusque-là, et l'annulation
elle-même, quand elle arrive, ne change rien de plus. Une baisse de palier annoncée pour la prochaine date de
facturation ne change rien tant que GitHub n'envoie pas `tier_changed` ; une hausse arrive comme `tier_changed`
sur-le-champ. Une commandite d'un palier unique, `is_one_time`, est un paiement, pas une adhésion : null.

## Le webhook

GitHub signe le corps brut avec le secret du webhook, en HMAC-SHA256 hexadécimal après `sha256=`, dans
`x-hub-signature-256`, et nomme l'événement dans `X-GitHub-Event`. `GitHubSponsorsWebhook` compare la signature en
temps constant avant de lire le corps ; un événement autre que `sponsorship`, comme `ping`, est ignoré une fois signé.

```php
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsorsWebhook;

$membership = new GitHubSponsorsWebhook($webhookSecret)->receive(
    $request->getContent(),
    $request->headers->get(GitHubSponsorsWebhook::EVENT_HEADER),
    $request->headers->get(GitHubSponsorsWebhook::SIGNATURE_HEADER),
);
```

Ajoutez le webhook depuis le tableau de bord des commandites du compte commandité, avec un secret et le type de
contenu `application/json`.

## La liste des commanditaires

`GitHubSponsors` lit chaque commandite active d'un utilisateur ou d'une organisation par `sponsorshipsAsMaintainer`,
les privées comprises, par pages de 100, et laisse de côté les commandites uniques. Chaque commanditaire est actif sans
fin connue ; `Ledger::reconcile()` met fin aux droits d'un commanditaire qui n'est plus listé.

```php
use Phil\ExternalEntitlements\GitHubSponsors\GitHubSponsors;

$changes = $ledger->reconcile('github-sponsors', new GitHubSponsors($httpClient, $token, 'ph-il')->members(), $now);
```

Le jeton est celui du mainteneur, ou d'un propriétaire de l'organisation, pour que les commandites privées soient
listées. La liste ne suit pas les redirections, attend 10 secondes par défaut, s'arrête après 1000 pages, et est
indisponible quand GitHub répond avec des erreurs ou ne connaît pas l'identifiant.

Une relecture liste comme actif un commanditaire dont l'annulation est annoncée, ce qui retire la fin que l'annonce
avait donnée : les droits prennent alors fin à l'arrivée de l'annulation, ou à la relecture qui ne les liste plus.
