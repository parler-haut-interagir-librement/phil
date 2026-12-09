<!-- phil-dev source-sha256=88534911884d3467f83b8a32176e913054787b722bc0fc6a7572196da7789a2e -->
# Marques

Une marque porte sur un **compte** de l'application, un `SubjectRef` : son type, comme `author`, `publisher`,
`organization` ou `member`, et son identifiant dans ce type. Le compte est pointé, jamais copié.

## Ce que contient une marque

| Champ | Ce qu'il contient |
|---|---|
| `id` | Un ULID que donne la bibliothèque. |
| `subject` | Le compte. |
| `kind` | L'une des cinq sortes ci-dessous. |
| `claim` | Ce qui est prouvé : l'adresse du site, le domaine, la déclaration, la clé de l'organisme (`type:id`), ou rien pour un robot. |
| `issuer` | Le membre qui a donné la marque, ou null quand la bibliothèque a vérifié la preuve elle-même ou que l'application l'a déclarée. |
| `issuedAt`, `checkedAt` | Quand la marque a été donnée, et quand sa preuve a été trouvée pour la dernière fois. |
| `proof` | L'adresse du profil vers laquelle renvoie un site, ou le jeton que contient un domaine. |
| `revokedAt`, `revokedBy`, `revocationReason` | Une fois révoquée : quand, par quel membre (null pour la bibliothèque ou l'application), et pourquoi. |

Un compte porte au plus une marque en vigueur de chaque sorte et de chaque affirmation : la redonner rend celle qui est
en vigueur et, pour un lien ou un domaine, rafraîchit sa vérification.

## Les sortes et leurs preuves

| Sorte | Preuve | Donnée par |
|---|---|---|
| `Kind::Link` | La page du site contient un `<a>` ou un `<link>` dont le `rel` contient `me` et dont le `href`, résolu d'après la page, est le profil. | La bibliothèque, d'après la page que l'application a récupérée. |
| `Kind::Domain` | L'enregistrement TXT `_<name>.<domain>`, ou une ligne du fichier `https://<domain>/.well-known/<name>.txt`, contient `<name>=<token>`. | La bibliothèque, d'après les enregistrements et le fichier que l'application a lus. |
| `Kind::Granted` | Un vérificateur a confirmé la déclaration. | Un membre en qui la règle a confiance. |
| `Kind::Membership` | Quelqu'un qui parle au nom de l'organisme a reconnu le compte. | Un membre que la règle laisse parler au nom de l'organisme. |
| `Kind::Automated` | Le compte est un robot. | L'application, ou un membre en qui la règle a confiance. |

Les adresses se comparent comme un navigateur les lit : schéma et hôte en minuscules, un hôte international sous sa
forme ASCII, sans le fragment, et sans la seule barre oblique qui peut terminer le chemin quand il n'y a pas de requête.
Un domaine se lit lui aussi sous sa forme ASCII, sans son point final ; prouver `example.org` prouve ce nom seulement,
jamais `blog.example.org`.

Une preuve de domaine commence par `startDomainProof()`, qui donne un `DomainChallenge` avec un jeton aléatoire de
32 caractères hexadécimaux. Le compte publie la valeur dans les sept jours, puis demande `confirmDomain()`. Un nouveau
départ remplace le défi en attente du même domaine ; un défi confirmé est retiré.

## Dire ce qui est prouvé

Une marque ne dit jamais « vérifié » tout court. L'application montre chaque sorte en mots : « site confirmé :
ana.example », « domaine confirmé : ana.example », « auteur du livre, confirmé par la rédaction », « membre de la
ville », « compte automatisé ». Une déclaration accordée dit ce que le vérificateur a vérifié : une déclaration qui
n'est que « verified », « verified account », « certified » ou « official », en anglais ou en français, est refusée.

## Qui donne et qui révoque

La règle, un `Contract\VerifierPolicyInterface`, répond à deux questions :

- `mayGrant($member, $subject)` : le membre peut-il accorder une marque au compte, le déclarer automatisé, ou révoquer
  une telle marque ?
- `mayRecognize($member, $organization)` : le membre parle-t-il au nom de l'organisme, pour reconnaître ses membres ou
  révoquer une telle reconnaissance ?

Le défaut, `NamedVerifiers`, prend une liste de vérificateurs et, pour chaque clé d'organisme, une liste de
porte-parole. Sans personne de nommé, personne n'accorde ni ne reconnaît, et seuls les liens, les domaines et les
robots que déclare l'application sont donnés.

Une marque se révoque par `revoke($mark, $reason, $by)`. Avec un membre, ce membre doit être celui qui l'a donnée, un
membre en qui la règle a confiance pour accorder au compte ou, pour une appartenance, quelqu'un qui parle au nom de
l'organisme. Sans membre, l'application la révoque de sa propre autorité, par exemple quand un compte retire sa propre
marque. Une nouvelle vérification qui ne trouve plus un lien ou un domaine révoque elle-même la marque, avec
`VerificationMarks::LINK_LOST` ou `VerificationMarks::DOMAIN_LOST` comme raison.

## Bornes

| Borne | Valeur |
|---|---|
| Marques en vigueur par compte | 50 (`VerificationMarks::MAX_STANDING_MARKS`) |
| Déclaration, raison | Une ligne de 1 à 200 caractères |
| Membre, identifiant de compte | 1 à 191 octets d'UTF-8 imprimable, jamais une adresse courriel |
| Type de compte | 1 à 32 lettres minuscules, chiffres, `_` ou `-`, commençant par une lettre |
| Adresse web | 2 048 octets, `http` ou `https` absolue |
| Domaine | 253 caractères, au moins un point, étiquettes de 1 à 63 caractères |
| Page lue pour un lien | Son premier Mio et ses 100 premiers liens marqués `me` |
| Preuve de domaine lue | Les 100 premiers enregistrements TXT et les 64 premiers Kio du fichier |
| Défi | Sept jours |
| Une lecture de marques ou de comptes | 1 à 1 000 |

Une valeur hors de ses bornes donne `Exception\InvalidMark`, dont le message nomme la borne, jamais la valeur.
