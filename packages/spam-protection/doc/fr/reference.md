<!-- phil-dev source-sha256=d6e1a1db0bdd134ba79d8e8efee9bd10bf61e1ada8eff4f0f0b6d8bf0d9d1285 -->
# Référence

| Type | Genre | Rôle |
|---|---|---|
| `Inspection\Signal` | enum adossée à des chaînes | Une raison de retenir un envoi |
| `Inspection\Inspection` | `final readonly class` | Les signaux d'un envoi |
| `Token\SubmissionToken` | `final readonly class` | La portée, l'heure d'émission et le nonce d'un formulaire rendu |
| `Token\TokenCodec` | `final readonly class` | Signe les jetons avec HMAC-SHA256 sous le premier secret, les lit sous n'importe lequel d'une liste ordonnée |
| `Timing\TimingPolicy` | `final readonly class` | Le temps de remplissage minimal et maximal |
| `Proof\ProofOfWork` | `final readonly class` | La difficulté de la preuve et sa vérification |
| `Content\ContentRules` | `final readonly class` | La longueur, les liens, les termes interdits et le charabia |
