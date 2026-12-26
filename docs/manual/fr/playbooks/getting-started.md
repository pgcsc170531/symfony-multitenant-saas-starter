---
title: Premiers pas — vos six premières transactions
summary: Un petit essai. Six transactions qui touchent chaque chiffre du système, avec les chiffres que vous devez voir après chacune.
---

# Premiers pas — vos six premières transactions

C'est la façon la plus rapide d'apprendre le logiciel, et la plus rapide de prouver qu'une
installation neuve fonctionne. Vous ferez **six transactions**. Ensemble, elles écrivent
dans chaque partie du système d'argent : ventes, crédit client, paiements, acomptes,
retours et dépenses.

Après les six, la Liste des ventes, le Rapport des ventes, le Relevé client, le Rapport
quotidien et le Bénéfice et perte doivent tous raconter la même histoire. S'ils le font, la
boutique est bien configurée et la personne que vous formez maintenant comprend comment
cela marche.

Prévoyez environ **45 minutes**.

> Faites cela sur une **installation neuve ou une copie de la base**, pas sur des données
> réelles. Si la journée a déjà des ventes, chaque total ci-dessous sera décalé de ce
> montant.

## Avant de commencer

Mettez en place ces trois choses :

| Ce qu'il faut | Comment |
|---|---|
| Un produit | **Produits → Ajouter un produit.** Sucre 1 kg — achat **400**, détail **500**. |
| Un stock de 10 | Un **Bon de commande** réceptionné, ou le stock d'ouverture dans le formulaire du produit. Confirmez que **Inventaire** affiche **10**. |
| Un client | **Clients → Ajouter un client.** Nom : Aisha. Mobile : peu importe. |

### L'exemple

Chaque étape ci-dessous utilise le même produit, le même client et les mêmes prix, pour que
les chiffres s'additionnent. Le symbole monétaire vient de **Paramètres → Paramètres
système** ; ignorez-le, ce sont les nombres qui comptent.

| | |
|---|---|
| Produit | Sucre 1 kg |
| Prix d'achat | 400 |
| Prix de vente | 500 |
| Stock d'ouverture | 10 |
| Client | Aisha |

## Les six transactions

| # | Vous faites | L'intérêt |
|---|---|---|
| 1 | Vendre 2 au comptant | vente au comptant, le stock baisse |
| 2 | Vendre 3 à crédit | chiffre d'affaires maintenant, l'argent plus tard |
| 3 | Aisha paie 1 000 | un remboursement n'est **pas** une vente |
| 4 | Aisha trop-paie, puis dépense l'acompte | l'acompte utilisé n'est **pas** de la caisse |
| 5 | Aisha retourne 1 | un retour réduit l'argent, pas le chiffre d'affaires |
| 6 | Saisir une dépense et lire la journée | marge contre bénéfice net |

---

## Étape 1 — Une vente au comptant

**Faites :** **Caisse** → choisissez le point de vente → touchez Sucre 1 kg → quantité
**2** → mode **Espèces** → **Payer maintenant** → imprimez le reçu.

**Ce qui s'est passé :** une vente de **1 000**, payée intégralement. Le stock a baissé de 2.

**Regardez :** **Ventes → Liste des ventes**, aujourd'hui.

| Chiffre | Doit lire |
|---|---|
| Total | 1 000 |
| Payé | 1 000 |
| Vendu à crédit | 0 |
| Espèces | 1 000 |
| Encaissé aujourd'hui | 1 000 |

**La règle :** ce que le client remet est ce que le tiroir contient. Rien d'autre ne bouge.

### Si le client s'en va en pleine vente

Touchez **Enregistrer dans les factures ouvertes** au lieu de Payer maintenant. Une facture
mise de côté **n'est pas une vente** : rien ne sort du stock et rien n'est dû. Terminez-la
plus tard depuis **Ventes → Facture ouverte**. Voir
[Factures ouvertes](help/opened-bills).

## Étape 2 — Une vente à crédit

**Faites :** **Caisse** → Sucre 1 kg → quantité **3** → mode **Crédit** → choisissez le
client **Aisha** → **Payer maintenant**.

**Ce qui s'est passé :** une vente de **1 500** à crédit. Le stock a baissé de 3. Aucun
argent n'est entré.

**Regardez :** **Liste des ventes**.

| Chiffre | Doit lire |
|---|---|
| Total | 2 500 |
| Payé | 1 000 |
| Vendu à crédit | 1 500 |
| Espèces | 1 000 |
| Encaissé aujourd'hui | 1 000 |

**Regardez :** **Clients → Aisha → Relevé**. Solde **1 500**.

**La règle :** une vente à crédit, c'est *du chiffre d'affaires maintenant, de l'argent plus
tard*. Elle ne doit jamais apparaître dans Espèces — et ne doit jamais être comptée comme
encaissée.

