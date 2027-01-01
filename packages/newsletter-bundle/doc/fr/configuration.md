<!-- phil-dev source-sha256=565ffd4164fa81d03f616421f284c65b6d03c2e3eb0a27d77d3328348d45d7f0 -->
# Configuration

La configuration du bundle se trouve sous `phil_newsletter` :

```yaml
# config/packages/phil_newsletter.yaml
phil_newsletter:
    secret: '%env(NEWSLETTER_SECRET)%'
    connection: doctrine.dbal.default_connection
    check_mail_domain: true
    site: default
    sites:
        default: { base_url: 'https://example.com' }
    default_profile: news
    profiles:
        news:
            from: 'news@example.com'
            from_name: 'Example'
            reply_to: 'hello@example.com'
            identity: { name: 'Example Inc.', mailing_address: '1 Main Street, Montréal QC H2X 1Y4', contact: 'hello@example.com' }
            transport: newsletter
            unsubscribe_mailbox: 'leave@example.com'
            window: { days: [1, 2, 3, 4, 5], from: '09:00', until: '17:00', timezone: 'America/Toronto' }
            daily_cap: 5000
            rate: 120
            domain_rates: { gmail.com: 60, outlook.com: 60 }
            authentication: { dkim_selectors: [s1, s2], spf_includes: ['_spf.provider.example'], return_path: 'bounces.example.com' }
    clicks:
        minimum_seconds: 10
    bounces:
        soft_threshold: 3
        verp: { local_part: bounces, domain: 'example.com', separator: '+' }
        imap: { host: 'imap.example.com', port: 993, user: 'bounces@example.com', password: '%env(BOUNCES_PASSWORD)%', folder: INBOX, delete: false }
        remote_event_consumers: [mail_provider]
    rate_limiter_storage: cache.rate_limiter
    subscription:
        rate_limit:             # "rate_limit: false" turns the limits off
            per_ip: { limit: 10, interval: '1 hour' }
            per_address: { limit: 5, interval: '1 hour' }
            resend_delay: '5 minutes'
    confirmation:
        link_lifetime: '7 days'
        expire_after: '30 days'
    retention:
        recipients: '13 months'
        ended: '30 days'
    inactivity:          # off unless it is there
        ask_after: '18 months'
        stop_after: '30 days'
    consent:
        form_version: '2026-12'
        proof_years: 3
    webhooks:
        crm: { url: 'https://crm.example.com/hooks/newsletter', events: [confirmed, unsubscribed] }
    render_budget:
        max_value_bytes: 1048576
        max_total_bytes: 16777216
        max_loop_items: 10000
    preview_role: ROLE_EDITOR
    approval:
        required: true
        role: ROLE_NEWSLETTER_APPROVER
        four_eyes: true
    circuit_breaker:            # "circuit_breaker: false" turns it off
        minimum: 100
        transport_failure_rate: 10
        bounce_rate: 5
        complaint_rate: 0.3
    before_sending:             # "before_sending: false" turns it off
        authentication: true
        complaint_rate: 0.3
        complaint_minimum: 100
        complaint_days: 30
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `secret` | `%kernel.secret%` | La clé des liens signés, des étiquettes VERP et des empreintes de suppression : au moins 16 octets, jamais un substitut qui commence par `change-me` ou `changeme`. Les clés des étiquettes VERP et des empreintes de suppression sont dérivées de sa valeur à l'exécution, une variable d'environnement comprise. Avant de la changer, voir [Changer le secret](#changer-le-secret). |
| `previous_secrets` | `[]` | Les clés que `secret` a remplacées, la plus récente d'abord, sept au plus : ce qui a été signé ou haché sous elles se lit encore. |
| `previous_links` | `true` | Si les liens et les adresses de retour signés sous `previous_secrets` marchent encore ; `false` quand l'une d'elles a fui. |
| `connection` | `doctrine.dbal.default_connection` | La connexion DBAL des tables. |
| `check_mail_domain` | `true` | Si le worker qui envoie la confirmation d'une double confirmation demande d'abord au DNS que le domaine de l'adresse reçoit du courriel, et refuse l'abonnement sinon ; la requête n'attend jamais le DNS. |
| `site` | `default` | Le site d'une application autonome. |
| `sites.<key>.base_url` | — | L'adresse de base de chaque site, avant les chemins des liens dans les messages. La liste d'un site qui n'en a pas est refusée, par `SiteWithoutBaseUrl` : l'hôte du routeur ne sert jamais. Voir [Les sites](subscriptions.md#les-sites). |
| `default_profile` | `default` | Le profil d'une liste sans profil propre, et d'un gabarit envoyé seul. |
| `profiles.<name>` | un profil `default` de `newsletter@example.com` | Les profils d'expéditeur. Voir [Campagnes](campaigns.md#les-profils-dexpéditeur). |
| `clicks.minimum_seconds` | `10` | Un clic aussi proche de l'envoi de son message est celui d'une machine, non compté. |
| `bounces.soft_threshold` | `3` | Le nombre de rebonds souples d'affilée après lequel une adresse compte comme ayant rebondi. |
| `bounces.verp` | désactivé | Le chemin de retour signé de chaque message, pour qu'un rebond nomme son envoi. |
| `bounces.imap` | désactivé | La boîte des rebonds, lue en TLS implicite (port 993, RFC 8314 ; pas de STARTTLS) toutes les cinq minutes. Acceptée sans `bounces.verp`, mais ses rapports ne changent alors aucun abonné, et `phil:newsletter:fetch-bounces` en avertit. |
| `bounces.remote_event_consumers` | `[]` | Les noms de route des webhooks des fournisseurs de courriel dont le bundle consomme les événements ; un nom seul est accepté, ici ou sous `remote_event_consumer`. Voir [Les webhooks des fournisseurs](bounces.md#les-webhooks-des-fournisseurs). |
| `rate_limiter_storage` | `cache.rate_limiter` | Le groupe de cache où le rythme et les limites du formulaire d'abonnement sont comptés ; partagé par chaque *worker* et chaque serveur Web. |
| `subscription.rate_limit.enabled` | `true` | Limite le formulaire d'abonnement public et les confirmations d'une double confirmation ; `rate_limit: false` désactive les limites. Voir [Les limites du formulaire](subscriptions.md#les-limites-du-formulaire). |
| `subscription.rate_limit.per_ip.limit`, `.interval` | `10`, `1 hour` | Les abonnements par adresse de client, ou par réseau IPv6 /64, dans chaque intervalle. |
| `subscription.rate_limit.per_address.limit`, `.interval` | `5`, `1 hour` | Les abonnements par adresse saisie, sur chaque site, abonnée ou non, dans chaque intervalle. |
| `subscription.rate_limit.resend_delay` | `5 minutes` | Le délai avant qu'une autre confirmation de la même liste soit envoyée au même abonné. |
| `confirmation.link_lifetime` | `7 days` | Combien de temps le lien de la confirmation marche. |
| `confirmation.expire_after` | `30 days` | Combien de temps une inscription que personne ne confirme est gardée, au moins aussi longtemps que `link_lifetime` ; `null` pour toujours. Voir [Les listes et les abonnés](subscriptions.md#les-listes-et-les-abonnés). |
| `retention.recipients` | `13 months` | Combien de temps les messages envoyés à chaque personne et ses clics sont gardés ; `null` pour toujours. Voir [Combien de temps c'est gardé](tracking.md#combien-de-temps-cest-gardé). |
| `retention.ended` | `null` | Combien de temps un abonnement est gardé une fois la liste quittée, avec l'adresse de la personne quand elle n'en a pas d'autre ; `null` pour toujours. La preuve du consentement reste. Voir [Les listes et les abonnés](subscriptions.md#les-listes-et-les-abonnés). |
| `inactivity` | éteint | Demande une fois à toute personne qui n'a rien fait depuis longtemps si elle reste, puis met fin aux abonnements de celles qui ne répondent pas. Voir [Les abonnés silencieux](subscriptions.md#les-abonnés-silencieux). |
| `inactivity.ask_after` | `12 months` | Combien de temps sans une action avant de le demander. |
| `inactivity.stop_after` | `30 days` | Combien de temps la personne a pour répondre, une fois le message parti. |
| `consent.form_version` | `1` | La version du formulaire gardée avec chaque consentement, 64 caractères au plus : changez-la quand le texte ou le gabarit d'une page change. Voir [La preuve du consentement](subscriptions.md#la-preuve-du-consentement). |
| `consent.proof_years` | `3` | Combien d'années la preuve d'un consentement est gardée après son retrait, de 3 à 10. |
| `webhooks.<name>` | aucun | Les récepteurs des événements d'audience ; un `events` vide les envoie tous. Exige `phil/standard-webhooks-bundle`. |
| `render_budget.max_value_bytes` | `1048576` (1 Mio) | Les octets de chaque chaîne que produit un rendu de gabarit. Voir [Les gabarits des administrateurs et des membres](campaigns.md#les-gabarits-des-administrateurs-et-des-membres). |
| `render_budget.max_total_bytes` | `16777216` (16 Mio) | Les octets de toutes les chaînes d'un rendu ensemble. |
| `render_budget.max_loop_items` | `10000` | Les éléments que parcourent toutes les boucles d'un rendu ensemble. |
| `preview_role` | `ROLE_ADMIN` | Le rôle auquel répond l'aperçu de l'éditeur. |
| `approval.required` | `true` | Si une campagne n'est envoyée, ou démarrée à son heure, qu'une fois approuvée. Voir [Approbation](campaigns.md#approbation). |
| `approval.role` | `ROLE_NEWSLETTER_APPROVER` | Le rôle qui approuve les campagnes. |
| `approval.four_eyes` | `false` | Si l'approbateur doit être quelqu'un qui n'a ni écrit ni modifié la campagne. |
| `circuit_breaker.enabled` | `true` | Met en pause une exécution d'envoi dont les échecs de transport, les rebonds ou les plaintes montent ; `circuit_breaker: false` le désactive. Voir [Les exécutions d'envoi et le disjoncteur](campaigns.md#les-exécutions-denvoi-et-le-disjoncteur). |
| `circuit_breaker.minimum` | `100` | Les messages tentés, depuis le démarrage ou la reprise de l'exécution, avant que les parts soient lues. |
| `circuit_breaker.transport_failure_rate` | `10` | La part des tentatives que le transport de courriel a refusées, en pourcentage, au-delà de laquelle l'exécution se met en pause. |
| `circuit_breaker.bounce_rate` | `5` | La part des messages envoyés qui ont rebondi, en pourcentage, au-delà de laquelle l'exécution se met en pause. |
| `circuit_breaker.complaint_rate` | `0.3` | La part des messages envoyés signalés comme pourriel, en pourcentage, au-delà de laquelle l'exécution se met en pause. |
| `before_sending.enabled` | `true` | Met en pause l'exécution d'une campagne avant son premier message quand son profil d'expéditeur ne peut pas envoyer ; `before_sending: false` le désactive. Voir [Le contrôle avant envoi](campaigns.md#le-contrôle-avant-envoi). |
| `before_sending.authentication` | `true` | Si le SPF, le DKIM et le DMARC du profil, lus dans le DNS, doivent réussir et s'aligner. Une confirmation ou un gabarit envoyé seul part quand même, avec un avertissement dans le journal. |
| `before_sending.complaint_rate` | `0.3` | La part des messages récents du profil signalés comme pourriel, en pourcentage, au-delà de laquelle il est bloqué. |
| `before_sending.complaint_minimum` | `100` | Les messages récents envoyés avant que cette part soit lue. |
| `before_sending.complaint_days` | `30` | Sur combien de jours les exécutions d'envoi sont lues. |

Chaque profil :

| Clé | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `from`, `from_name` | — , `''` | L'expéditeur. |
| `identity.name`, `.mailing_address`, `.contact` | — | Qui envoie : le nom sous lequel il fait affaire, son adresse postale, et un numéro de téléphone, une adresse courriel ou une adresse web où le joindre, 500 caractères au plus chacun. Sans les trois, le profil n'envoie rien. Voir [L'identification de l'expéditeur](campaigns.md#lidentification-de-lexpéditeur). |
| `reply_to` | `null` | L'adresse de réponse. |
| `transport` | `null` | Un transport de `framework.mailer.transports`, choisi avec `X-Transport` ; sinon le transport par défaut. |
| `unsubscribe_mailbox` | `null` | Une adresse ajoutée à `List-Unsubscribe` comme `mailto:`. |
| `window` | tous les jours, toute la journée, UTC | Les jours (1 pour lundi à 7) et les heures d'envoi des messages. |
| `daily_cap` | `null` | Le plus grand nombre de messages envoyés en une journée. |
| `rate` | `120` | Messages par minute vers un domaine de destinataire. |
| `domain_rates` | aucun | Messages par minute vers les domaines nommés. |
| `authentication.dkim_selectors` | aucun | Les sélecteurs avec lesquels le transport signe, sans `._domainkey` ; sans aucun, `before_sending.authentication` bloque le profil. |
| `authentication.spf_includes` | aucun | Les domaines que l'enregistrement SPF inclut, comme celui du fournisseur. |
| `authentication.return_path` | le domaine de `bounces.verp` quand il est activé, sinon celui de `from` | Le domaine où vont les rebonds, quand le fournisseur le réécrit. |

## Changer le secret

```yaml
phil_newsletter:
    secret: '%env(NEWSLETTER_SECRET)%'
    previous_secrets: ['%env(NEWSLETTER_FORMER_SECRET)%']
