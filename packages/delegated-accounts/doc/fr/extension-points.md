<!-- phil-dev source-sha256=7f54822a3846d7a5c147562f437498d1bc0cefc5492f3f42f13ef6a24f1e9b4c -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les délégations | Implémentez `Contract\DelegationStore` sur la base de données de l'application ; n'effacez jamais une ligne, c'est l'historique ; comparez les comptes octet par octet, quelle que soit la collation de la base de données |
| Garder la chaîne d'une session | Implémentez `Contract\ActingStore` dans la session, ou dans une table indexée par son identifiant |
| Reconnaître le compte d'un mineur | Implémentez `Contract\Minors`, par exemple sur phil/guardian-consent |
| Oublier les droits en cache | Implémentez `Contract\SwitchListener` et passez-le à `DelegatedAccounts` |
| Remplir la revendication `act` | Écrivez l'adaptateur du port `Delegations` de phil/identity-provider-bundle montré dans [Utilisation](usage.md) |
| Auditer qui a agi | Consignez l'acteur et le sujet de chaque action : `actingAs()` et `actingFor()` donnent les deux |
