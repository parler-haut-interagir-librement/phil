<!-- phil-dev source-sha256=d102d29cd20064bb253f2e0d721b3c5e2039df870fe18fa00279d9f1b82d8b6c -->
# Suivi

## Les clics

Quand une campagne compte les clics, chaque lien `http` ou `https` de son corps est remplacé par un lien signé du
bundle, qui redirige vers l'adresse que la campagne garde pour lui — jamais vers une adresse que porte le lien, de sorte
que le bundle n'est pas une redirection ouverte. Les liens de la mise en page, vers la désinscription et vers le centre
de préférences, ne sont jamais suivis.

| `ClickTracking` | Compte |
|---|---|
| `aggregate` | Un total par lien de la campagne. La valeur par défaut : le lien ne nomme aucun destinataire. |
| `per_recipient` | Le total, et les clics de chaque destinataire ; distribue `LinkClicked`, que lit le déclencheur `newsletter.link_clicked` des automatisations. Un choix explicite de la campagne. |
| `off` | Rien : les liens sont laissés tels quels. |

```php
$engagement->clicks($campaignId);              // [link index => clicks]
$engagement->recipientClicks($subscriberId);   // per recipient, when chosen
```

## Les machines

Les analyseurs des fournisseurs de courriel et les aperçus de liens ouvrent les liens avant les personnes. Ils sont
écartés des comptes sans lire d'adresse IP ni d'agent utilisateur :

- une requête `HEAD` ou `OPTIONS` ;
- une requête dont l'en-tête `Sec-Purpose`, `Purpose`, `X-Purpose` ou `X-Moz` dit qu'elle est une prélecture ou un
  aperçu ;
- un clic à moins de `clicks.minimum_seconds`, dix par défaut, de l'envoi du message.

La redirection a lieu quand même, pour qu'un analyseur voie un lien qui fonctionne.

## Ce qui n'est jamais suivi

Aucun message ne porte de pixel espion, et rien n'enregistre l'ouverture d'un message : l'ouverture n'est pas un signal
fiable, et elle regarde le lecteur. Aucun déclencheur des automatisations n'y réagit.

Chaque message, une confirmation comprise, porte le `TrackingHeader` de Symfony Mailer (`X-Track: opens=false;
clicks=false`), qui l'emporte sur la valeur par défaut du fournisseur de courriel et sur `framework.mailer.tracking` :
un fournisseur qui suit par défaut les ouvertures ou les clics n'ajoute aucun pixel et ne réécrit aucun lien, et les
clics d'une campagne qui les compte passent par `ClickTracker` seul. Un transport qui ne connaît aucun réglage de ce
genre, SMTP simple entre autres, envoie l'en-tête sans effet.

## Combien de temps c'est gardé

Ce qui nomme une personne, les messages qui lui sont envoyés et ses clics, est supprimé après 13 mois,
`retention.recipients` ; `null` le garde toujours. La planification `newsletter` le fait chaque heure ; sans le
Scheduler, lancez `phil:newsletter:purge` chaque jour. Ce qui ne nomme personne reste : les totaux des liens, les
raisons de partir et les comptes des [exécutions d'envoi](campaigns.md#les-exécutions-denvoi-et-le-disjoncteur).

Passé ce délai :

- `Campaigns::results()` ne compte plus les envois de la campagne : lisez les comptes de ses exécutions ;
- un lien du message redirige encore et compte dans le total, sans nommer la personne ;
- un rebond qui nomme le message ne change rien ;
- les messages d'une exécution encore en train de les mettre en file restent, sinon sa reprise les enverrait deux fois.
