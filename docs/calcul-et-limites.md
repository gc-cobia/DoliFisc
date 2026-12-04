# Règles de calcul et limites

Ces règles sont des choix du module, établis à partir des formulaires et des notices 2026 de la CA3 et de la CA12. Elles ne constituent pas un conseil fiscal : faites-les confirmer pour votre situation. Les tableaux de lignes ci-dessous sont ceux de la CA3 ; ceux de la CA12 et de la CA12A sont indiqués plus bas.

## Pièces reprises

- Factures clients et fournisseurs validées (standard, remplacement, avoir, acompte, situation), y compris classées payées ou abandonnées. Jamais les brouillons ni les pro forma.
- Notes de frais approuvées ou payées, ligne par ligne selon la date de la dépense, traitées comme des dépenses en France.
- Les montants viennent des lignes de facture, en monnaie de la société.
- Ne sont **pas** repris : paiements divers, écritures comptables saisies à la main, dons, subventions, cessions sans facture, opérations hors de ces trois types de pièces.

## Exigibilité

| Cas | Date retenue |
|---|---|
| Sur les débits | date de la facture |
| Sur les encaissements | date des règlements, au prorata de la somme réglée |
| Vente sans TVA française (export, livraison intracommunautaire, service à un assujetti étranger) | date de la facture (choix du module, à confirmer) |
| Acquisition intracommunautaire de biens | date de la facture, au plus tard le 15 du mois suivant la livraison |
| Importation, service acheté à l'étranger | date de la facture (choix du module, à confirmer) |
| Autoliquidation interne (sous-traitance du BTP...) | réglage Dolibarr des achats |
| Acompte | encaissement (sauf services avec option pour les débits) |
| Note de frais | réglage des achats de services (en général le paiement) |

- Les règles « date de la facture » des ventes sans TVA, des importations et des services étrangers ne sont pas précisées par la notice de la CA3 : confirmez-les.
- Acquisition intracommunautaire : la date de livraison n'est connue que par le champ « date du fait générateur de la taxe » de la facture fournisseur, s'il est renseigné. Sinon, la date de la facture est retenue, même au-delà du 15 du mois suivant la livraison.
- Règlement partiel : seule la part réglée est retenue ; un trop-perçu n'est pas taxé deux fois ; un remboursement vient en moins.
- Facture soldée par un acompte déjà facturé : la part couverte par l'acompte n'est pas reprise une seconde fois. Avec l'option Dolibarr « les acomptes sont de simples règlements », la facture d'acompte est ignorée.
- Ligne de remise ou de déduction d'acompte sur une facture ne comportant que des services : elle suit l'exigibilité des services. Sur une facture mêlant biens et services, elle suit celle des biens.
- Une ligne issue d'un avoir n'est pas reprise : l'avoir est déjà compté pour lui-même.
- Facture abandonnée : sur les encaissements, la part reçue est reprise ; sur les débits elle est exclue et signalée. Une facture remplacée est ignorée au profit de sa remplaçante.
- Avoir sur les encaissements : repris lorsqu'il est remboursé ou imputé.
- Signe des avoirs : selon la configuration de Dolibarr, leurs lignes sont enregistrées négatives ou positives. DoliFisc se base sur le total de la pièce ; les lignes de sens contraire à l'intérieur d'un avoir le restent.

## Classement des ventes

| Situation | Lignes |
|---|---|
| Vente avec TVA française | A1 (A2 pour un compte de cession) et ligne de taux (08, 09, 9B, 10, 11, T1 à T6, 13) |
| Biens vers un assujetti de l'UE (numéro de TVA), sans TVA | F2 |
| Biens hors UE, sans TVA | E1 |
| Services à l'étranger, ventes exonérées, sous-traitance sans TVA | E2 |
| Particulier de l'UE au taux d'un autre État | E3 (signalé) |
| Monaco | comme la France, TVA aussi en « dont » ligne 18 |
| Avoir | B5 (taxé) ou F8 (non taxé) ; TVA en ligne 21, rappelée en 21c |

Une vente sans TVA à un client sans pays n'est pas reprise (erreur). F3 et F7 passent par une règle de classement.

## Classement des achats

