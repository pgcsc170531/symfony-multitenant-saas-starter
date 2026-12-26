---
title: Paramètres — Modes de paiement
route: setting/payment_methods, setting/addpaymentmethod, setting/editpaymentmethod
permission: settings.payment_methods
summary: Les façons dont les clients peuvent payer, et lesquelles existent à la caisse.
---

# Paramètres — Modes de paiement

La liste dans laquelle le caissier choisit à l'encaissement. Chacun est aussi un poste
dans chaque rapport : les noms comptent.

## Les modes intégrés

| Mode | Se comporte comme |
|---|---|
| **Espèces** | De l'argent dans le tiroir. |
| **Virement** | De l'argent sur la banque / le compte. |
| **Carte** | Terminal de carte. |
| **Crédit client** | Le client **ne paie pas** maintenant : la vente va sur son compte. |
| **Acompte utilisé** | Le client paie avec de l'argent déjà détenu sur son compte. |

> Le crédit client et l'acompte utilisé ressemblent à des modes ordinaires dans la
> liste mais se comportent tout autrement en comptabilité. Ne les supprimez pas, et
> n'ajoutez pas un second mode « crédit » à côté du crédit client — chaque rapport se
> couperait.

## Ajouter un mode

Servez-vous-en pour un vrai canal que vous utilisez (par exemple le paiement mobile).
Donnez-lui un nom que le personnel prononce à voix haute. Les nouveaux modes
apparaissent dans la liste de paiement de la caisse et obtiennent leur propre poste
dans la répartition des paiements.

Deux modes ne peuvent pas partager un nom : les reçus n'impriment que le nom, donc deux
« Espèces » seraient indiscernables. L'écran refuse le second.

## En supprimer un

Un mode qu'une vente, un paiement ou une ligne de grand livre utilise déjà ne peut pas
être supprimé. L'écran dit combien d'enregistrements l'utilisent et retire le bouton
**Supprimer** — ouvrez le mode et réglez son **Statut** sur *Inactif* à la place. Un
mode inactif disparaît de la liste de paiement de la caisse mais continue d'expliquer
les paiements déjà enregistrés avec lui.

Un mode que rien n'a encore utilisé peut être supprimé, et sa ligne part avec lui.

## Erreurs fréquentes

- Ajouter « Crédit » à côté du crédit client — deux postes de crédit, aucun ne
  s'additionne juste.
- Renommer Espèces en « Espèces (comptoir) » en milieu d'année : les rapports gardent
  l'ancien nom pour les ventes passées, donc la répartition montre les deux.
- Supprimer un mode pour ranger la liste déroulante, puis découvrir que la répartition
  des paiements ne s'équilibre plus.

## Voir aussi

- [Caisse](help/pos)
- [Rapport des ventes](help/sales-report)
