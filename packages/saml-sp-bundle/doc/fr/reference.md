<!-- phil-dev source-sha256=2440414fc541a62d6337b5e50c9f706f2442ecdaeec8f8adb619e172a6e5816e -->
# Référence

## `Phil\SamlSpBundle\Application`

| Type | Rôle |
|---|---|
| `IdentityProviders` | Les fournisseurs d'identité par clé, leurs réglages, leurs métadonnées et leur fournisseur de service ; `reset()` entre les requêtes. |
| `IdentityProviderSettings`, `ServiceProviderSettings` | Ce que la configuration dit d'un fournisseur d'identité et du fournisseur de service. |
| `SamlLogin` | Lance une connexion et la termine à partir de la réponse ; `localPath()`. |
| `LoginStart`, `CompletedLogin` | Une connexion lancée, et terminée. |
| `SamlUsers` | L'utilisateur d'une identité : un compte de `SamlAccounts`, ou un `SamlUser` ; `roles()`. |
| `SamlUser` | L'utilisateur de la session quand l'application n'a pas de comptes. |
| `SamlLogout`, `LogoutOutcome` | La déconnexion unique, et ce à quoi mène un message de déconnexion. |
| `Contract\SamlAccounts` | Le port des comptes de l'application. |
| `Contract\EndpointUrls` | Le port des adresses des routes. |
| `Exception\AccountRefused` | Une personne sans compte que le fournisseur d'identité ne peut pas créer. |
| `Exception\SamlSessionExpired` | Pourquoi une session s'est terminée avec celle du fournisseur d'identité. |
| `Event\SamlLoginSucceeded`, `Event\SamlAccountCreated`, `Event\SamlLogoutReceived`, `Event\SamlResponseRefused` | Les événements. |

## `Phil\SamlSpBundle\Infrastructure`

| Type | Rôle |
|---|---|
| `Security\SamlAuthenticator` | L'authentificateur du service de consommation d'assertions ; `COOKIE`. |
| `Security\SamlUserProvider` | Rafraîchit le `SamlUser` de la session ; service `phil_saml_sp.user_provider`. |
| `Security\SingleLogoutListener` | Poursuit la déconnexion de Symfony jusqu'au fournisseur d'identité. |
| `Security\SessionEndListener` | Met fin à la session avec celle du fournisseur d'identité. |
| `Security\LoginSuccessListener` | Annonce `SamlLoginSucceeded`. |
| `Security\SamlAttributes` | Les attributs du jeton : fournisseur d'identité, identifiant de nom et format, index et fin de session, destination. |
| `Controller\SamlController` | Les routes des métadonnées, de la connexion, du service de consommation d'assertions et du service de déconnexion. |
| `Console\CheckCommand` | `phil:saml:check`. |
| `Console\PurgeAssertionsCommand` | `phil:saml:purge-assertions`, enregistrée avec la table des assertions acceptées ; `NAME`. |
| `Routing\RoutedEndpoints` | Les adresses des routes, sur `public_origin` ou à partir du routeur ; les noms des routes. |
| `Routing\PublicOrigin` | Lit `public_origin`, et refuse un hôte non borné en `prod`. |
| `Http\OutboundResponder` | La redirection ou la page qui se poste d'elle-même d'un message. |
| `DependencyInjection\SamlServices` | Les services de la configuration. |
| `DependencyInjection\ReplayGuardPass` | Choisit le magasin des assertions acceptées et refuse en `prod` une réserve de cache locale ou non reconnue comme partagée ; `PARAMETER`. |
| `DependencyInjection\PoolLocality` | Si une réserve de cache reste sur chaque serveur, ou est sur un magasin partagé, d'après sa définition ; `isLocal()`, `isShared()`. |

## Routes

`phil_saml_sp_metadata`, `phil_saml_sp_login`, `phil_saml_sp_acs`, `phil_saml_sp_slo`, sous `/saml/{idp}` avec la
recette ; voir [Installation](installation.md#les-routes).

## Ressources

`assets/src/auto_submit_controller.js` : le contrôleur Stimulus `phil--saml-sp-bundle--auto-submit`.
