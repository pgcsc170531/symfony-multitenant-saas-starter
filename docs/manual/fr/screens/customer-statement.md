---
title: Relevé client
route: customers/customer_history
permission: customers.history
summary: Tout le compte d'un client — ventes, paiements et solde courant.
---

# Relevé client

L'historique complet du compte d'un client, et le chiffre avec lequel on règle une
discussion.

## Ce qu'il montre

Trois onglets, un seul compte :

| Onglet | Contenu |
|---|---|
| **Ventes** | Chaque vente à crédit, avec son total et ce qui reste impayé. |
| **Paiements** | L'argent que le client a remis, avec le lien vers le reçu. Le **Total** ici est l'argent reçu ; un avoir utilisé pour une vente figure aussi dans cet onglet, en ligne négative, parce qu'il explique le solde — mais ce n'est pas un paiement. |
| **Grand livre** | Le compte courant : chaque débit (vente à crédit ou avoir utilisé) et chaque crédit (paiement) par ordre de date, avec une colonne Solde. |

L'en-tête affiche le **solde dû** — le seul chiffre que le client doit aujourd'hui.

Sur un ordinateur, les quatre chiffres sous le nom tiennent sur une ligne : le solde,
le total général, ce qui reste impayé, et la décomposition qui prouve le solde. Sur un
téléphone, ils deviennent quatre onglets — **Solde**, **Total général**, **Montant
impayé**, **Décomposition** — pour que le relevé commence à l'écran au lieu d'être sous
quatre cartes empilées.

## L'imprimer

Utilisez le bouton d'impression du relevé : il produit un document daté montrant la
période, les opérations et le solde de clôture, avec le logo de la boutique. C'est ce
que vous tendez quand un client dit « j'ai déjà payé ».

> Un reçu de paiement réimprime le solde **tel qu'il était à la date de ce reçu**, pas
> le solde d'aujourd'hui. C'est voulu : une réimpression doit correspondre au papier
> remis au client.

## L'exporter

**Exporter** télécharge un tableur de l'onglet où vous êtes — tout l'onglet, pas la
page visible, donc un client avec deux mille lignes de grand livre les exporte toutes.
Le fichier s'ouvre avec le nom de votre entreprise, le nom du client et la date de
l'export, et les montants sont de vrais nombres pour qu'une colonne s'additionne dans
Excel.

| Onglet | Colonnes |
|---|---|
| **Ventes** | N° de vente, type, date, produits, quantité, sous-total, payé, impayé, total général — avec une ligne de total. |
| **Grand livre** | Date, description, débit, crédit, solde — clôturant sur le solde dû. |
| **Paiements** | Date, type, mode, référence, reçu par, montant — le total est l'argent reçu. |

## Modifier ou annuler un paiement

Seul le **super administrateur** voit les boutons Modifier et Supprimer sur une ligne
de paiement, et lui seul peut appeler le point d'entrée derrière. Un responsable peut
lire le relevé et émettre un reçu, mais pas changer l'historique.

Supprimer un paiement est une **suppression douce** — la ligne reste avec son
horodatage, pour que le compte puisse encore s'expliquer plus tard.

## Erreurs fréquentes

- Remettre à un client un nouveau reçu au lieu d'une réimpression pour un ancien
  paiement — les deux montreront des soldes différents et ressembleront à une erreur.
- Modifier le montant d'un paiement pour « corriger » la monnaie rendue au comptoir.
  Corrigez le montant seulement si l'argent lui-même était faux ; un écart de tiroir
  est un problème de caisse, pas un problème de client.

## Voir aussi

- [Clients](help/customers)
- [Recevoir un paiement](help/receive-payment)
- [Liste des paiements reçus](help/repayment-list)
