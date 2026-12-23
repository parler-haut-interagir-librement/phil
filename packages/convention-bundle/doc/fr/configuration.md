<!-- phil-dev source-sha256=8571d4b5f6800f5afbb856a7842debe96a1f13279cd8268c0ffc68f2e43bf275 -->
# Configuration

La configuration du bundle se trouve sous `phil_convention` :

```yaml
# config/packages/phil_convention.yaml
phil_convention:
    store: doctrine
    connection: default
    clock: null
    lock_factory: lock.factory
    public_names: null
    commerce:
        tax_category: convention_seat
    calendar:
        tags: ['Convention', 'Tabletop games']
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où la programmation est gardée : `doctrine`, dans les tables de la connexion, ou `memory`, pour les tests, vidé entre les requêtes. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `clock` | `null` | Le service de l'horloge PSR-20 qui date les inscriptions ; `null` pour l'horloge de Symfony. |
| `lock_factory` | `lock.factory` | Le service de la `LockFactory` sous laquelle se font les inscriptions et la programmation des séances. Il est obligatoire : `null` est refusé, et le conteneur ne se construit pas sans celui par défaut, que FrameworkBundle enregistre avec `framework.lock`. Son magasin doit être partagé par tous les serveurs. Voir [Plusieurs personnes à la fois](programme.md#plusieurs-personnes-à-la-fois). |
| `public_names` | `null` | Le service d'un `PublicNames` qui donne aux meneurs leur nom dans l'export frab ; `null` n'en liste aucun. Voir [L'export frab](programme.md#lexport-frab). |
| `commerce.tax_category` | `convention_seat` | La catégorie de taxe d'une place vendue, que le résolveur de taux de `phil/commerce-bundle` associe à un taux. Les places ne sont vendues que si ce bundle est enregistré. Voir [Séances payantes](programme.md#séances-payantes). |
| `calendar.enabled` | `true` | Enregistre `ProgrammeCalendar`, qui publie les séances dans `phil/calendar-bundle` ; ce bundle doit alors être enregistré. `calendar: false` le coupe. |
| `calendar.tags` | `[]` | Les étiquettes des événements publiés, celles de la taxonomie du calendrier quand il en a une. |

## Dans les tests

```yaml
# config/packages/test/phil_convention.yaml
phil_convention:
    store: memory
```

Le magasin en mémoire est remis à zéro avec les services du conteneur, entre les requêtes d'un test fonctionnel.
