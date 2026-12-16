<!-- phil-dev source-sha256=1792951ac44b3ab8eebba189ad8e057faff47c3c7f78b06f4833b26b787ecf8c -->
# Référence

## Le bundle

| Classe | Rôle |
|---|---|
| `PhilAgeGateBundle` | Le bundle, sa configuration `phil_age_gate` et sa passe de compilation. |

## Application

| Classe | Rôle |
|---|---|
| `Application\AgeCheck` | Les tranches du site et le signal du visiteur : la décision pour un contenu, la réponse, si un signal tient. |
| `Application\Contract\AgeRestrictedInterface` | Un contenu qui a un âge minimal. |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Infrastructure\Session\SessionAgeSignalStore` | Le signal du visiteur dans la session Symfony, sous `phil_age_gate.signal`. |
| `Infrastructure\Security\AgeGateVoter` | Le voteur de `PHIL_AGE_GATE`. |
| `Infrastructure\Twig\AgeGateExtension` | `phil_age_gate()`. |
| `Infrastructure\Twig\AgeGateFormExtension` | `phil_age_gate_form()`, et les mots de chaque tranche. |
| `Infrastructure\Http\DeclarationController` | La réponse au formulaire, à la route `phil_age_gate_declaration`. |
| `Infrastructure\Http\DeclarationGuard` | Le jeton CSRF du formulaire, et la page du site où revient le visiteur. |
| `Infrastructure\DependencyInjection\AgeGateServices` | Les services, chaque intégration branchée seulement quand ce qu'elle demande est là. |
| `Infrastructure\DependencyInjection\RequirementsPass` | Refuse le formulaire sans la protection CSRF. |

## Services de phil/age-gate

| Service | Rôle |
|---|---|
| `Phil\AgeGate\AgeBrackets` | Les tranches coupées à `phil_age_gate.thresholds`. |
| `Phil\AgeGate\AgeSignalStore` | Un alias du magasin en session, ou de `phil_age_gate.store`. |
| `Phil\AgeGate\AgeDeclarations` | Public : la déclaration du visiteur, et `accept()` pour un signal venu d'ailleurs. |

## Gabarits et catalogues

| Fichier | Rôle |
|---|---|
| `templates/declaration.html.twig` | Le formulaire neutre. |
| `translations/phil_age_gate.{en,fr}.php` | La question, la note sur la vie privée, le bouton et les mots des tranches. |
