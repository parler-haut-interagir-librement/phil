<!-- phil-dev source-sha256=b6718f7d598d227467ff21560a2431d66f22de9f465531ee2b1d57b6e0eccda1 -->
# Configuration

La configuration du bundle vit sous `phil_donations` :

```yaml
# config/packages/phil_donations.yaml
phil_donations:
    enabled: true
    connection: default
    tax_category: donation
    tip_tax_category: platform_tip
    subscriptions: true
    donors: App\Donation\AccountDonors
    emails:
        from: 'Example Foundation <donations@example.org>'
        thank_you: true
        tribute_notice: true
    funds:
        general:
            title: Fonds général
            currency: CAD
            minimum: '5.00'
            maximum: '10000.00'
            suggested: ['25.00', '50.00', '100.00']
            monthly: true
            tips: [5, 10, 15]
            goal:
                basis: annual_budget
                starting: '1200.00'
                steps:
                    budget: '30000.00'
                    stretch: '45000.00'
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `connection` | `default` | La connexion DBAL des tables des dons et des engagements. |
| `tax_category` | `donation` | La catégorie de taxe d'un don, que le résolveur de taux du commerce associe à aucune taxe. |
| `tip_tax_category` | `platform_tip` | La catégorie de taxe d'un pourboire à la plateforme. |
| `subscriptions` | `true` | Laisse les prélèvements mensuels des nouveaux engagements à `phil/commerce-subscription-bundle` quand il est inscrit ; voir [Utilisation](usage.md#engagements-mensuels). |
| `donors` | aucun | Le service, un `DonorDirectory`, qui sait qui a fait un don ; sans lui, ni remerciement ni reçu fiscal. |
| `emails.from` | aucun | L'expéditeur des courriels, `Nom <adresse>` ; les en-têtes du Mailer sinon. |
| `emails.thank_you` | `true` | Remercie le donateur de chaque don. |
| `emails.tribute_notice` | `true` | Avise la personne que le donateur nomme d'un don fait au nom de quelqu'un. |
| `tax_receipts` | désactivé | Les reçus fiscaux officiels ; voir plus bas. |
| `funds` | aucun | Les fonds auxquels on donne, par identifiant ; voir plus bas. |

## Fonds

L'identifiant d'un fonds est une lettre minuscule ou un chiffre, puis jusqu'à 63 lettres minuscules, chiffres, `-` ou
`_`. Les montants sont des décimales de la devise du fonds, entre guillemets ou non : `'25.00'`, `25`.

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `title` | requis | Ce qu'est le fonds, tel qu'un donateur le lit ; 1 à 200 caractères. |
| `currency` | requis | Le code ISO 4217 de la seule devise de ses dons. |
| `minimum` | requis | Le plus petit don, une unité mineure ou plus. |
| `maximum` | requis | Le plus grand don, au plus mille milliards en unités de la devise. |
| `suggested` | aucun | Jusqu'à huit montants offerts en boutons, croissants, dans les bornes. |
| `monthly` | `true` | Si un donateur peut commencer à donner chaque mois ; les engagements déjà ouverts continuent. |
| `tips` | aucun | Jusqu'à cinq pourcentages du don, de 1 à 30, croissants, suggérés après zéro comme pourboire à la plateforme ; aucun n'offre pas de pourboire. |
| `goal` | aucun | Ce que le fonds vise à recueillir ; voir plus bas. |

## Objectifs

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `goal.basis` | `balance` | `balance` : chaque don depuis l'ouverture du fonds ; `annual_budget` : les dons ponctuels des douze derniers mois et douze mois de chaque engagement actif. |
| `goal.starting` | `0` | Un montant recueilli ailleurs, compté dès le départ. |
| `goal.steps` | requis | Chaque montant à atteindre, par identifiant — un identifiant de jalon de `phil/milestones` —, au moins un. |

Un fonds que la configuration décrit mal — un minimum au-dessus du maximum, une devise inconnue, un montant plus fin
que ce que la devise compte — empêche le conteneur de se construire, avec la raison.

## Reçus fiscaux

Ils demandent `phil/receipt-email`, `symfony/messenger` et `donors` ; voir
[La suite d'un don](follow-ups.md#les-reçus-fiscaux).

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `tax_receipts.enabled` | `false` ; `true` dès qu'une autre de ces options est donnée | Émet les reçus. |
| `tax_receipts.period` | `gift` | `gift` : un reçu pour chaque don, à mesure ; `year` : un seul pour les dons d'une année, demandé par `phil:donations:tax-receipts`. |
| `tax_receipts.funds` | tous | Les fonds dont les dons ont un reçu ; un fonds absent de `funds` empêche le conteneur de se construire. |
| `tax_receipts.attach_pdf` | `false` | Joint le PDF du reçu à son courriel. |
| `tax_receipts.charity.name` | requis | Le nom de l'organisme. |
| `tax_receipts.charity.address` | requis | Les lignes de son adresse, au moins une. |
| `tax_receipts.charity.registration_number` | requis | Neuf chiffres, `RR` et quatre chiffres, comme `123456789 RR 0001`. |
| `tax_receipts.charity.issued_in` | requis | La ville ou la municipalité où les reçus sont émis. |
| `tax_receipts.charity.signatory` | requis | Qui signe pour l'organisme. |
| `tax_receipts.charity.time_zone` | requis | Le fuseau horaire où se lisent le jour et l'année d'un don, comme `America/Toronto`. |

## Mots

Les lignes, leurs options et les courriels prennent leurs mots dans le domaine de traduction `phil_donations`, en
anglais et en français. Changez-en un dans `translations/phil_donations.fr.php` de l'application : `line.*` pour les
lignes, `option.*` pour leurs options, `mail.*` pour les courriels. `%fund%` est le titre du fonds.
