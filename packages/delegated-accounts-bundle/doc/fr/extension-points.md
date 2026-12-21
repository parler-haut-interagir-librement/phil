<!-- phil-dev source-sha256=385dfb1787778878bb6220a431051fecaa3fdb4a5a27fa051e0ecdb7966f1924 -->
# Points d'extension

| Pour | Faites |
|---|---|
| Dire qui est mineur, pour les délégations de tuteur | Implémentez `Phil\DelegatedAccounts\Contract\Minors` et nommez le service dans `minors` ; rendez null quand l'âge est inconnu, et la délégation ne tient pas |
| Oublier ce qui était en cache sur un compte quand une session le quitte | Implémentez `Phil\DelegatedAccounts\Contract\SwitchListener` : un service en autoconfiguration est marqué `phil_delegated_accounts.switch_listener` et averti de chaque bascule |
| Garder les délégations ou les chaînes ailleurs | Implémentez `DelegationStore` ou `ActingStore` de la bibliothèque et nommez le service dans `store` ou `acting_store` |
| Créer les tables sans l'ORM | Appelez `configureSchema()` de `DbalDelegationStore` et de `DbalActingStore` sur le schéma d'une migration |
| Répondre autrement au fournisseur d'identité | Réglez `identity_provider: false` et faites de `Phil\IdentityProviderBundle\Application\Contract\Delegations` un alias de votre propre service |
| Accorder, révoquer et basculer | Appelez `DelegatedAccounts` ; le bundle n'a pas encore de pages |

## Stabilité

Les clés de configuration, les identifiants de services ci-dessus, la forme des tables et le marqueur sont la surface
publique : ils ne changent qu'avec une nouvelle version mineure tant que le bundle est sous 1.0, et le CHANGELOG les
nomme quand ils changent. Les classes sous `Infrastructure` sont finales ; servez-vous-en par les interfaces de la
bibliothèque.
