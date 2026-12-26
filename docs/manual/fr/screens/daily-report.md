---
title: Rapport quotidien
route: dailyreport, dailyreport/view, dailyreport/compile, dailyreport/sales_slip, dailyreport/pdf
permission: reports.view
summary: Le résumé de fin de journée — le compiler, le lire, l'imprimer ou l'exporter.
---

# Rapport quotidien

Un résumé figé d'une journée : ventes, paiements, retours, dépenses et caisse.
C'est le document qu'un responsable signe à la fermeture.

La page dit toujours quand elle a été **compilée**. Une journée compilée est un
instantané : les chiffres ne bougent plus tant que vous ne recompilez pas, donc
l'heure affichée est l'âge des chiffres que vous signez.

## Le compiler

1. Ouvrez **Rapport quotidien** → choisissez la date et le point de vente.
2. **Compiler** — les chiffres sont calculés et enregistrés pour cette date.
3. **Voir** pour lire, **PDF** pour imprimer ou envoyer.

Compiler de nouveau pour la même date rafraîchit les chiffres. Un rapport compilé
est un instantané : si une vente est ensuite modifiée ou supprimée, le rapport ne
change que lorsque vous le recompilez.

## À vérifier avant de signer

| Vérification | Réussit quand |
|---|---|
| Total des ventes | Correspond au Rapport des ventes pour la même date et le même point de vente |
| Règlement des ventes | Chaque moyen encaissé — espèces, virement, carte, tout autre mode nommé — **plus** le crédit accordé égale **Ventes du jour**. Le tableau **Modes de paiement** y aboutit ; s'il ne peut pas boucler, une ligne ambre **Ne correspond pas aux ventes** nomme l'écart |
| Ventes nettes | **Ventes du jour** moins **Retours** — ce que la journée a réellement encaissé |
| Espèces | Correspond au tiroir compté (la ligne espèces du rapport ne compte que les espèces des ventes — les règlements et remboursements sont listés à part) |
| Virements / carte | Correspondent aux alertes bancaires et aux tickets de carte |
| Paiements reçus | Correspondent à l'argent réellement remis (y compris les paiements contre du crédit des jours précédents) |
| Dépenses | Chaque paiement fait aujourd'hui y figure, avec un motif |
| Retours | Chaque article retourné est enregistré, avec la marchandise de retour en rayon |
| Solde dû | Correspond au total dû par les clients sur l'écran Clients — la dette de toute l'entreprise, pas celle du jour ; la liste en dessous doit y aboutir |
| Avoirs clients | Correspond au total des soldes créditeurs sur l'écran Clients (ce que la caisse propose comme **Avoir disponible**) |
| Vérification des caisses | Le bandeau lit **Toutes les caisses ont remonté**. S'il nomme une caisse, cette caisse détient encore des ventes non synchronisées et les chiffres sont incomplets. |

Tout ce qui ne correspond pas doit être expliqué le jour même.

## Imprimer le rapport de fin de journée

**Imprimer / PDF** produit le papier du jour en **fichier PDF** — A4, un seul
document, autant de pages que la journée en demande. Il imprime le même instantané
compilé que cette page, mis en page comme des pages comptables. Le fichier peut
s'imprimer, ou s'archiver et s'envoyer (e-mail, WhatsApp) exactement tel qu'il a été
produit : le même jour donne toujours le même papier.

