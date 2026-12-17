<!-- phil-dev source-sha256=846a1be75e20b3e83baf4372b9e41024fcad453a4a131365a1009dc03593918d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ShareLinksBundle\PhilShareLinksBundle` | Le bundle : sa configuration `phil_share_links`, ses services et le limiteur du formulaire de mot de passe. |
| `Phil\ShareLinksBundle\Application\Port\SharedPages` | La page en lecture seule d'une ressource partagée, propre à l'application. |
| `Phil\ShareLinksBundle\Application\Event\ShareLinkThresholdReached` | Émis une fois quand un lien atteint son seuil d'alerte. |
| `Phil\ShareLinksBundle\Infrastructure\Doctrine\ShareLinkTables` | Les trois tables, ajoutées à un schéma. |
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
