# Développement

Outillage, références et laboratoire : voir [`.agents/skills/dolifisc/SKILL.md`](../.agents/skills/dolifisc/SKILL.md). Conventions : [`.agents/rules/dolifisc.md`](../.agents/rules/dolifisc.md).

## Architecture

| Fichier | Rôle |
|---|---|
| `class/collector.class.php` | lit les lignes de factures et de notes de frais, et la part exigible de chaque pièce |
| `class/exigibility.class.php` | fonctions pures : part exigible (débits, encaissements) |
| `class/classifier.class.php` | fonctions pures : catégories indépendantes du formulaire et anomalies |
| `class/aggregator.class.php` | catégories vers lignes d'un formulaire, avec détail |
| `class/calculator.class.php` | arrondis, négatifs, reports, saisies, formules |
| `class/forms/` | définition des formulaires (champs, formules, reports, contrôles) et registre ; `taxform.class.php` regroupe les cadres de taxes communs |
| `class/periods.class.php` | fonctions pures : périodes proposées et échéances |
| `class/entries.class.php` | écriture comptable de la CA3 : lignes, contrôles, enregistrement et suppression dans le grand livre |
| `class/declaration.class.php` | déclaration : calcul, états, écriture ; chaque changement verrouille la ligne et refuse un objet dont l'état est dépassé |
| `class/settings.class.php` | contexte, comptes et journal des écritures |
| `class/consistency.class.php` | comparaison avec la comptabilité |

Le collecteur n'utilise pas `tax_by_rate()` de Dolibarr, qui compte en double la TVA sur les encaissements réglés sur plusieurs périodes.

## Ajouter un formulaire

1. Créer `class/forms/form<code>.class.php`, qui étend `DoliFiscForm` (ou `DoliFiscTaxForm`) : `defineFields()` (un champ n'utilise dans une formule que des champs définis avant lui), `getSections()`, `amountDue()`, `creditAmount()`, et au besoin `bucketsFor()`, `negativeTarget()`, `check()`, `carryOver()`, `defaults()`, `consistency()`, `periodWarnings()`, `periodKind`, `collects`, `sources`, `$mainFields` (cases toujours affichées ; vide : rien n'est replié) et `$summaryFields` (cases du résumé) ; `sources` donne les formulaires dont des valeurs sont reprises : seuls ceux-là sont lus.
2. Déclarer la classe dans `DoliFiscForms::CLASSES` et `REGIMES` (`class/forms/registry.class.php`) et son échéance dans `DoliFiscPeriods::deadline()`.
3. Ajouter le PDF officiel dans `dev/cerfa/<millésime>/` et documenter sa source dans le `README.md` du dossier.
4. Ajouter les traductions, le menu éventuel et les tests.

## Ajouter un millésime

1. Placer le nouveau PDF officiel dans `dev/cerfa/<année>/`.
2. Créer une classe (en général une sous-classe de la précédente) avec `vintage`, les champs modifiés, et l'ajouter **au registre** sans retirer l'ancienne : les déclarations des années passées continuent de l'utiliser.
3. Relire chaque case de la page de saisie face au PDF officiel.

## Tests

```bash
dev/checks/phpstan.sh            # analyse statique (0 erreur, sans ajout à la baseline)
dev/tests/run.sh unit            # fonctions pures, sans labo
dev/tests/run.sh lang            # clés de traduction, sans labo
dev/lab/up.sh                    # labo (à relancer après chaque modification)
dev/tests/run.sh seed            # jeu de données (2026-02 à 2026-05)
dev/tests/run.sh integration     # montants attendus, états, écritures, créations simultanées ; supprime les déclarations du labo, active la comptabilité et y crée un exercice 2026
dev/tests/run.sh http            # pages, actions, jetons, droits, écritures
dev/lab/down.sh                  # arrête le labo depuis n'importe quel environnement ; un surveillant l'arrête aussi après LAB_IDLE_TIMEOUT s sans requête (4 h par défaut, 0 pour désactiver)
```

`seed` ne crée les données qu'une fois : après une modification de `seed.php`, repartir d'un labo neuf (`dev/lab/up.sh --reset`, qui efface le labo). `http` suppose un labo fraîchement passé par `integration`. Après les tests, `dev/lab/var/log/php-error.log` doit être vide.

### Vérification des pages dans un navigateur

```bash
dev/setup/fetch-tools.sh browser                  # une fois : Chromium sans interface, dans dev/tools/
dev/lab/browse.sh custom/dolifisc/index.php       # capture dans dev/lab/var/screenshots/ (labo lancé)
```

`browse.sh` ouvre la page connecté en administrateur et signale les erreurs JavaScript, les requêtes en échec et les nouvelles erreurs PHP. Il peut aussi cliquer, remplir des champs et enchaîner des pages : `dev/lab/browse.sh --help`. Attention aux captures d'un labo qui contient une base de production importée : elles montrent des données réelles.
