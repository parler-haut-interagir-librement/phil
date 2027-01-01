<!-- phil-dev source-sha256=80be7d6c1c0b6927c31655e969cfd1c0b3cbca76c29d37b293fd60ca3267506a -->
# Vie privée

## Ce qui est gardé

| Table | Contient | Effacé |
|---|---|---|
| `phil_guardian_consent_minor` | L'identifiant du membre, sa juridiction, le jour où il atteint l'âge du consentement, quand l'avis a été essayé la dernière fois et quand il en a été avisé | Avec le compte, ou par l'application une fois le membre majeur |
| `phil_guardian_consent_request` | La demande : l'identifiant et l'adresse du parent, les fonctionnalités demandées, la version du texte, l'expiration, le haché du jeton | À la réponse, ou par le balayage `retention_days` après son expiration |
| `phil_guardian_consent_proof` | Chaque décision, datée : la fonctionnalité, accordée ou refusée, par qui, sur quelle version du texte, en réponse à quelle demande | Avec le compte ; l'identifiant du parent est oublié quand le parent le demande |

La date de naissance n'est jamais gardée : l'application la lit, la bibliothèque ne garde que le jour où l'âge du
consentement est atteint. Le jeton d'un lien ne l'est pas non plus : seul son HMAC sous la clé active de `token_keys`
l'est.

## Les identifiants des parents

Un parent n'a pas de compte : le bundle le nomme par `guardian-` suivi du HMAC-SHA256 de son adresse en minuscules,
sous `guardian_key`. La même adresse donne toujours le même parent, quelle que soit sa casse, et l'adresse ne se
relit pas à partir de l'identifiant. Une nouvelle `guardian_key` ferait de chaque parent un nouveau parent, qui ne
pourrait plus retirer ce qu'il a accordé : la clé ne change jamais.

## Avec phil/privacy-bundle

Quand phil/privacy-bundle est installé, le bundle enregistre `GuardianConsentPrivacy` comme son exportateur et son
effaceur, module `guardian_consent` :

| Sujet | Export | Effacement |
|---|---|---|
| L'identifiant d'un membre | Sa fiche de mineur, ses demandes et ses preuves | Supprimés |
| Une adresse courriel | Les demandes envoyées à ce parent et les preuves qu'il a données | Les demandes supprimées ; les preuves gardées, sans l'identifiant du parent |

Un sujet qui contient un `@` est l'adresse d'un parent ; tout autre est l'identifiant d'un membre. Les preuves des
consentements d'un membre sont son dossier, gardé aussi longtemps que le compte : un parent qui demande l'oubli les
laisse sans nom. L'effacement se fait dans une seule transaction.

## L'avis de passation

`HandoverDue` dit que le membre a atteint l'âge du consentement, pas qu'un courriel est parti. Si le processus s'arrête
entre l'envoi et l'écriture, le membre peut recevoir l'avis deux fois.
