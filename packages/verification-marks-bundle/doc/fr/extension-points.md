<!-- phil-dev source-sha256=a79406df3bb5bc4dcec3b66033c4baff369bc1e08472edcde064f8f6abb1eafd -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

## Services à donner ou à remplacer

| Service | Par défaut | Pour |
|---|---|---|
| `Phil\VerificationMarks\Contract\VerifierPolicyInterface` | `NamedVerifiers` sur `verifiers` et `spokespeople` | Laisser un rôle de l'application accorder des marques, ou un groupe parler pour ses membres |
| `Phil\VerificationMarks\Contract\VerificationMarksStoreInterface` | `DbalVerificationMarksStore`, ou `InMemoryVerificationMarksStore` | Garder les marques ailleurs |
| `Phil\VerificationMarksBundle\Application\Contract\ProfileAddressesInterface` | `RouteProfileAddresses` sur `profile.route`, ou aucun | Donner l'adresse du profil vers laquelle un site renvoie |
| `Phil\VerificationMarksBundle\Application\Contract\TxtRecordsInterface` | `DnsGetRecordTxt` | Lire les enregistrements TXT par un autre résolveur |
| `Phil\VerificationMarksBundle\Application\Contract\MemberDirectoryInterface` | `TokenMemberDirectory` | Nommer le membre connecté, et trouver un membre à partir d'un pseudonyme |
| `Phil\VerificationMarksBundle\Application\Contract\OrganizationNamesInterface` | `OrganizationsBundleNames` avec phil/organizations-bundle, ou aucun | Montrer le nom d'une organisation à la place de sa clé |

Nommez-les dans la configuration (`policy`, `profile.service`, `dns.resolver`, `members`, `organizations.names`), ou
faites pointer l'alias de l'interface vers votre service. Le client HTTP des lectures est
`phil_verification_marks.http_client`, un `SafeHttpClient` sur le `http_client` de l'application.

Un magasin propre à l'application qui implémente
`Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface` voit ses défis de domaine expirés retirés
à chaque tour de revérifications, comme le magasin Doctrine.

## Documents bien connus

Avec `well_known`, `ProofFileDocument` est un document de phil/well-known-bundle, étiqueté `phil_well_known.document`
au chemin `<name>.txt` : sa route est `phil_well_known_<name>_txt`, ses autres caractères en `_`.

## Événements

La bibliothèque envoie ses événements sur le répartiteur d'événements de Symfony, avec des identifiants seulement :
`MarkIssued` et `MarkRevoked`. Dire à un membre qu'un vérificateur lui a accordé une marque, ou qu'une revérification a
retiré son site, et écrire la piste d'audit sont des écouteurs de l'application sur ces événements.

## Messages

| Message | Traité par | Envoyé par |
|---|---|---|
| `Phil\VerificationMarksBundle\Application\Message\RecheckMarks` | `RecheckMarksHandler` | L'horaire `phil_verification_marks` |

## Gabarits et traductions

Remplacez un gabarit sous `templates/bundles/PhilVerificationMarksBundle/`, ou donnez aux pages votre mise en page par
`layout`. `_marks.html.twig`, les marques à côté d'un nom, est celui qu'une application remplace le plus souvent : les
pages l'incluent aussi, donc `templates/bundles/PhilVerificationMarksBundle/_marks.html.twig` les change partout. Sa
variable est `marks` ; la fonction `verification_mark_organization(mark.claim)` donne le nom de l'organisation d'une
marque d'appartenance, ou sa clé. Les messages sont dans le domaine `phil_verification_marks`.
