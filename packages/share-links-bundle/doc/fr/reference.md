<!-- phil-dev source-sha256=f5255825982a3d20bd8497bc6e5b0bf7315560704e7b5821b09fe1b5886c098a -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ShareLinksBundle\PhilShareLinksBundle` | Le bundle : sa configuration `phil_share_links`, ses services et les limiteurs des formulaires de mot de passe et d'abonnement. |
| `Phil\ShareLinksBundle\Application\Port\SharedPages` | La page en lecture seule d'une ressource partagée, propre à l'application. |
| `Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached` | Émis une fois quand un lien atteint son seuil d'alerte. |
| `Phil\ShareLinksBundle\Application\Port\SubscriptionStore` | Où sont gardés les abonnements des lecteurs. |
| `Phil\ShareLinksBundle\Application\Subscription\Subscription` | L'abonnement d'un lecteur aux changements de ce qu'un lien partage. |
| `Phil\ShareLinksBundle\Application\Subscription\SubscriptionStatus` | En attente, confirmé ou arrêté. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinkTables` | Les quatre tables, ajoutées à un schéma. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalSubscriptionStore` | Les abonnements dans Doctrine DBAL. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalShareLinkStore` | Les liens dans Doctrine DBAL. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalVisitStore` | Les ouvertures dans Doctrine DBAL, par lien, jour et empreinte. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\DbalDailySalts` | Le sel du jour dans Doctrine DBAL, les anciens effacés. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinksSchemaListener` | Ajoute les tables au schéma que l'ORM génère pour leur connexion. |
| `Phil\ShareLinksBundle\Infrastructure\EventDispatcher\DispatchingThresholdListener` | Émet l'alerte d'un lien comme événement. |
| `Phil\ShareLinksBundle\Infrastructure\Http\ShareController` | Ouvre un lien, demande son mot de passe, ou dit pourquoi il ne s'ouvre pas. |
| `Phil\ShareLinksBundle\Infrastructure\Http\ManageController` | La page qui liste, crée et révoque les liens d'une ressource. |
| `Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress` | Le segment de chemin d'un lien : son préfixe lisible et son jeton. |
| `Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie` | Garde le mot de passe d'un lien scellé dans un témoin. |
| `Phil\ShareLinksBundle\Infrastructure\Http\SharedPageHeaders` | Envoie les en-têtes d'une page partagée sur les routes du bundle. |
| `Phil\ShareLinksBundle\Infrastructure\Http\Pages` | Rend les gabarits du bundle avec leur mise en page. |
| `Phil\ShareLinksBundle\Infrastructure\Http\SubscriptionController` | Les pages d'un abonnement : s'abonner, confirmer, arrêter. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\Subscriptions` | Abonne, confirme et arrête ; avertit les lecteurs d'un changement par `changed()`. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionMailer` | Les courriels d'un abonnement : sa confirmation et chaque changement. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\SubscriptionSeal` | Scelle le jeton d'un abonnement avec l'adresse de son lien. |
| `Phil\ShareLinksBundle\Infrastructure\Subscription\InMemorySubscriptionStore` | Les abonnements en mémoire, pour les tests. |
