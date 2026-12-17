<!-- phil-dev source-sha256=0eca97f3ffc0b8dbede63668a7b15a41da9664219db827492c44a8febb0c165f -->
# Installation

```sh
composer require phil/inbound-mail-bundle
```

La recette Flex enregistre le bundle et écrit `config/packages/phil_inbound_mail.yaml`, avec la clé `inbound-mail`
et ses serveurs de confiance et ses routes en commentaire. Sans Flex, enregistrez le bundle dans `config/bundles.php` :

```php
Phil\InboundMailBundle\PhilInboundMailBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou plus récent avec sodium, Symfony 8.2.2 ou plus récent avec son composant KeyManagement,
phil/mime-reader et phil/upload-scan. L'entrée par relais demande aussi symfony/webhook et phil/safe-http :

```sh
composer require symfony/webhook phil/safe-http
```

## La clé qui scelle les messages bruts

Les messages bruts sont gardés scellés par défaut, sous une clé maîtresse du composant KeyManagement. Enregistrez le
bundle du composant, donnez-lui un client qui détient la clé, et nommez la clé :

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    store:
        key: inbound-mail
```

Sans `store.key`, le conteneur s'arrête et le dit ; `store.encrypt: false` garde les messages en clair, ce que seul un
test devrait faire.

## Les serveurs de confiance

Mettez dans `trusted_servers` les identifiants de service d'authentification que vos serveurs de réception écrivent au
début d'`Authentication-Results` — `mx.example.org` dans `Authentication-Results: mx.example.org; dkim=pass …`. Ces
serveurs doivent retirer, des messages qu'ils acceptent, chaque champ `Authentication-Results` qui revendique leur
identifiant : n'importe qui peut écrire un tel champ, et la RFC 8601 demande au serveur de réception de jeter les champs
contrefaits. Postfix avec OpenDKIM et OpenDMARC, et Rspamd, le font. Sans serveur de confiance, aucun message n'est
authentifié et chaque message est retenu.

## Le tube d'un serveur de courrier

Le serveur de courrier remet chaque message à la console, avec son destinataire d'enveloppe. Avec Postfix, dans
`master.cf` :

```text
inbound unix - n n - - pipe
  flags=FR user=app argv=/srv/app/bin/console phil:inbound-mail:receive --recipient=${recipient}
```

puis, dans `main.cf`, envoyez-lui le domaine : `transport_maps = hash:/etc/postfix/transport` avec
`example.org inbound:`. La commande répond dans les codes de `sysexits.h` : Postfix renvoie à l'expéditeur un message
sans route (67) et réessaie plus tard après un échec du magasin ou d'un traitement (75).

## Un relais qui poste

Un relais — un serveur de courrier à vous, une fonction derrière un fournisseur — poste chaque message à la route du
composant Webhook de Symfony, signé. Déclarez l'analyseur dans l'acheminement du composant :

```yaml
# config/packages/webhook.yaml
framework:
    webhook:
        routing:
            phil_inbound_mail:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\RawMimeRequestParser
                secret: '%env(INBOUND_MAIL_WEBHOOK_SECRET)%'
```

et importez les routes du composant (`/webhook/{type}`). La requête qu'envoie le relais est décrite dans
[Recevoir du courrier](receiving.md#un-relais-qui-poste).

## Le webhook d'un fournisseur

Déclarez l'analyseur du fournisseur sous son nom de webhook, son secret tel que le dit
[Recevoir du courrier](receiving.md#les-webhooks-des-fournisseurs), et pointez le fournisseur sur `/webhook/<nom>` :

```yaml
framework:
    webhook:
        routing:
            phil_inbound_mail_postmark:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\PostmarkRequestParser
                secret: '%env(POSTMARK_INBOUND_CREDENTIALS)%' # the user:password of the URL
            phil_inbound_mail_mailgun_mime:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\MailgunRequestParser
                secret: '%env(MAILGUN_WEBHOOK_SIGNING_KEY)%'
            phil_inbound_mail_ses:
                service: Phil\InboundMailBundle\Infrastructure\Webhook\SesRequestParser
                secret: 'arn:aws:sns:us-east-1:123456789012:inbound-mail'
```

L'analyseur de SES demande `webhook.ses.enabled`, un client HTTP et openssl.

## Une boîte IMAP

Avec `imap`, lancez `phil:inbound-mail:fetch` chaque minute, par cron ou par un horaire du Scheduler de Symfony. Un
message dont le traitement a échoué reste non traité : `phil:inbound-mail:replay --unprocessed` reprend ceux de plus de
15 minutes.

## Chaque jour

`phil:inbound-mail:incinerate` retire les messages bruts plus vieux que la rétention : lancez-la une fois par jour,
par cron ou par un horaire du Scheduler de Symfony.