## Étape 3 — Aisha vous paie 1 000

**Faites :** **Clients → Recevoir un paiement** → client **Aisha** → montant **1 000** →
mode **Espèces** → validez. Un reçu s'imprime montrant le montant payé **et le solde après
ce paiement : 500**.

**Regardez :** **Liste des ventes**.

| Chiffre | Doit lire |
|---|---|
| Total | **2 500 — inchangé** |
| Espèces | 2 000 |
| Paiements reçus | 1 000 |
| Encaissé aujourd'hui | 2 000 |
| Vendu à crédit | 1 500 |

**Regardez :** **Clients → Aisha → Relevé**.

| Chiffre | Doit lire |
|---|---|
| Total de l'onglet Paiements | 1 000 |
| Solde | 500 |

**La règle :** un remboursement, c'est de l'argent, pas du chiffre d'affaires. Si **Total**
a bougé après cette étape, quelque chose ne va pas — arrêtez-vous et cherchez quoi.

> **Pourquoi « Vendu à crédit » n'est pas tombé à 500.** Ce chiffre enregistre quelle part
> de *ces ventes* n'a pas été payée à la caisse ; c'est un chiffre de ventes, pas de dette.
> Ce qu'Aisha doit encore est sur son **relevé**, qui est maintenant 500. Deux questions,
> deux endroits.

## Étape 4 — Le trop-perçu devient un acompte, puis elle le dépense

**Faites (partie A) :** **Recevoir un paiement** → Aisha → **1 000** → Espèces → validez.
Elle ne devait que 500, son solde devient donc **−500** : elle a maintenant **500
d'acompte** chez vous.

**Faites (partie B) :** **Caisse** → Sucre 1 kg → quantité **1** → paiement **Espèces** →
cochez **Utiliser l'avoir** → **Payer maintenant**.

**Regardez :** **Liste des ventes**.

| Chiffre | Doit lire |
|---|---|
| Total | 3 000 |
| Payé | 1 500 |
| Vendu à crédit | 1 500 |
| Acompte utilisé | 500 |
| Espèces | **2 000 — aucune caisse nouvelle n'est arrivée** |
| Paiements reçus | 2 000 |
| Encaissé aujourd'hui | 2 000 |

**Regardez :** **Clients → Aisha → Relevé**. Solde **0**, et l'onglet Paiements montre une
**ligne négative** « Acompte utilisé pour la vente n°… ». C'est cette ligne qui fait du
total de l'onglet l'argent *reçu*, et non un mélange d'argent et de crédit.

**La règle :** un trop-perçu est un **engagement**, pas un bénéfice. L'utiliser n'est pas
une vente non plus — la vente est la vente, l'acompte n'est que la façon dont elle a été
payée.

## Étape 5 — Aisha retourne 1

**Faites :** **Bon de retour** → client **Aisha** → Sucre 1 kg → quantité **1** → mode de
remboursement **Espèces** → tapez une raison dans **Remarque** → confirmez → imprimez le
reçu de retour.

**Regardez :** **Liste des ventes**.

| Chiffre | Doit lire |
|---|---|
| Total | **3 000 — un retour n'est pas un chiffre d'affaires négatif** |
| Retours | 500 |
| Espèces | 2 000 |
| Encaissé aujourd'hui | **1 500 — le remboursement a quitté le tiroir** |

**Regardez :** **Inventaire** (ou le produit) — le stock est **monté** de 1, à **5**.

**La règle :** un retour rend de l'argent *et* du stock. Il est affiché à côté du chiffre
d'affaires comme **Retours**, et non fondu dedans, pour que le commerce du jour et les
remboursements du jour restent séparés et tous deux visibles.

## Étape 6 — Saisir une dépense, puis lire la journée

**Faites (partie A) :** **Dépenses → Ajouter une dépense** → **cliquez** la catégorie
**Transport** dans la liste de recherche (taper ne suffit pas — il faut la choisir) →
montant **200** → enregistrez.

**Faites (partie B) :** **Rapports → Rapport quotidien** → aujourd'hui. Vérifiez le bandeau
en haut — avec une seule caisse en service, il doit dire que toutes les caisses ont
remonté.

**Faites (partie C) :** **Bénéfice et perte** → aujourd'hui.

| Chiffre du Bénéfice et perte | Doit lire |
|---|---|
| Total général | 2 500 |
| Total des coûts | 2 000 |
| Total des taxes | 0 |
| Marge | 500 (**20,0 %**) |
| Dépenses | 200 |
| **Bénéfice net** | **300** |

**La règle :** la marge est le prix de vente moins le prix **d'achat**. Le bénéfice net est
la marge moins le coût de fonctionnement de la boutique. Une journée bénéficiaire sans
argent en banque est possible — le stock acheté et non vendu est de l'argent parti mais pas
encore une dépense.