```

Mettez la nouvelle valeur dans `secret` et l'ancienne en tête de `previous_secrets` : les liens et les adresses de
retour des messages envoyés marchent encore, les adresses supprimées le restent et les preuves de consentement se
retrouvent. Sans elle, un nouveau secret casse tous les liens de désinscription, et laisse l'infolettre écrire de
nouveau à une adresse effacée qui avait porté plainte. Gardez-y l'ancienne valeur aussi longtemps que des adresses
supprimées : l'empreinte d'une adresse effacée ne se refait pas sans l'adresse.

**Quand l'ancien secret a fui**, qui le détient peut signer des liens et des adresses de retour : réglez
`previous_links: false`, qui les refuse et garde le reste. Les liens de désinscription déjà envoyés cessent alors de
marcher.

Les comptes des [limites du formulaire](subscriptions.md#les-limites-du-formulaire) repartent de zéro. Si le secret a
déjà changé, remettre l'ancienne valeur dans `previous_secrets` retrouve les suppressions et les preuves.

## Le plafond du fournisseur

Le rythme d'un profil, `rate` et `domain_rates`, ménage la réputation de l'expéditeur auprès de chaque domaine de
destinataire, et `daily_cap` borne un profil. Ni l'un ni l'autre ne voit les autres expéditeurs du même compte chez le
fournisseur : les notifications, les reçus ou les courriels de compte de l'application partent par le même transport de
Mailer. Le plafond de ce compte se pose sur le transport lui-même, avec la clé `rate_limiter` d'un transport de Mailer,
qui nomme un limiteur de `framework.rate_limiter` et que partagent tous les paquets qui envoient par lui :

```yaml
framework:
    rate_limiter:
        mail_provider:
            policy: sliding_window
            limit: 600
            interval: '1 minute'
    mailer:
        transports:
            newsletter:
                dsn: '%env(NEWSLETTER_MAILER_DSN)%'
                rate_limiter: mail_provider
```

Les deux se complètent : le profil règle le rythme de chaque domaine, le transport garde le compte entier sous la limite
de son fournisseur. Un message que le limiteur du transport refuse est renvoyé dès que ce limiteur le permet ; ce n'est
ni un échec de son envoi ni un échec que le disjoncteur compte. Une confirmation de double adhésion est retentée par
Messenger après le délai du limiteur, quelle que soit la stratégie de nouvelle tentative de son transport.
