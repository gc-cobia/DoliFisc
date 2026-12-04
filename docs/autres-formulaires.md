# Autres formulaires : 3310-A, CA12, CA12A, 3514, 3519

La préparation, la vérification, la validation et le dépôt se déroulent comme pour la [CA3](utilisation-ca3.md). Cette page ne décrit que ce qui change.

## Quels formulaires pour mon régime

Réglez le régime dans la configuration de DoliFisc. Les formulaires du régime sont présentés en premier à la création et le tableau de bord affiche les échéances de ceux qui se déposent à date fixe (CA3, CA12, 3514, CA12A). Les autres formulaires restent accessibles.

| Régime | Formulaires |
|---|---|
| Réel normal (mensuel ou trimestriel) | CA3, annexe 3310-A, 3519 |
| Réel simplifié (jusqu'en 2026) | CA12, acomptes 3514, 3519 |
| Simplifié agricole | CA12A |

Le régime simplifié (hors agricole) est supprimé au 1er janvier 2027. DoliFisc avertit pour un exercice CA12 ou un semestre 3514 commençant à partir de cette date, et pour un exercice CA12 commencé avant mais terminé après (période de transition à vérifier).

## Reports entre déclarations

Un montant n'est repris d'une autre déclaration que si celle-ci est **validée ou déposée**. Si elle est encore en brouillon, la fiche le signale : validez-la, puis « Recalculer ».

| Case | Reprise de |
|---|---|
| CA3 ligne 22 | ligne 27 de la CA3 précédente |
| CA3 ligne 29 | total du 3310-A de la même période (sauf annexe « déposée sans CA3 ») |
| CA12 ligne 24 | ligne 51 de la CA12 précédente |
| CA12 lignes 30 (acomptes 1 et 2), 58 | ligne 03 des 3514 payés en juillet et en décembre de l'exercice |
| CA12 ligne 17 | remboursements demandés sur ces 3514 (ligne 08) |
| CA12 ligne AE | crédit imputé sur ces 3514 |
| CA12A ligne 19 | ligne 38 de la CA12A précédente |
| 3514 ligne 01 | 55 % (juillet) ou 40 % (décembre) de la ligne 57 de la dernière CA12 close avant le paiement |
| 3514 ligne 02 | ligne 52 de cette CA12, diminuée de ce qui a déjà été imputé |
| 3519 montant | même période : CA3 ligne 26, sinon 3514 ligne 08, sinon cadre VII de la CA12 ou CA12A |

Une saisie à la main remplace toujours la valeur reprise.

## 3310-A (taxes assimilées)

- Aucune case ne vient des factures : saisissez les bases, quantités et montants. Les taxes à taux ou tarif imprimé sur le formulaire sont calculées, ainsi que les tableaux de détail et le total.
- Les quantités (kilomètres, hectolitres, véhicules...) acceptent les décimales.
- Validez l'annexe, puis recalculez la CA3 de la même période.
- Cochez « Annexe déposée sans déclaration CA3 » si vous n'êtes pas redevable de la TVA : les cases de paiement et de signature de la page 1 sont alors remplies et le total n'est pas reporté sur une CA3.

## CA12 (3517-S-SD)

- La période est l'exercice : choisissez-le dans la liste (établie à partir du mois de début d'exercice réglé dans Dolibarr) ou indiquez ses dates avec « Autre période » (deux ans au plus). Un exercice qui ne se termine pas le 31 décembre est imprimé en CA12 E.
- Échéance indicative : deuxième jour ouvré suivant le 1er mai pour une clôture au 31 décembre, sinon dans les trois mois de la clôture.
- Les importations n'ont pas de ligne : l'opération entière est écartée avec une erreur (un importateur relève en principe du réel normal).
- La TVA des avoirs clients est portée ligne 25, celle des avoirs fournisseurs ligne 18.
- Les taxes assimilées (lignes 36 à 94), les accises et la demande de remboursement (cadre VII) sont à saisir. La ligne 57 sert de base aux acomptes suivants.
- Remboursement : au moins 150 € en fin d'exercice, sauf cessation (option à cocher, sans case sur le formulaire). Les lignes 50 et 52 ne peuvent dépasser le crédit de la ligne 49.

## CA12A (3517-AGR-SD)

- Mêmes principes ; échéance d'un exercice décalé : avant le 5 du cinquième mois suivant la clôture.
- Les acomptes trimestriels versés (formulaire 3525 bis) ne sont pas préparés par DoliFisc : saisissez leur total ligne 25.

## 3514 (acompte du régime simplifié)

- Le nom du signataire réglé dans la configuration est imprimé dans le cadre « Signature » ; la signature manuscrite reste à apposer.
- La période est un semestre civil : premier semestre pour l'acompte de juillet, second pour celui de décembre.
- Sans CA12 validée dans DoliFisc, saisissez la ligne 01 à la main.
- Si la ligne 57 de la CA12 est inférieure à 1 000 €, aucun acompte n'est dû et la mention « Dispense de paiement » est proposée.
- La ligne 04 (suspension) et la modulation du montant sont à votre appréciation.
- La partie 2 (lignes 05 à 07) n'est remplie que si le semestre dégage un crédit. Remboursement : au moins 760 €, au plus la ligne 07, et pas d'acompte à payer en même temps.

## 3519 (demande de remboursement)

- Créez-le pour la même période que la déclaration qui fait apparaître le remboursement.
- Minimum : 760 €, ou 150 € pour une période se terminant en décembre (hors 3514).
- Le montant doit être celui de la déclaration d'origine. Sans déclaration d'origine, ou si elle est annuelle (cadre VII), un avertissement s'affiche.
- Joignez les justificatifs demandés par le formulaire ; DoliFisc ne les prépare pas.
