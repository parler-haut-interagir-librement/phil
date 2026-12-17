<!-- phil-dev source-sha256=664dbdf2236c673ef581a04decf16d5d599229acfb4b76d4276e5274aceb0a68 -->
# Configuration

La configuration du bundle vit sous `phil_wiki` :

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: App\Wiki\CoursePolicy
    moderators: []
    levels:
        names: [book, chapter, page]
        max_depth: 4
    coalesce_seconds: 300
    skipped_block_types: [code, raw]
    page_urls: null
    routes:
        page: app_wiki_page
        create: app_wiki_create
    stand_in: former-member
    edit_lock:
        enabled: true
        prefix: 'wiki-page:'
        next: null
    page_protection:
        enabled: true
        decider: Phil\PageProtection\ProtectionDecider
        viewers: null
    audit:
        enabled: true
        segment: wiki
    privacy:
        enabled: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les pages sont gardées : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, un `WikiPolicyInterface`, qui décide qui lit, crée, modifie, déplace, supprime et protège. À null, tout le monde lit, chaque membre crée et modifie, et les modérateurs ci-dessous font le reste. |
| `moderators` | `[]` | Les membres qui modifient les pages protégées, déplacent, suppriment et protègent les pages quand aucune politique n'est nommée. |
| `levels.names` | `[]` | Le nom de chaque profondeur depuis le haut. Une page plus profonde que les noms n'a pas de nom de niveau. |
| `levels.max_depth` | `8` | La plus grande profondeur d'une page, de 0 (un wiki plat) à 32. Il n'y a pas plus de noms que `max_depth + 1`. |
| `coalesce_seconds` | `300` | La fenêtre, de 0 à 3 600 secondes, où les enregistrements automatiques d'un auteur modifient sa dernière révision ; 0 ajoute une révision à chaque enregistrement automatique. |
| `skipped_block_types` | `[code, raw]` | Les types de blocs dont le texte ne porte aucun lien et n'est jamais lié. |
| `page_urls` | `null` | Le service, un `PageUrlsInterface`, qui donne les adresses des pages au rendu des liens. |
| `routes.page`, `routes.create` | `null` | Les routes d'une page (paramètres `wiki` et `slug`) et de la création d'une page manquante (paramètres `wiki` et `title`), nommées ensemble. Elles donnent ses adresses au rendu des liens quand `page_urls` est null. |
| `stand_in` | `former-member` | Le membre à qui passent les révisions d'un compte effacé. |
| `edit_lock.enabled` | `false` | Enregistre `WikiBlockStore`, le magasin de blocs de `phil/edit-lock-bundle`. |
| `edit_lock.prefix` | `wiki-page:` | Le préfixe des ressources des pages, devant leur identifiant. |
| `edit_lock.next` | `null` | Le magasin de blocs des autres ressources de l'application. |
| `page_protection.enabled` | `false` | Place les protections de `phil/page-protection` devant la politique, voir [Protection des pages](page-protection.md). |
| `page_protection.decider` | `Phil\PageProtection\ProtectionDecider` | Le service `ProtectionDecider` à qui les protections sont demandées. |
| `audit.enabled` | `false` | Inscrit chaque révision effacée à la piste de `phil/audit-bundle` (`AuditRevisionErasures`), sans ce qui a été effacé. |
| `audit.segment` | `wiki` | Le segment de la piste où vont les effacements. |
| `privacy.enabled` | `false` | Enregistre `WikiPrivacy`, la part du wiki dans les demandes d'effacement de `phil/privacy-bundle`. |
| `page_protection.viewers` | `null` | Le service, une `WikiViewersInterface`, qui change un membre en `Viewer` que jugent les protections ; à null, `MemberViewers` donne à un membre son seul identifiant. |

Sans `page_urls` ni `routes`, le bundle n'enregistre aucun `WikiLinkRenderer`.