- un **grand livre** en haut, groupé en **Ventes**, **Paiements** et **Dépenses** :
  - **Ventes à crédit** est le nouveau crédit accordé **aujourd'hui** (ils ont pris
    la marchandise, ils n'ont pas encore payé) ;
  - **Paiements reçus** est l'argent que les clients ont réellement remis
    **aujourd'hui** — il couvre aussi les paiements contre une vente d'il y a
    plusieurs jours et un avoir payé d'avance ;
  - **Solde dû** n'est pas un chiffre du jour. C'est la créance de toute l'entreprise
    à l'instant où le rapport a été compilé : tout ce que chaque client doit encore,
    jours précédents compris. Une vente à crédit aujourd'hui l'augmente, un paiement
    aujourd'hui le diminue ;
  - **Avoirs clients** est l'autre face de la même pièce : l'argent que les clients
    vous ont laissé (paiements d'avance) et que la caisse dépense sur leur vente
    suivante. Il reste sur sa propre ligne plutôt que d'être compensé avec les
    dettes, parce que l'avoir d'un client n'est pas le paiement d'un autre ;
- **les deux listes derrière ces chiffres** — chaque client qui doit et chaque client
  dont l'argent est en avoir, chacun avec son téléphone, le montant, et un **Total**
  qui aboutit à la ligne du dessus. Un compte dont la fiche client a été supprimée
  apparaît encore, en `#<id>` : l'argent est toujours dû ;
- **les modes de paiement sous leur propre nom** — espèces, virement, carte, avoir et
  tout autre mode accepté par la boutique, chacun sur sa ligne, pour que les lignes de
  paiement plus **Ventes à crédit** aboutissent à **Ventes nettes** ;
- **la liste des paiements reçus** montre le numéro de reçu et l'heure de chaque
  paiement, pour que toute ligne se retrouve jusqu'à son reçu ;
- **un tableau par section de la journée** — articles vendus, stock reçu, modes de
  paiement, dépenses, règlements, retours, bons de commande, meilleurs clients,
  responsabilité des caissiers — chacun avec un **Total** des lignes au-dessus. Une
  section vide est quand même imprimée, marquée *Aucun enregistrement*, pour que rien
  ne puisse être omis du papier sans qu'on le voie ;
- une ligne **préparé par** et une ligne **approuvé par** au bas de la dernière page,
  à signer à la main ;
- le pied de **chaque** page porte la ligne du logiciel, **Page n sur m** et un
  **QR code**.

## Vérifier un rapport imprimé

Le QR code du pied de page est le contrôle d'authenticité du papier. Le scanner ouvre
une page publique (sans connexion) qui répond à une question : **ce rapport a-t-il été
produit par cette entreprise pour ce jour-là ?**

- **Document authentique** — le rapport est dans nos archives ; la page montre la date,
  le point de vente, la date de compilation et les chiffres principaux, pour qu'on les
  compare avec la feuille en main.
- **Non vérifié** — le lien ne correspond à aucun rapport archivé. Le papier a pu être
  modifié, ou le lien mal recopié.

La page ne montre jamais de noms de clients ni le rapport complet — seulement que la
feuille est la vôtre et quels étaient ses totaux. Recompiler le même jour produit un
nouveau code : une feuille imprimée avant la recompilation ne sera plus vérifiée —
réimprimez-la après avoir recompilé.

## Imprimer le relevé de vente du propriétaire

Le bouton **Imprimer le rapport des ventes** (ici et sur la caisse) donne le papier
qu'un caissier ou un responsable remet au propriétaire. Deux formes, les mêmes
chiffres :

- **Résumé seul** — un reçu 80 mm pour le rouleau de la caisse : les ventes du jour,
  espèces / virement / carte, les articles vendus et les commandes, puis ouverture /
  vendu / clôture.
- **Avec les articles** — un **PDF A4** (`daily-sales-report-<date>.pdf`) qu'on
  imprime, qu'on envoie par e-mail ou sur WhatsApp tel qu'il est sorti du système :
  les mêmes chiffres d'argent dans un bloc réglé, l'**ouverture / ajout / vendu /
  clôture** du jour en quantité et en valeur de détail, et une ligne par produit —
  **ouverture, + ajout, − vendu, clôture, jours de stock, valeur** — aboutissant à ces
  totaux. Une ligne **Préparé par / Approuvé par** est en bas pour les signatures à la
  main.

**Jours de stock** dit combien de temps la quantité de clôture tiendra au rythme de
vente propre au produit sur les 7 derniers jours (`clôture ÷ ventes moyennes par
jour`). Un produit qui n'a rien vendu dans cette semaine affiche un tiret. Ce n'est
**pas** une date de péremption — les dates de péremption vivent sur le rapport des
expirations, où la colonne est vraiment le nombre de jours avant l'expiration du lot.

Un produit dont les chiffres ne bouclent pas (après un inventaire physique ou une
correction manuelle du stock, par exemple) est marqué **Écart** dans sa ligne —
vérifiez cette ligne avant de signer.

Le relevé utilise les mêmes chiffres que cette page : ce que lit le propriétaire est
ce que vous vérifiez ici.

## Erreurs fréquentes

- Compiler à 16 h et le considérer comme la journée — les ventes de la soirée
  manqueront.
- Compiler avant que les règlements du soir soient enregistrés.
- Signer un rapport où la caisse et le tiroir ne concordent pas « pour régler ça
  demain ».

## Voir aussi

- [Rapport des ventes](help/sales-report)
- [Liste des paiements reçus](help/repayment-list)
- [Responsable — superviser un service](help/manager-shift)
