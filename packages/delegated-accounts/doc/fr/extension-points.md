<!-- phil-dev source-sha256=dd0d65bad78c7689b2bcdb67342cc5c76417774d945910327248d44dd9aebaa8 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les délégations | Implémentez `Contract\DelegationStore` sur la base de données de l'application ; n'effacez jamais une ligne, c'est l'historique |
| Garder la chaîne d'une session | Implémentez `Contract\ActingStore` dans la session, ou dans une table indexée par son identifiant |
| Reconnaître le compte d'un mineur | Implémentez `Contract\Minors`, par exemple sur phil/guardian-consent |
| Oublier les droits en cache | Implémentez `Contract\SwitchListener` et passez-le à `DelegatedAccounts` |
| Remplir la revendication `act` | Écrivez l'adaptateur du port `Delegations` de phil/identity-provider-bundle montré dans [Utilisation](usage.md) |
| Auditer qui a agi | Consignez l'acteur et le sujet de chaque action : `actingAs()` et `actingFor()` donnent les deux |
