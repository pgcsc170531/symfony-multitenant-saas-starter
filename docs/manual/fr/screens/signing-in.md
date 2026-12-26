---
title: Connexion
route: auth/admin, auth/login
summary: Comment se connecter, ce que chaque rôle voit après la connexion, et quoi faire quand un mot de passe est refusé.
---

# Connexion

Une seule connexion pour tout le système. Ce que vous voyez ensuite dépend de votre rôle,
pas de cet écran.

## Se connecter

1. Ouvrez l'adresse de la boutique dans le navigateur (elle devrait être enregistrée sur
   la caisse comme icône d'écran d'accueil).
2. Saisissez votre **e-mail** et votre **mot de passe**.
3. Vous arrivez sur le **Tableau de bord**, ou directement sur la **Caisse** si votre rôle
   est limité au comptoir.

La langue se change sur l'écran de connexion — anglais, français ou arabe.

## Après la connexion, selon le rôle

| Rôle | Premier écran | Ce qu'il peut atteindre |
|---|---|---|
| Super administrateur | Tableau de bord | Tout |
| Administrateur | Tableau de bord | Tout sauf les actions réservées au propriétaire |
| Responsable | Tableau de bord | Son point de vente : ventes, stock, remboursements, rapports |
| Personnel | Caisse | Le comptoir, les factures en attente |
| Livreur | Tableau de bord | Les livraisons de la boutique en ligne |

## Problèmes de mot de passe

- **Oublié :** seul un administrateur peut le réinitialiser (Paramètres → Utilisateurs →
  Changer le mot de passe). Il n'y a pas de réinitialisation par e-mail dans ce logiciel
  — demandez.
- **Refusé alors qu'il est correct :** vérifiez l'e-mail, pas le nom. La connexion c'est
  l'adresse e-mail, exactement telle que l'administrateur l'a saisie.
- **Compte suspendu :** le message le dit ; demandez à l'administrateur de le réactiver
  ou de changer le rôle.

## Les habitudes de sécurité qui comptent ici

| Habitude | Pourquoi |
|---|---|
| Votre propre connexion seulement | Chaque vente, remise et suppression est estampillée du compte |
| Se déconnecter sur un appareil partagé | La personne suivante hérite de vos permissions |
| Jamais sur le téléphone d'un inconnu | Les sessions restent valables jusqu'à la déconnexion |

## Erreurs fréquentes

- Deux personnes sur un seul compte « parce que c'est plus simple » — ensuite personne ne
  peut être tenu pour responsable d'un écart de tiroir.
- Changer son mot de passe pour quelque chose que le comptoir connaît.
- Laisser une session ouverte sur la tablette de la boutique toute la nuit.

## Voir aussi

- [Caisse](help/pos)
- [Tableau de bord](help/dashboard)
- [Caisse — une journée au comptoir](help/cashier-day-at-the-till)
