<!-- phil-dev source-sha256=0ca96a7684d7a5ed7ec06885f3ba27a0523cf5a45ea7f85efbbca5f7f9435eb3 -->
<!-- phil-dev source-sha256=0000 -->
# Sécurité

## Clés

- La clé secrète est lue dans la configuration, `%env(STRIPE_SECRET_KEY)%` venant des secrets de Symfony, et détenue par
  `StripeApi` seul. Elle est envoyée dans l'en-tête `Authorization` à `https://api.stripe.com` et nulle part ailleurs ;
  aucune exception, aucun journal, aucune réponse ne la nomme. Une clé qui n'est pas `sk_…` ou `rk_…` du mode test ou
  production est refusée.
- Une clé restreinte (`rk_…`) limite ce que peut faire une clé divulguée. Le bundle a besoin de l'accès en écriture aux
  PaymentIntents et aux Refunds, aux Checkout Sessions avec Checkout, et aux lecteurs Terminal avec les lecteurs.
- Les secrets de signature des webhooks sont refusés s'ils ne ressemblent pas à `whsec_…`, de sorte qu'une clé secrète
  mise là par erreur soit repérée.
- La caisse ne détient jamais de clé : les lecteurs sont pilotés depuis le serveur.

## Requêtes

Chaque requête passe par phil/safe-http : l'adresse vérifiée, aucune redirection suivie, 30 secondes de silence et une
minute au total au plus, une réponse lue jusqu'à 1 Mio, et les en-têtes bornés. Les identifiants mis dans un chemin sont
d'abord vérifiés comme des identifiants de Stripe du genre attendu, de sorte que rien venant d'une notification ou de
l'appareil d'un terminal n'atteigne un autre chemin.

## Montants

Le montant demandé à Stripe est toujours celui du paiement, ou du prélèvement, jamais un montant tiré d'une requête. Un
remboursement est dans la devise du paiement. Les devises que Stripe compte autrement que dans leurs unités mineures
sont refusées.

## Idempotence

Un paiement démarré deux fois donne un seul PaymentIntent ou une seule session, sous `phil-payment-<id>` ou
`phil-terminal-<id>`. Un remboursement est envoyé sous la clé que lui donne phil/commerce-bundle ou
phil/commerce-pos-bundle, la même à chaque tentative, de sorte qu'un remboursement redemandé soit fait une seule fois.

## Notifications

- Ce bundle ne lit jamais une requête : le corps vient de la route qui l'a reçu, qui le lit par `RequestBody::read()`
  de phil/safe-http jusqu'à un octet au-delà de son plafond et pas plus loin — 1 Mio pour la route des webhooks de
  phil/commerce-bundle, 64 Kio pour la route des terminaux de phil/commerce-pos-bundle.
- La signature est vérifiée sur le corps brut avant que quoi que ce soit le lise, contre chaque secret configuré, avec
  `hash_equals()` ; un corps de plus de 1 Mio, un en-tête de plus de 4 Kio ou de plus de huit signatures est refusé sans
  être lu.
- Un horodatage hors de la tolérance est refusé, de sorte qu'une notification enregistrée ne puisse être renvoyée plus
  tard ; les bundles appliquent chaque identifiant de notification une seule fois, de sorte qu'une notification renvoyée
  dans la tolérance ne change rien.
- Un événement de test est refusé par le site d'une clé de production, et un événement de production par celui d'une clé
  de test.
- Seuls les événements dont le côté a besoin sont lus. Un champ d'un type inattendu se lit comme absent : rien dans le
  corps n'est cru sur sa forme.
- La cible de fuzzing `commerce-stripe-notifications` lit des en-têtes et des corps que personne n'a écrits.

## Journaux

`StripeApi` journalise sur le canal `payment` : un refus en avertissement, un Stripe injoignable en erreur. Chaque
message est un gabarit fixe ; son contexte ne contient que des scalaires — la méthode, le chemin sans sa chaîne de
requête, le statut, le type d'erreur et le code de Stripe, et son identifiant de requête. Aucun paramètre d'une requête,
aucune métadonnée, aucun montant et aucune clé ne sont journalisés.

## Workers

Les services ne gardent aucun état entre deux requêtes : le client HTTP est réinitialisé par `kernel.reset`, et la
passerelle, l'adaptateur de terminal et les lecteurs de notifications ne détiennent que leurs réglages.
