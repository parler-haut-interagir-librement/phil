<!-- phil-dev source-sha256=5f354231a008eed2c95fcd8b7d3b1244f8b144933bcad091ac8354b4e3050ca1 -->
# Utilisation

## Évaluer une soumission

Le service `Phil\FraudSignals\FraudAssessor` lit une soumission avec chaque signal et rend une évaluation : la
décision, celle que donnerait l'application complète des règles, les scores et les constats, chacun avec son code de
raison stable et une phrase en anglais. Construisez la soumission quand la commande est passée ou l'inscription envoyée,
avec les faits que l'application connaît ; un fait manquant fait que ses signaux ne trouvent rien.

```php
use Phil\FraudSignals\{Decision, FraudAssessor, Submission};

final readonly class PlaceOrder
{
    public function __construct(private FraudAssessor $fraud) {}

    public function __invoke(Order $order, Request $request): void
    {
        $assessment = $this->fraud->assess(Submission::order(
            email: $order->email(),
            ip: $request->getClientIp(),
            billingCountry: $order->billingCountry(),
            shippingCountry: $order->shippingCountry(),
            cardCountry: $order->cardCountry(),
            shippingAddress: $order->shippingAddress(),
            paymentFingerprint: $order->paymentFingerprint(),
            cardAttempts: $order->cardAttempts(),
        ));

        match ($assessment->decision) {
            Decision::Accept => $order->confirm(),
            Decision::Review => $order->confirmAndFlag($assessment->reasons()),
            Decision::Hold => $order->holdForReview($assessment->reasons()),
        };
    }
}
```

L'évaluation ne contient aucun fait de la soumission : ses raisons et ses scores peuvent être gardés à côté de la
commande pour la personne qui la revoit. Chaque appel compte la soumission dans les signaux de vélocité : évaluez une
commande une seule fois, quand elle est passée.

## Observer d'abord

`policy.observe` vaut `true` tant que l'application ne le règle pas, et la recette l'écrit aussi : rien n'est retenu ni
mis en revue avant que l'application ait réglé ses scores. Les signaux tournent, comptent et rapportent, la décision
reste `accept`, et un avertissement sur le canal `fraud_signals` nomme les signaux et la décision qu'ils donneraient,
jamais un fait de la soumission. Lisez les avertissements et les évaluations un temps, ajustez les poids et les scores,
puis mettez `observe` à `false`. Pour essayer un nouveau signal ou une nouvelle liste une fois que les autres décident,
nommez-le dans `policy.observing`.

## Les listes

Le bundle ne distribue aucune liste. L'application choisit chacune, selon sa licence, et donne son adresse :

```yaml
phil_fraud_signals:
    signals:
        ip_lists:
            tor: { url: 'https://lists.example/tor-exit-nodes.txt', weight: 10 }
```

`bin/console phil:fraud-signals:fetch-lists` télécharge chaque liste qui a une adresse, la vérifie comme le signal la
lira — 4 Mio au plus, une adresse, un réseau ou un domaine par ligne —, puis remplace son fichier d'un bloc : un worker
lit l'ancienne liste ou la nouvelle, jamais la moitié d'une. Une liste en échec garde son fichier précédent, les autres
sont quand même téléchargées, et la commande se termine en échec. Nommez des signaux pour ne télécharger que leurs
listes : `phil:fraud-signals:fetch-lists ip.tor`. Planifiez la commande aussi souvent que les listes changent, avec cron
ou Symfony Scheduler.

Une liste sans adresse est un fichier que l'application écrit elle-même. Tant que son fichier n'existe pas, une liste
se lit vide, avec un avertissement ; un fichier qui n'est pas une liste est refusé, comme la bibliothèque le refuse.
Une liste est relue quand son fichier change, à la soumission suivante, sans redémarrer les workers : le bundle compare
la date de modification, la taille et l'inode du fichier, et garde chaque version analysée dans `cache.system`, pour
qu'une liste soit analysée une fois par version pour tous les workers et toutes les requêtes.

Une adresse IP présente sur une telle liste est souvent une personne qui protège sa vie privée : gardez un poids faible
à ces signaux, et laissez-les s'ajouter à d'autres signaux plutôt que retenir quelqu'un à eux seuls.
