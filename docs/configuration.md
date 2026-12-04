# Configuration

## Dans Dolibarr

Ces informations sont reprises par DoliFisc ; vérifiez-les avant le premier calcul.

- **Société** (« Configuration > Société/Organisation ») : nom, adresse, SIRET (14 chiffres), numéro de TVA intracommunautaire (`FR` + 11 caractères), pays et code postal. Le code postal détermine le territoire (métropole, Corse, DOM).
- **Exigibilité** (« Configuration > Taxes ») : ventes et achats de biens et de services, sur les débits (date de facture) ou sur les encaissements. Réglage par défaut : biens sur les débits, services sur les encaissements.
- **Tiers** : pays obligatoire ; numéro de TVA intracommunautaire pour les clients et fournisseurs de l'Union européenne.
- **Produits** : codes comptables d'achat et de vente, utilisés pour repérer les immobilisations.
- **Mois de début d'exercice** (« Configuration > Société/Organisation ») : exercices proposés pour la CA12 et la CA12A.

## Page de configuration de DoliFisc

Accès : « Configuration > Modules », roue dentée de DoliFisc (administrateurs seulement).

| Réglage | Effet |
|---|---|
| Régime d'imposition à la TVA | réel normal, simplifié ou simplifié agricole : formulaires proposés et échéances |
| Périodicité de la CA3 | mensuelle ou trimestrielle : périodes proposées et prochaines échéances |
| Jour de l'échéance | jour (1 à 28), à titre indicatif : mois suivant la période (CA3), juillet et décembre (3514) |
| Mode de paiement coché par défaut | virement, imputation ou aucune case, lorsqu'un montant est à payer |
| Adresse et code du SIE, numéro et clé de dossier | en-tête du formulaire |
| Nom et téléphone du signataire | cadre signature (à défaut, téléphone de la société) |
| Qualité du signataire, lieu de signature | demandes de remboursement (lieu par défaut : ville de la société) |
| Activité de l'entreprise | formulaire 3519 |
| Comptes d'immobilisations | préfixes (par défaut `2`) : TVA des achats en ligne 19 au lieu de 20 |
| Comptes de cession d'immobilisations | préfixes (par défaut `775`) : ventes en ligne A2 au lieu de A1 |
| Taux d'autoliquidation par défaut | utilisé si ni la ligne d'achat ni le produit n'indiquent de taux (20) |

Le serveur vérifie les valeurs ; une valeur refusée est signalée, le réglage précédent est conservé et les autres sont enregistrés.

| Réglage | Valeur acceptée |
|---|---|
| Jour de l'échéance | entier de 1 à 28 |
| Taux d'autoliquidation | supérieur à 0, au plus 100 |
| Adresse du SIE | 300 caractères |
| Code du SIE | 12 lettres ou chiffres |
| Numéro de dossier | 16 lettres, chiffres ou espaces |
| Clé de dossier | 2 chiffres |
| Téléphone du signataire | 24 caractères : chiffres, espaces et `+ ( ) . -` |
| Nom et qualité du signataire, lieu de signature | 40 caractères |
| Activité de l'entreprise | 80 caractères |
| Préfixes de comptes | liste séparée par des virgules, 64 caractères |

Le compte retenu pour une ligne est celui de la ventilation comptable si elle existe, sinon le code comptable du produit (ou du type de frais pour une note de frais).

## Règles de classement

Les règles priment sur le classement automatique. Une règle comprend un sens (vente, ou achat et note de frais), un critère (début de compte comptable, ou code d'un taux de TVA du dictionnaire), une valeur et un classement : une catégorie d'opération (le numéro de ligne affiché est celui de la CA3 ; chaque formulaire a le sien), « TVA non déductible » ou « Ne pas reprendre ». La première règle correspondante s'applique.

Exemples :

- achats, compte commençant par `6251` : TVA non déductible (par exemple des frais dont la TVA n'est pas récupérable) ;
- ventes, code de TVA `EXO` : autre opération non imposable (E2) ;
- achats, code de TVA `FRAN` : achat en franchise (F6).

Après un changement de configuration, **recalculez** les brouillons. Les déclarations validées ne changent pas.

## Périodicité : contexte légal

À vérifier sur impots.gouv.fr :

- le régime simplifié d'imposition (CA12 et acomptes 3514) est supprimé au 1er janvier 2027 (article 38 de la loi de finances pour 2025) ; la CA12 reste utile pour les exercices 2026 (dépôt en mai 2027) ; le régime simplifié agricole n'est pas concerné ;
- la CA3 trimestrielle est ouverte, jusqu'en 2026, lorsque la TVA exigible annuelle est inférieure à 4 000 € ; à partir de 2027, des seuils de chiffre d'affaires (1 000 000 € et 1 100 000 €) sont annoncés, point à vérifier.

DoliFisc ne détermine pas votre périodicité : choisissez-la.
