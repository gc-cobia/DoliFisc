# Configuration

## Dans Dolibarr

Ces informations sont reprises par DoliFisc ; vérifiez-les avant le premier calcul.

- **Société** (« Configuration > Société/Organisation ») : pays et code postal. Le code postal détermine le territoire (métropole, Corse, DOM).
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
| Comptes d'immobilisations | préfixes (par défaut `2`) : TVA des achats en ligne 19 au lieu de 20 |
| Comptes de cession d'immobilisations | préfixes (par défaut `775`) : ventes en ligne A2 au lieu de A1 |
| Taux d'autoliquidation par défaut | utilisé si ni la ligne d'achat ni le produit n'indiquent de taux (20) |
| Écritures comptables de la CA3 | journal et comptes, si le module de comptabilité est activé (ci-dessous) |

Le serveur vérifie les valeurs ; une valeur refusée est signalée, le réglage précédent est conservé et les autres sont enregistrés.

| Réglage | Valeur acceptée |
|---|---|
| Jour de l'échéance | entier de 1 à 28 |
| Taux d'autoliquidation | supérieur à 0, au plus 100 |
| Préfixes de comptes | liste séparée par des virgules, 64 caractères |

Le compte retenu pour une ligne est celui de la ventilation comptable si elle existe, sinon le code comptable du produit (ou du type de frais pour une note de frais).

## Écritures comptables de la CA3

Ces réglages s'affichent lorsque le module « Comptabilité (partie double) » est activé. Les comptes proposés par défaut sont ceux de la configuration de ce module, sinon ceux du plan comptable général ; un compte doit exister et être actif dans le plan comptable utilisé.

| Réglage | Lignes de la CA3 | Compte par défaut |
|---|---|---|
| Journal | | `OD` |
| TVA collectée | 08 à I6 (ventes), 21 (avoirs clients) | celui des ventes dans Dolibarr, sinon `44571` |
| TVA autoliquidée | 08 à I6 (achats autoliquidés), 21 (leurs avoirs) | celui de l'autoliquidation dans Dolibarr, sinon `4452` |
| TVA déductible sur biens et services | 15, 20, et le reste de la ligne 21 | celui des achats dans Dolibarr, sinon `44566` |
| TVA déductible sur immobilisations | 19 | celui des achats dans Dolibarr (qui ne distingue pas les immobilisations), sinon `44566` |
| TVA à décaisser | 32 | celui du paiement de la TVA dans Dolibarr, sinon `44551` |
| Crédit de TVA à reporter | 22, 27 | `44567` |
| Remboursement de TVA demandé | 26 | `44583` |

DoliFisc n'utilise qu'un compte de TVA collectée et un compte de TVA déductible : si vos taux sont répartis sur plusieurs comptes, corrigez la pièce dans le grand livre.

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
