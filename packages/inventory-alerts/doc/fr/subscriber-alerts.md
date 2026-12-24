<!-- phil-dev source-sha256=2036b69d5cd909778081817be78f48517d4d3c056e0189b36b2f9d643195780f -->
# Alertes aux abonnés

## S'abonner

Un abonnement ne se fait que sur demande explicite d'un client — un formulaire qu'il remplit avec son adresse —,
jamais à partir d'un compte, d'une commande ou d'une liste d'infolettre.

```php
use Phil\EmailAddress\EmailAddress;
use Phil\InventoryAlerts\Subscription\Price;

$email = EmailAddress::parse($form['email']);

$subscriptions->subscribeBackInStock('MUG-BLUE', $email, $now, locale: $request->getLocale());
$subscriptions->subscribePriceDrop('MUG-BLUE', $email, new Price(1_999, 'CAD'), $now, 'fr-CA'); // at 19.99 CAD or less
```

Une adresse a au plus un abonnement actif par UGS (unité de gestion de stock) et par type. S'abonner de nouveau renvoie
l'abonnement de retour en stock qu'elle a déjà ; un abonnement de baisse de prix garde sa place et prend le nouveau
seuil. L'un et l'autre gardent leur place et prennent la locale de la nouvelle demande quand elle en donne une.

La locale est la langue dans laquelle le client s'est abonné — une étiquette de langue comme `fr` ou `fr-CA`, telle que
l'application nomme ses locales, d'au plus 35 caractères —, et l'alerte est écrite dans cette langue. Un abonnement pris
sans locale, ou avant la 0.1.3, n'en a pas : le notificateur l'écrit dans la langue par défaut de la boutique. Un `Price` est en unités mineures d'une devise ISO 4217, et un prix n'est au seuil ou en dessous que dans la
même devise.

## Vagues

Quand des unités sont reçues, l'application appelle `SubscriberAlerts::restocked()` avec les unités disponibles. La
vague contient les premiers abonnés actifs dans l'ordre où ils se sont abonnés, autant que la `WavePolicy` en donne
pour ces unités :

```text
wave = min(maximum, max(minimum, units × subscribers per unit))
```

Avec la politique par défaut — 2 abonnés par unité, 10 au moins, 500 au plus —, 3 unités préviennent 10 personnes et
1 000 unités en préviennent 500. L'application rappelle plus tard, une fois que les premiers acheteurs ont eu leur
chance, tant qu'il reste des unités et que la dernière vague était `full` ; ceux déjà prévenus ne le sont pas deux
fois. Aucune unité disponible ne prévient personne.

Quand un prix change, `SubscriberAlerts::priceChanged()` prévient les abonnés dont le seuil est au nouveau prix ou
au-dessus, jusqu'au maximum d'une vague ; l'application rappelle aussitôt tant que la vague était `full`.

```php
$wave = $alerts->restocked('MUG-BLUE', available: 3, at: $now);

if (null !== $wave && $wave->full) {
    // Schedule the next wave in an hour if units remain.
}
```

## Seulement une UGS en vente

Avec le `SellableSkus` du catalogue comme quatrième argument, `SubscriberAlerts` ne prévient personne d'une UGS qui
n'est pas en vente — cachée, retirée ou qu'on ne peut pas commander — : `restocked()` et `priceChanged()` renvoient
null sans lire le magasin, et les abonnements restent actifs. L'application rappelle une fois l'UGS offerte, comme elle
le fait après avoir reçu des unités. Sans `SellableSkus`, toute UGS est tenue pour en vente.

```php
$alerts = new SubscriberAlerts($store, $notifier, new WavePolicy(), $sellableSkus);
```

La bibliothèque vérifie de nouveau ce que renvoie le magasin de données — actif, même UGS et même type, seuil atteint
— et le retrie par date d'abonnement puis par identifiant.

## Après l'alerte

`SubscriberNotifier` envoie la vague ; ses abonnements sont ensuite marqués comme notifiés, et ne sont plus actifs. Si
le notificateur lève une exception, rien n'est marqué et la vague est renvoyée au prochain appel. Un abonnement sert
une seule alerte : une fois celle-ci livrée, `Subscriptions::purgeNotified($before)` le supprime, adresse comprise.

## Deux appels en même temps

Deux processus qui reçoivent les mêmes unités, ou une tâche lancée deux fois, ne préviennent jamais quelqu'un deux
fois : les abonnements d'une vague sont **réservés** dans le magasin avant l'envoi, et chaque appel n'envoie que ce qu'il
a réservé. L'autre appel renvoie null, ou une vague plus petite. Pendant l'envoi d'une vague, un appel peut donc renvoyer
null alors que d'autres attendent derrière : rappelez plus tard, comme pour une vague pleine.

Une réservation dure 10 minutes, le cinquième argument de `SubscriberAlerts`, en secondes. Donnez-lui plus que le temps
que prend le notificateur pour sa plus grande vague ; un notificateur qui lève une exception la libère aussitôt.

```php
$alerts = new SubscriberAlerts($store, $notifier, new WavePolicy(), $sellableSkus, reservationSeconds: 1_800);
```

Un processus tué pendant l'envoi laisse sa vague réservée : une fois la réservation échue, l'appel suivant renvoie la
vague, en entier. Un notificateur qui ne doit pas répéter les alertes déjà parties garde les identifiants d'abonnement
qu'il a envoyés : un abonnement sert une seule alerte, son identifiant est donc la clé.

Une vague porte le type, l'UGS, les abonnements et, pour une baisse de prix, le nouveau prix — jamais les unités
restantes. Une alerte dit que l'UGS est de retour ou moins chère ; elle ne presse jamais par une rareté.

## Désabonnement en un clic

Chaque alerte porte un lien de désabonnement avec le jeton de son abonnement :

```php
$token = $subscriptions->unsubscribeToken($subscription);
// https://shop.example/alerts/unsubscribe/{token}, also in the List-Unsubscribe header of the message.

$subscriptions->unsubscribe($token); // deletes the subscription; true for a token this application issued
```

Le jeton est l'identifiant de l'abonnement signé par une empreinte SHA-256 à clé avec la clé de signature remise à
`UnsubscribeTokens` : rien d'autre n'est stocké, et on ne peut pas fabriquer un jeton pour un autre abonnement. Un
lien suivi deux fois ne trouve rien à supprimer et répond quand même vrai. La page qu'ouvre un lien `GET` montre un
bouton qui envoie le jeton par `POST`, pour qu'un analyseur de courriels qui ouvre les liens ne désabonne personne ;
les envois en un clic de la RFC 8058 vont à la même action.