| Situation | Lignes |
|---|---|
| TVA facturée par un fournisseur français | 19 (compte d'immobilisation) ou 20 |
| Avoir d'un fournisseur | 15 |
| Acquisition intracommunautaire de biens | B2, ligne de taux, 17, et 19 ou 20 |
| Service d'un assujetti non établi | A3, ligne de taux, 19 ou 20 |
| Importation | A4, I1 à I6, 19 ou 20, et « dont » ligne 24 |
| Autoliquidation interne (case « autoliquidation » de la facture, sans TVA facturée) | A2, ligne de taux, 19 ou 20 |
| Case « autoliquidation » mais TVA facturée par un fournisseur français | achat ordinaire (19 ou 20), signalé |
| Avoir d'une opération autoliquidée | aucune base ; TVA collectée annulée en ligne 21 (rappelée en 21c), TVA déduite reversée en ligne 15, signalé |
| TVA étrangère (fournisseur sans numéro de TVA français) | non déduite (erreur) |

B3 (énergie), B4, F1 et F6 passent par une règle de classement. En autoliquidation, le taux est celui de la ligne, sinon celui du produit, sinon le taux par défaut.

## Montants

- Chaque case est arrondie à l'euro le plus proche (0,50 compte pour 1), après addition des montants non arrondis.
- Aucune case n'est négative : un total négatif est reporté (A1 vers B5 ; E1, E2, E3, F2, F3 et F7 vers F8 ; TVA brute vers 21 ; 19 et 20 vers 15) et signalé sur la fiche. Les autres lignes (A2, qui mêle cessions et achats autoliquidés, A3, A4, B2 à B4...) n'ont pas de ligne de régularisation : un total négatif n'y est **pas** repris, la fiche et l'onglet « Anomalies » l'affichent en erreur et la confirmation de validation le rappelle.
- Ligne 16 = TVA des lignes de taux + 15 + 5B. Ligne 23 = 19 + 20 + 21 + 22 + 2C. Ligne 25 ou TD selon le signe de 23 - 16. Ligne 27 = 25 - 26 - AA. Ligne 28 = TD - X5. Ligne 32 = 28 + 29 + Z5 - AB.
- Ligne 22 : ligne 27 de la dernière CA3 validée ou déposée dont la période précède.
- La case « néant » est cochée lorsqu'aucun montant n'est renseigné.

## CA12, CA12A et 3514

| Opération | CA12 | CA12A |
|---|---|---|
| Ventes taxées | ligne du taux (5A à 10) | 04 à 09 |
| Cession d'immobilisation | 11 | 10 |
| Acquisition intracommunautaire de biens | ligne du taux | 13 |
| Service d'un assujetti non établi | AC | 9C |
| Achat d'énergie imposable | AA | 9B |
| Autre achat à un non-établi | AB | 12 |
| Autoliquidation interne | 13 | 12 |
| Importation | écartée (erreur) | I1 à I6 |
| Immobilisations / autres biens et services | 23 / 20 | 17 / 18 |
| TVA d'un avoir client / d'un avoir fournisseur | 25 / 18 | 20 / 14 |
| Vente d'un assujetti non établi | 4B | 02 |

Le 3514 ne tire des factures que la TVA collectée (05) et déductible (06) du semestre, et seulement si le semestre dégage un crédit. Les acomptes sont rattachés aux semestres civils, y compris pour un exercice décalé.

## Limites : à contrôler vous-même

- **Droit à déduction** : DoliFisc déduit la TVA enregistrée sur les achats et les frais. Il ne détecte pas les exclusions (véhicules de tourisme, certains carburants, hébergement des dirigeants et salariés, cadeaux...) ni les déductions partielles : corrigez les pièces, ou utilisez les règles de classement.
- **Coefficient de taxation** : la case 22A est reportée telle que saisie, sans être appliquée aux montants.
- **Importations** : la base est le montant hors taxe de la facture fournisseur, et non la valeur en douane. Comparez avec les montants préremplis par l'administration (données douanières).
- **Non calculés** : TVA sur la marge, franchise en base, assujetti unique, groupe TVA, produits pétroliers, accises, droits d'auteur, taxe de 13 % en Corse. Les taxes assimilées (3310-A, cadres correspondants de la CA12 et CA12A) sont à saisir.
- **Bien déjà situé en France acheté à un fournisseur non établi** : il relève de B4 (et le vendeur de F7), mais n'est pas détecté ; il est traité selon le pays du fournisseur. Utilisez une règle de classement.
- **Services d'un non-établi** : ils vont en A3 (art. 283-2). Ceux qui relèvent de l'article 283-1 (B4) ne sont pas distingués.
- **Monaco** : la TVA des ventes à Monaco est rappelée ligne 18 ; confirmez que ce montant correspond à ce que la notice attend dans votre cas.
- **DOM et échanges avec l'outre-mer** : l'autoliquidation d'un achat de services sans TVA entre territoires français n'est pas décidée automatiquement (anomalie, sauf si la case « autoliquidation » est cochée).
- **Achats à l'étranger sans TVA** : ils sont présumés autoliquidés. Un achat exonéré ou hors champ doit être écarté ou reclassé par une règle.
- **Corrections d'erreurs passées** : une facture saisie ou modifiée après la validation de sa période n'est pas rattrapée automatiquement sur la période suivante (sur les débits) : ajoutez-la à la main.
- Les seuils et les formulaires sont ceux en vigueur en 2026 (3514 : version 2015, 3519 : version 2017, dernières publiées). La CA12 des exercices clos en décembre 2026 pourra avoir une nouvelle version.
