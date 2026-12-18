<!-- phil-dev source-sha256=13bd41961dc703ed1afffaed86e7e2b506ad69b37baaafba238118deb873109d -->
# Contrats

## Gabarits et brouillons

Un gabarit est une version du texte d'un contrat, configurée sous `phil_contracts.templates`. Ses champs s'écrivent
`{{ nom }}` : un nom commence par une lettre, puis compte jusqu'à 63 lettres, chiffres, `_` ou `.`.
`Contracts::draft()` remplit chaque champ en une passe — une valeur qui ressemble à un champ reste telle qu'écrite — et
refuse un brouillon auquel il en manque un.

Chaque valeur est échappée selon le format du gabarit, pour qu'elle n'ajoute jamais de balisage :

| Format | Une valeur `<b>Ada & Co</b>` devient |
|---|---|
| `text` | `<b>Ada & Co</b>`, telle quelle. |
| `html` | `&lt;b&gt;Ada &amp; Co&lt;/b&gt;`. |
| `markdown` | `\<b\>Ada \& Co\</b\>` : chaque signe de ponctuation ASCII que lit CommonMark est échappé par une barre oblique inverse. |

Le brouillon garde son document, le SHA-256 du document, le code et la version du gabarit, son ordre de signature, son
délai et sa durée : un gabarit changé ou passé à une nouvelle version ne change jamais un contrat déjà rédigé. Un
brouillon erroné est laissé tel quel et un nouveau est rédigé.

Le brouillon nomme un signataire pour chaque rôle du gabarit, ni plus ni moins : son nom, son adresse courriel, et
l'identifiant que lui donne l'application quand il a un compte.

## Statuts

`Contract::statusAt()` calcule le statut à tout instant à partir des dates du contrat :

| Statut | Quand |
|---|---|
| `draft` | Pas encore envoyé. |
| `sent` | Envoyé, avant son délai, en attente d'une signature. |
| `declined` | Un signataire a refusé. |
| `expired` | Son délai est passé avant toutes les signatures. |
| `in_force` | Tous les signataires ont signé, et sa durée n'est pas écoulée. |
| `ended` | Après la fin de sa durée. |
| `terminated` | Retiré avant toutes les signatures, ou résilié en vigueur. |

## Liens de signature

`Contracts::send()` fixe le délai — les jours de signature après l'envoi — et sollicite les premiers signataires : le
premier rôle dans un ordre séquentiel, tous les rôles dans un ordre parallèle. Dans un ordre séquentiel, chaque
signature sollicite le signataire suivant.

Chaque sollicitation émet `SignatureRequested` avec un jeton de 256 bits aléatoires, en base64url sans remplissage. Le
bundle n'en garde que le SHA-256, si bien que ses tables n'ouvrent aucun lien ; l'événement est le seul endroit où le
jeton se lit. L'écouteur de l'application l'envoie par courriel dans un lien vers sa propre page de signature, et ne le
journalise ni ne le stocke jamais.

La page de signature :

1. appelle `Contracts::open($token, $now)`, qui rend le contrat et le signataire, et inscrit la première ouverture au
   journal ;
2. montre `Contract::$document`, et renvoie `Contract::$documentHash` avec le formulaire ;
3. appelle `Contracts::sign($token, $typedName, $documentHash, Evidence::of($request->getClientIp(), $userAgent), $now)`,
   ou `Contracts::decline($token, $reason, $evidence, $now)`.

Une signature dont l'empreinte n'est pas celle du contrat est refusée : le signataire signe le document qu'on lui a
montré. Un lien signe une fois ; un refus, un retrait ou l'expiration consignée ferment tous les liens du contrat. Un
jeton malformé, utilisé, remplacé ou fermé est refusé de la même façon, sans dire lequel.

Le nom du navigateur est coupé à 512 octets, sur une limite de caractère ; une adresse qui n'est pas une adresse IP est
refusée.

## Rappels, expiration et commande quotidienne

`phil:contracts:follow-up`, lancée une fois par jour, fait trois choses, chacune pour un lot au plus :

- consigne l'expiration de chaque contrat passé son délai, une fois, et émet `ContractExpired` ;
- envoie à chaque signataire qui détient un lien depuis `reminders.every_days` un nouveau lien, qui remplace le
  précédent : `SignatureRequested` avec `reminder` à vrai ;
- avise chaque contrat en vigueur dont la fin tombe dans `reminders.ending_days` qu'il prend fin, une fois par
  échéance : `ContractEnding`. Un renouvellement déplace la fin, et le rappel suivant redevient dû.

`Contracts::remind()` envoie un nouveau lien à tout moment, quand un signataire a perdu le sien.

## Durée, renouvellement et résiliation

Un contrat à durée prend fin `term_months` après sa dernière signature. `Contracts::renew()` déplace la fin d'un contrat
en vigueur de la durée du gabarit, ou des mois donnés, à partir de sa fin actuelle : un renouvellement avant la fin
garde le contrat continu. Un contrat sans durée ne prend jamais fin et ne se renouvelle pas.

`Contracts::terminate()` retire un contrat en attente de signatures, ou résilie un contrat en vigueur, pour un motif de
1 à 255 caractères gardé au journal.

## Le journal et le certificat d'achèvement

Chaque étape inscrit une ligne au journal du contrat, numérotée à partir de 1 et jamais modifiée : rédigé, envoyé,
sollicité (avec `reminder` pour un rappel), ouvert, signé, refusé (avec son motif), complété, expiré, résilié (avec son
motif), renouvelé (avec la nouvelle fin).

`Contracts::certificate()` donne le certificat d'un contrat signé : le SHA-256 du document, chaque signataire avec le
nom qu'il a tapé, l'empreinte qu'il a signée, la date, l'adresse IP et le navigateur, puis le journal. `toArray()` le
donne en données, `toText()` en texte brut à imprimer après le document — avec phil/paged-media pour un PDF, par
exemple. Quiconque détient le document le vérifie contre l'empreinte.

## Ce qu'il n'est pas

Le certificat consigne ce qui s'est passé sur le site qui le garde. Une signature ainsi faite est une signature
électronique simple : ni une signature électronique qualifiée, ni une signature par le certificat du site. Qu'un
contrat ainsi signé lie ses parties dépend du droit qui le régit, que le bundle n'évalue pas ; ce n'est pas un avis
juridique.

## Renseignements personnels

Les noms, les adresses, les noms tapés, les adresses IP et les navigateurs des signataires sont des renseignements
personnels. Avec phil/privacy-bundle, une demande d'accès pour un identifiant exporte les contrats dont il est la partie
et les signatures qu'il a données ou refusées. Les liens en sont exclus : seule leur empreinte est gardée, et elle ne
dit rien de la personne.