---

## Le tableau de score

À la fin des six, un écran par ligne doit dire ceci. Si une ligne est décalée d'exactement
une de vos six étapes, relisez cette étape ; c'est presque toujours un mode de paiement
choisi de travers (crédit au lieu d'espèces, ou espèces au lieu d'acompte).

### Ventes → Liste des ventes, aujourd'hui

| Chiffre | Valeur |
|---|---|
| Total | 3 000 |
| Remise | 0 |
| Payé | 1 500 |
| Vendu à crédit | 1 500 |
| Espèces | 2 000 |
| Acompte utilisé | 500 |
| Retours | 500 |
| Paiements reçus | 2 000 |
| **Encaissé aujourd'hui** | **1 500** |

### Rapport des ventes, aujourd'hui

| Chiffre | Valeur |
|---|---|
| Total | 3 000 |
| Retours | 500 |
| Vendu à crédit | 1 500 |
| Payé (soldé) | 1 500 |
| Répartition des paiements | Espèces 2 000 · Acompte utilisé 500 · tout le reste 0 |
| Concilie | **oui** |
| Lignes du tableau | **4** — les trois ventes **et le retour** |

### Bénéfice et perte, aujourd'hui

| Chiffre | Valeur |
|---|---|
| Total général | 2 500 |
| Total des coûts | 2 000 |
| Marge | 500 (20,0 %) |
| Dépenses | 200 |
| **Bénéfice net** | **300** |

### Stock

| | |
|---|---|
| Ouverture | 10 |
| Vendu | 6 |
| Retourné | 1 |
| **Clôture** | **5** |

### Aisha

| | |
|---|---|
| Ventes à crédit | 1 500 |
| Espèces reçues | 2 000 |
| Acompte utilisé | 500 |
| **Solde** | **0** |

## Cinq vérifications qui attrapent de vrais problèmes

Faites-les à chaque clôture. Elles sont vraies tous les jours, dans toute boutique, pour
toujours.

1. **Payé + Vendu à crédit = Total** — sur le Rapport des ventes, toujours.
2. **Encaissé aujourd'hui = l'argent que vous pouvez réellement compter** — espèces et
   carte dans le tiroir, moins les remboursements. L'acompte utilisé et les virements ne
   sont pas dans le tiroir.
3. **Solde client = ventes impayées − paiements reçus** — un client créditeur affiche un
   solde négatif ; c'est son acompte, pas une erreur.
4. **Ouverture − vendu + retourné = clôture** — sur n'importe quel produit, à n'importe
   quelle date.
5. **Le % de marge ressemble à votre commerce** — une épicerie à 40 % est fausse, une
   boutique à 4 % est fausse. Cela veut en général dire un prix d'achat périmé.

Si l'une des cinq échoue, n'ajustez pas le rapport. Allez chercher la transaction qui l'a
causée.

## Quatre chiffres que les gens mal lisent

| À l'écran | Ce n'est pas |
|---|---|
| **Encaissé aujourd'hui** | les ventes du jour. C'est l'argent reçu aujourd'hui — y compris les paiements de vieilles dettes et moins les remboursements. |
| **Vendu à crédit** | la dette encore impayée. C'est la part impayée des ventes que vous regardez ; le relevé du client porte la dette. |
| **Acompte utilisé** | de l'argent neuf. C'est un ancien solde qui se dépense. |
| **Total** (un jour avec retours) | net des retours. Les retours sont dans leur propre chiffre, pour que les deux restent visibles. |

## Validation

Cochez chaque ligne quand l'écran a correspondu :

- [ ] Étape 1 — vente au comptant enregistrée, stock en baisse de 2
- [ ] Étape 2 — vente à crédit sur le relevé d'Aisha
- [ ] Étape 3 — paiement reçu, reçu montre le solde 500, Total n'a pas bougé
- [ ] Étape 4 — acompte créé, puis utilisé ; aucune caisse nouvelle ; solde revenu à 0
- [ ] Étape 5 — retour enregistré, stock remonté, Encaissé réduit du remboursement
- [ ] Étape 6 — dépense enregistrée, rapport quotidien propre, bénéfice net 300

Validé par ____________________ Date ____________

## Où lire davantage

- [Connexion](help/signing-in)
- [Caisse — une journée au comptoir](help/cashier-day-at-the-till)
- [Recevoir un paiement](help/receive-payment) · [Relevé client](help/customer-statement)
- [Liste des ventes](help/sales-list) · [Rapport des ventes](help/sales-report)
- [Bon de retour](help/return-order) · [Dépenses](help/expenses)
- [Bénéfice et perte](help/profit-and-loss) · [Rapport quotidien](help/daily-report)
- [Lire les chiffres](help/read-the-numbers) — les cinq chiffres qui comptent.
