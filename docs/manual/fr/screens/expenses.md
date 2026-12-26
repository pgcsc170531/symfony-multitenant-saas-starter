---
title: Dépenses
route: expenses/view, expenses, expenses/addNewExpenses, expenses/editExpenses, expenses/searchExpenses
permission: expenses.view
summary: L'argent qui sort du business et qui n'est pas du stock — et ses catégories.
---

# Dépenses

Loyer, carburant, salaires, transport, réparations. L'argent dépensé pour garder la
boutique ouverte, tenu séparé des achats de stock pour que le chiffre du bénéfice
veuille dire quelque chose.

## La liste

- Filtrez par plage de dates, point de vente et catégorie.
- Chaque ligne affiche la date, la catégorie, le motif, le montant et qui l'a saisie.
- **Ajouter**, **Modifier** et **Supprimer** sont des permissions distinctes.

## Export

**Exporter vers Excel** télécharge les dépenses qui correspondent aux filtres en cours —
numéro, catégorie, point de vente et plage de dates — avec une ligne de total au pied. Une
plage sans dépense ne donne que les en-têtes de colonnes.

## Saisir une dépense

1. **Ajouter une dépense** → choisissez la **catégorie** dans la liste de recherche (la
   saisie filtre la liste ; vous devez cliquer la catégorie, pas seulement la taper), puis
   le montant.
2. Choisissez le point de vente et la date.
3. Écrivez un **motif** qu'un étranger pourrait comprendre (« gazole du groupe, semaine
   12 »).
4. Enregistrez, puis imprimez le justificatif si votre boutique en demande une signature.

> Chaque dépense réduit le bénéfice. C'est le but — mais c'est aussi pourquoi le champ du
> motif compte plus que tous les autres champs de ce formulaire.

## Catégories

`expenses/expense_category` gère la liste. Gardez-la courte et stable : les rapports
comparent mois après mois, et renommer une catégorie casse cette comparaison.

## Dépenses ou bons de commande ?

| | Dépenses | Bons de commande |
|---|---|---|
| Quoi | Coûts de fonctionnement | Stock que vous revendrez |
| Le stock change | Non | Oui |
| Apparaît dans le bénéfice | Oui | Seulement comme coût des marchandises vendues |

Mettre des achats de stock dans **Dépenses** compte deux fois le coût dans votre bénéfice.

## Erreurs fréquentes

- Enregistrer un achat de stock comme une dépense.
- Des motifs vagues (« divers », « boutique ») que personne ne peut vérifier un an après.
- Antidater une dépense dans un mois clôturé — les rapports de ce mois changent.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Voir | `expenses.view` |
| Ajouter / Modifier / Supprimer | `expenses.add` / `expenses.edit` / `expenses.delete` |

## Voir aussi

- [Catégories de dépenses](help/expense-categories)
- [Bénéfice et perte](help/profit-and-loss)
