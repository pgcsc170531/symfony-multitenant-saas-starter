---
title: Paramètres — Points de vente
route: setting/outlets, setting/addoutlet, setting/editoutlet
permission: settings.outlets
summary: Les branches. Chacune a son propre stock, ses ventes et ses mentions de reçu.
---

# Paramètres — Points de vente

Un point de vente est une branche : une boutique, un magasin, un comptoir. Le stock,
les ventes, le personnel et les rapports sont tous enregistrés sur un point de vente.

## Ce que porte un point de vente

| Champ | Utilisé sur |
|---|---|
| Nom, adresse, téléphone | Reçus et factures |
| Pied de reçu | La ligne imprimée au bas de chaque ticket |
| Base de données de la branche | Où sont écrites les données de cette branche (installations multi-branches) |

## En ajouter un

1. **Ajouter un point de vente** → un nom et une adresse qu'un client reconnaîtrait.
2. Réglez le pied de reçu — c'est votre ligne de remerciement et votre politique de
   retour.
3. Enregistrez, puis donnez du stock au point de vente dans [Inventaire](help/inventory).

Un nouveau point de vente démarre vide : pas de stock, pas de ventes, et personne
d'affecté tant que vous ne le réglez pas sur un utilisateur.

## Comportement multi-branches

- Les ventes, le stock et les rapports sont par point de vente.
- Une caisse ne voit que les factures en attente et le stock de son propre point de
  vente.
- Le super administrateur peut rapporter sur tous les points de vente ; tous les
  autres voient le leur.

## Erreurs fréquentes

- Créer un second point de vente pour la même boutique physique (« Boutique » et
  « Boutique 2 ») : les ventes se coupent en deux et chaque rapport est faux.
- Renommer un point de vente pour refléter une nouvelle adresse — les anciens reçus
  gardent le nom avec lequel ils ont été imprimés, ce qui est correct, mais dites au
  personnel que le nom à l'écran a changé.
- Ouvrir un point de vente et n'y affecter personne.

## Voir aussi

- [Paramètres — Utilisateurs](help/settings-users)
- [Inventaire](help/inventory)
- [Scénario multi-points de vente](help/run-the-shop)
