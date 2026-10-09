# 🏫 ColLyc — Plateforme de Gestion des Collèges au Bénin (Premier & Second Cycle)

> **ColLyc** est une plateforme web dédiée à la gestion complète des collèges et lycées au Bénin
> (CEG publics et établissements privés agréés). Elle couvre le **Premier cycle** (6ème → 3ème)
> et le **Second cycle** (2nde → Terminale), avec un système d'évaluation fidèle au contexte
> béninois : interrogations, devoirs surveillés, totaux, moyennes pondérées, bulletins, classements, BEPC et BAC.

---

## 📋 Table des matières

1. [Présentation du projet](#-présentation-du-projet)
2. [Objectifs](#-objectifs)
3. [Système scolaire béninois intégré](#-système-scolaire-béninois-intégré)
4. [Système d'évaluation & calcul des moyennes](#-système-dévaluation--calcul-des-moyennes)
5. [Classement, Rangs & Détection des premiers](#-classement-rangs--détection-des-premiers)
6. [Fonctionnalités principales](#-fonctionnalités-principales)
7. [Module IA — Analyse des performances](#-module-ia--analyse-des-performances)
8. [Architecture technique](#-architecture-technique)
9. [Structure du projet](#-structure-du-projet)
10. [Installation et configuration](#-installation-et-configuration)
11. [Rôles et utilisation](#-rôles-et-utilisation)
12. [Roadmap](#-roadmap)
13. [Contribuer](#-contribuer)
14. [Licence](#-licence)

---

## 🎯 Présentation du projet

Le Bénin compte des centaines de collèges (CEG publics et établissements privés agréés), tous
soumis aux programmes nationaux fixés par le **Ministère des Enseignements Secondaire, Technique
et de la Formation Professionnelle (MESTFP)**. Pourtant, la gestion quotidienne de ces
établissements reste souvent **manuelle, fragmentée et peu efficace**.

**ColLyc** répond à ce besoin en proposant une solution numérique centralisée, adaptée au contexte
béninois : matières, coefficients officiels (dont la **Conduite**), interrogations, devoirs surveillés,
moyennes pondérées, bulletins trimestriels, classements complets, palmarès, et préparation au BEPC
et au Baccalauréat.

---

## 🏆 Objectifs

- ✅ **Simplifier la gestion administrative** : inscription des élèves, gestion des classes, des enseignants et du personnel
- ✅ **Automatiser le calcul des moyennes** en respectant les coefficients officiels (interrogations + devoirs + conduite)
- ✅ **Générer les bulletins trimestriels** conformément aux normes des CEG publics et privés
- ✅ **Gérer les classements** : rang par élève, premier de classe, premier de promotion, premier de cycle
- ✅ **Centraliser les données** de plusieurs établissements sur une plateforme multi-tenant
- ✅ **Préparer aux examens nationaux** : BEPC (fin de 3ème) et Baccalauréat (toutes séries)
- ✅ **Exploiter l'IA** pour détecter les élèves en difficulté et fournir des recommandations pédagogiques

---

## 📚 Système scolaire béninois intégré

### Structure générale des cycles

| Cycle | Classes | Durée | Examen de fin de cycle |
|---|---|---|---|
| **Premier cycle — Collège** | 6ème, 5ème, 4ème, 3ème | 4 ans | BEPC |
| **Second cycle — Lycée** | 2nde, 1ère, Terminale | 3 ans | Baccalauréat |

> L'entrée en 6ème se fait après le **CEP** (Certificat d'Études Primaires).
> Le passage en 2nde est conditionné par la réussite au **BEPC** ou une moyenne annuelle ≥ 10/20.

---

### 📗 Premier cycle — Collège (6ème à 3ème)

Le premier cycle est divisé en deux sous-cycles :

| Sous-cycle | Classes | Appellation |
|---|---|---|
| **Cycle d'observation** | 6ème & 5ème | Coefficients réduits, découverte des matières |
| **Cycle d'orientation** | 4ème & 3ème | Coefficients doublés, préparation au BEPC |

#### Matières et coefficients — Cycle d'observation (6ème & 5ème)

| Matière | Coeff. 6ème | Coeff. 5ème | Nb Interros/trim | Nb Devoirs/trim |
|---|---|---|---|---|
| Français | 2 | 2 | 2 | 2 |
| Anglais (LV1) | 1 | 1 | 2 | 2 |
| Espagnol / Allemand (LV2) | 1 | 1 | 2 | 1 |
| Mathématiques | 1 | 1 | 2 | 2 |
| PCT (Physique-Chimie-Techno) | 1 | 1 | 2 | 1 |
| SVT (Sciences Vie & Terre) | 1 | 1 | 2 | 1 |
| Histoire-Géographie (HG) | 1 | 1 | 2 | 1 |
| Éducation Civique & Morale (ECM) | 1 | 1 | 2 | 1 |
| Éducation Physique & Sportive (EPS) | 1 | 1 | 1 | 1 |
| **Conduite** | **1** | **1** | — | — |
| **Total coefficients** | **11** | **11** | | |

#### Matières et coefficients — Cycle d'orientation (4ème & 3ème)

| Matière | Coeff. 4ème | Coeff. 3ème | Nb Interros/trim | Nb Devoirs/trim |
|---|---|---|---|---|
| Français | 3 | 3 | 2 | 2 |
| Anglais (LV1) | 2 | 2 | 2 | 2 |
| Espagnol / Allemand (LV2) | 1 | 1 | 2 | 1 |
| Mathématiques | 3 | 3 | 2 | 2 |
| PCT (Physique-Chimie-Techno) | 3 | 3 | 2 | 2 |
| SVT (Sciences Vie & Terre) | 2 | 2 | 2 | 1 |
| Histoire-Géographie (HG) | 2 | 2 | 2 | 1 |
| Éducation Civique & Morale (ECM) | 2 | 2 | 2 | 1 |
| Éducation Physique & Sportive (EPS) | 1 | 1 | 1 | 1 |
| **Conduite** | **1** | **1** | — | — |
| **Total coefficients** | **20** | **20** | | |

> ⚠️ Les coefficients doublent presque entre les deux sous-cycles.
> **Maths, PCT et Français** concentrent le plus de poids à l'approche du BEPC.
> La **Conduite** (coefficient 1) est attribuée à chaque classe — elle évalue le comportement de l'élève.

---

### 📘 Second cycle — Lycée (2nde à Terminale)

#### Séries de l'enseignement général

| Série | Dominante |
|---|---|
| **A1** | Lettres – Langues |
| **A2** | Lettres – Sciences Humaines |
| **B** | Sciences Sociales (Lettres + Économie) |
| **C** | Sciences et Techniques (Maths-Physique) |
| **D** | Biologie – Géologie |

#### Séries de l'enseignement technique

| Série | Dominante |
|---|---|
| **E** | Mathématiques et Techniques |
| **F1** | Construction Mécanique |
| **F2** | Électronique |
| **F3** | Électrotechnique |
| **F4** | Génie Civil |
| **G1** | Techniques Administratives |
| **G2** | Techniques Quantitatives de Gestion |
| **G3** | Techniques Commerciales |

#### Coefficients au Baccalauréat — Séries générales

| Matière | A1 | A2 | B | C | D |
|---|---|---|---|---|---|
| Français / Philosophie | 5 | 3 | 4 | 2 | 2 |
| Histoire-Géographie | 2 | 5 | 4 | 1 | 1 |
| Langue Vivante 1 (LV1) | 3 | 3 | 2 | 2 | 2 |
| Langue Vivante 2 (LV2) | 2 | 2 | 1 | 1 | 1 |
| Mathématiques | 1 | 1 | 3 | **6** | 4 |
| PCT (Physique-Chimie-Techno) | 1 | 1 | 1 | **5** | 4 |
| SVT (Sciences Vie & Terre) | 1 | 1 | 1 | 2 | **5** |
| Économie / Sciences Sociales | — | 2 | **4** | — | — |
| EPS | 1 | 1 | 1 | 1 | 1 |
| **Conduite** | **1** | **1** | **1** | **1** | **1** |
| **Total coefficients** | **17** | **20** | **22** | **21** | **21** |

> - **Série C** : Maths (coef. 6) + PCT (coef. 5) dominent largement
> - **Série D** : SVT (coef. 5) prend le pas sur Maths et PCT
> - **Série B** : équilibre entre matières littéraires et Économie / Maths
> - La **Conduite** (coef. 1) est présente dans toutes les séries

> ⚠️ **Réforme en cours** : Un « Bac harmonisé » est en discussion depuis janvier 2024.
> ColLyc sera mis à jour dès publication des nouveaux coefficients par l'Office du Baccalauréat (officedubacbenin.bj).

---

## 📊 Système d'évaluation & calcul des moyennes

### Vue d'ensemble

Dans les collèges et lycées béninois (publics et privés), l'année scolaire est divisée en **3 trimestres**.
Chaque trimestre, pour chaque matière, l'élève est évalué par :

| Type d'épreuve | Durée | Fréquence par trimestre | Poids dans le calcul |
|---|---|---|---|
| **Interrogation (Interro)** | 15 à 30 min | 2 minimum | Simple (× 1) |
| **Devoir Surveillé (DS)** | 1h à 2h | 2 minimum | Double (× 2) |
| **Conduite** | — | 1 note par trimestre | Note sur 20, coeff. 1 |

> 💡 La **Conduite** est une note attribuée par la direction (Directeur / Censeur) à chaque élève
> à chaque trimestre. Elle reflète le comportement, l'assiduité et la discipline de l'élève.
> Elle est **incluse dans le calcul de la Moyenne Générale** avec un coefficient de 1.

---

### Formule de calcul de la moyenne par matière

```
Moy_Interros   = (Note_I1 + Note_I2 + ... + Note_In) / n
Moy_Devoirs    = (Note_D1 + Note_D2 + ... + Note_Dm) / m

Moyenne_matière = (Moy_Interros × 1  +  Moy_Devoirs × 2) / 3
```

> Pour la **Conduite** : la note est saisie directement (sur 20). Pas de formule particulière.

**Exemple concret — Mathématiques en 3ème :**

| Épreuve | Note /20 | Poids |
|---|---|---|
| Interro 1 | 12 | × 1 |
| Interro 2 | 14 | × 1 |
| Devoir 1 | 11 | × 2 |
| Devoir 2 | 13 | × 2 |
| **Moy. Interrogations** | **(12 + 14) / 2 = 13,00** | |
| **Moy. Devoirs** | **(11 + 13) / 2 = 12,00** | |
| **Moyenne Maths** | **(13×1 + 12×2) / 3 = 12,33 / 20** | |

---

### Calcul des totaux (Total Interros & Total Devoirs)

Le système calcule et affiche pour chaque matière :

| Indicateur | Définition |
|---|---|
| **Total Interrogations** | Somme brute de toutes les notes d'interrogations du trimestre |
| **Total Devoirs** | Somme brute de toutes les notes de devoirs surveillés du trimestre |
| **Moyenne Interrogations** | Total Interros ÷ nombre d'interros |
| **Moyenne Devoirs** | Total Devoirs ÷ nombre de devoirs |
| **Moyenne matière** | (Moy. Interros × 1 + Moy. Devoirs × 2) / 3 |
| **Note Conduite** | Note directe sur 20 (saisie par la direction) |

---

### Calcul de la Moyenne Générale (MG)

```
Moyenne_Générale = Σ (Moyenne_matière × Coefficient) / Σ (Coefficients)
```

**Exemple complet — Élève en 3ème (avec Conduite) :**

| Matière | Coeff. | Moy. Matière | Moy. × Coeff. |
|---|---|---|---|
| Français | 3 | 11,50 | 34,50 |
| Mathématiques | 3 | 12,33 | 37,00 |
| PCT | 3 | 09,00 | 27,00 |
| SVT | 2 | 13,00 | 26,00 |
| Anglais | 2 | 10,50 | 21,00 |
| Histoire-Géographie | 2 | 11,00 | 22,00 |
| ECM | 2 | 12,00 | 24,00 |
| EPS | 1 | 15,00 | 15,00 |
| **Conduite** | **1** | **17,00** | **17,00** |
| **TOTAL** | **19** | | **223,50** |
| **Moyenne Générale** | | | **223,50 / 19 = 11,76 / 20** |

---

### Décision de passage & règles de jury

| Cas | Condition | Décision |
|---|---|---|
| **Admis(e)** | Moyenne Générale ≥ 10/20 | Passage direct en classe supérieure |
| **Jury / Délibération** | 08/20 ≤ MG < 10/20 | Décision par le Conseil de classe |
| **Redoublant(e)** | MG < 08/20 | Redoublement de la classe |
| **Mention Très Bien (TB)** | MG ≥ 16/20 | |
| **Mention Bien (B)** | 14/20 ≤ MG < 16/20 | |
| **Mention Assez Bien (AB)** | 12/20 ≤ MG < 14/20 | |
| **Mention Passable (P)** | 10/20 ≤ MG < 12/20 | |

---

### Bulletin de notes — Structure officielle

Chaque bulletin généré par ColLyc contient :

- **En-tête** : Nom de l'établissement, année scolaire, classe, trimestre
- **Informations élève** : Nom, prénom, matricule, date de naissance, sexe
- **Tableau des notes par matière** :
  - Total des interrogations / Nombre d'interros / Moyenne interros
  - Total des devoirs / Nombre de devoirs / Moyenne devoirs
  - **Moyenne de la matière** /20
  - Coefficient
  - **Moyenne pondérée** (Moy. × Coeff.)
  - Rang dans la classe pour cette matière
  - Appréciation de l'enseignant
- **Ligne Conduite** : Note /20 (coeff. 1) — attribuée par la direction
- **Synthèse globale** :
  - Somme des coefficients
  - Somme des moyennes pondérées
  - **Moyenne Générale** / 20
  - **Rang dans la classe**
  - **Mention** (TB / B / AB / P)
  - **Décision** (Admis / Jury / Redoublant)
- **Appréciation générale** du Directeur / Directeur des études
- **Signature** de la direction et **cachet** de l'établissement

> 💡 Le bulletin respecte les modèles officiels utilisés par les CEG publics et les établissements privés agréés au Bénin.

---

## 🥇 Classement, Rangs & Détection des premiers

ColLyc intègre un système complet de **classement automatique** à plusieurs niveaux,
calculé à chaque fin de trimestre et en fin d'année scolaire.

---

### 1. Rang de chaque élève dans sa classe

Le rang est calculé automatiquement après saisie de toutes les notes du trimestre.

**Règles de classement :**

| Règle | Description |
|---|---|
| **Critère principal** | Moyenne Générale pondérée (du plus élevé au plus bas) |
| **Départage (ex-aequo)** | En cas d'égalité de MG, le plus grand nombre de matières avec note ≥ 10 prime |
| **2ème départage** | Si toujours égalité, la note de Maths est prise en compte |
| **Affichage** | Le rang est affiché sur le bulletin (ex. : **3ème / 42**) |
| **Classement annuel** | Rang calculé sur la moyenne des 3 trimestres cumulés |

**Exemple — Tableau de classement d'une classe de 3ème :**

| Rang | Nom de l'élève | Moy. T1 | Moy. T2 | Moy. T3 | Moy. Annuelle | Décision |
|---|---|---|---|---|---|---|
| 🥇 1er | AGOSSOU Maxime | 15,20 | 14,80 | 15,50 | **15,17** | Admis — TB |
| 🥈 2ème | DOSSOU Faridath | 14,10 | 15,00 | 13,90 | **14,33** | Admis — B |
| 🥉 3ème | HOUNTON Brice | 13,50 | 13,00 | 14,20 | **13,57** | Admis — AB |
| … | … | … | … | … | … | … |
| N | KPANOUGO Raoul | 07,40 | 08,10 | 07,90 | **07,80** | Redoublant |

---

### 2. Premier de chaque classe (Promotion)

Le **premier de la promotion** est l'élève ayant la **meilleure Moyenne Générale** parmi tous les
élèves d'une même classe (ex. : meilleur élève de la 3ème A, de la 6ème B, etc.).

**Ce que ColLyc affiche & génère :**

| Information | Détail |
|---|---|
| **Nom du 1er de classe** | Affiché sur le tableau de bord de la classe |
| **Moyenne du 1er** | Moyenne Générale pondérée du meilleur élève |
| **Palmarès trimestriel** | Top 3 de chaque classe par trimestre |
| **Palmarès annuel** | Top 3 de chaque classe sur l'année entière |
| **Tableau d'honneur** | Liste des élèves ayant une MG ≥ seuil paramétrable (ex. 14/20) |
| **Attestation PDF** | Certificat de « 1er de classe » génératable pour l'élève |

---

### 3. Premier de chaque niveau (par classe entière)

Quand un même niveau comporte **plusieurs classes parallèles** (ex. : 3ème A, 3ème B, 3ème C),
ColLyc identifie le **premier du niveau entier** :

| Niveau | 1ère classe | 2ème classe | 3ème classe | → Premier du niveau |
|---|---|---|---|---|
| **3ème** | 1er 3ème A : 15,17 | 1er 3ème B : 14,90 | 1er 3ème C : 15,45 | 🏆 1er 3ème C (15,45) |
| **4ème** | 1er 4ème A : 14,20 | 1er 4ème B : 13,80 | — | 🏆 1er 4ème A (14,20) |

> ColLyc compare toutes les classes du même niveau et désigne un **lauréat unique par niveau**.

---

### 4. Premier de chaque cycle

ColLyc identifie les **meilleurs élèves par cycle** à la fin de l'année scolaire :

#### Premier cycle — Collège (6ème à 3ème)

| Niveau | Premier de classe | Moyenne Annuelle |
|---|---|---|
| 6ème (toutes classes) | LAWANI Épiphane | 16,10 / 20 |
| 5ème (toutes classes) | DOSSOU Faridath | 15,80 / 20 |
| 4ème (toutes classes) | GBAGUIDI Rachelle | 14,95 / 20 |
| 3ème (toutes classes) | AGOSSOU Maxime | 15,17 / 20 |
| 🏆 **Premier du cycle entier** | **LAWANI Épiphane (6ème)** | **16,10 / 20** |

#### Second cycle — Lycée (2nde à Terminale)

| Niveau | Premier de classe | Moyenne Annuelle |
|---|---|---|
| 2nde (toutes classes) | HOUNGUE Marielle | 16,45 / 20 |
| 1ère (toutes classes) | AZONDEKON Patrick | 15,90 / 20 |
| Terminale (toutes classes) | AÏKPON Roméo | 16,20 / 20 |
| 🏆 **Premier du cycle entier** | **HOUNGUE Marielle (2nde)** | **16,45 / 20** |

---

### 5. Récapitulatif des niveaux de classement

```
NIVEAU DE CLASSEMENT          PÉRIMÈTRE               EXEMPLE
─────────────────────────────────────────────────────────────────
Rang dans la classe     → 1 classe précise      → 3ème sur 42 élèves
Premier de classe       → 1 classe précise      → 1er de la 3ème A
Premier du niveau       → Toutes classes d'un   → 1er des 3ème (A+B+C)
                          même niveau
Premier du cycle        → Tout le 1er cycle     → Meilleur élève
                          ou tout le 2nd cycle    du collège entier
```

---

### 6. Palmarès & Tableau d'honneur

ColLyc génère automatiquement :

| Document | Contenu | Fréquence |
|---|---|---|
| **Palmarès trimestriel** | Top 3 de chaque classe | Chaque trimestre |
| **Palmarès annuel** | Top 3 de chaque classe sur l'année | Fin d'année |
| **Tableau d'honneur** | Tous les élèves avec MG ≥ 14/20 (paramétrable) | Chaque trimestre |
| **Attestation 1er de classe** | Certificat PDF pour le meilleur élève | Fin de trimestre / Fin d'année |
| **Attestation 1er de cycle** | Certificat PDF pour le meilleur du cycle | Fin d'année |
| **Rapport de performance** | Synthèse par classe, niveau, cycle | À la demande |

---

### 7. Alertes & Détection automatique

ColLyc surveille en temps réel et déclenche des alertes :

| Alerte | Déclencheur | Destinataire |
|---|---|---|
| 🔴 **Élève en difficulté** | MG < 08/20 à mi-trimestre | Enseignant + Parent |
| 🟠 **Risque de redoublement** | MG < 10/20 à la fin du trimestre | Directeur + Parent |
| 🟡 **Régression** | Baisse de MG > 2 points vs trimestre précédent | Enseignant |
| 🟢 **Progression remarquable** | Hausse de MG > 3 points vs trimestre précédent | Direction |
| 🏅 **Nouveau 1er de classe** | Changement de leader dans le classement | Direction |
| ⭐ **Tableau d'honneur** | MG ≥ seuil paramétrable (ex. 14/20) | Direction + Parent |

---

## 🔧 Fonctionnalités principales

### 👥 Gestion des élèves
- Inscription et création du dossier numérique complet
- Suivi du parcours scolaire (de la 6ème à la Terminale)
- Gestion des transferts inter-établissements
- Génération des bulletins de notes trimestriels (PDF)
- Relevé de notes officiel pour le BEPC et le BAC

### 👨‍🏫 Gestion des enseignants & du personnel
- Fiche complète par enseignant (matières, classes, charge horaire)
- Suivi des présences / absences
- Emploi du temps personnel
- Saisie des notes d'interrogations et de devoirs par l'enseignant

### 🏫 Gestion des classes & de la pédagogie
- Création des classes par niveau (6ème → 3ème / 2nde → Terminale)
- Affectation automatique des matières et coefficients selon le niveau / la série
- Saisie des **interrogations** et des **devoirs surveillés** par matière
- Saisie de la note de **Conduite** par la direction (coeff. 1)
- Calcul automatique : Total Interros, Total Devoirs, Moy. Interros, Moy. Devoirs
- Calcul automatique de la **Moyenne Générale pondérée**
- **Classement automatique** : rang de chaque élève dans sa classe
- **Détection automatique** : premier de classe, de niveau, de cycle

### 📊 Gestion financière
- Facturation des frais de scolarité et de l'APEE
- Suivi des paiements par élève
- Génération de reçus et rapports financiers (PDF / Excel)
- Alertes pour les impayés

### 📅 Emplois du temps & agenda
- Génération automatique des emplois du temps
- Gestion des salles de classe
- Calendrier scolaire intégré (vacances, examens, séquences, trimestres)

### 📣 Communication
- Messagerie interne (direction ↔ enseignants ↔ parents)
- Notifications SMS / Email (résultats, absences, convocations, alertes)
- Annonces officielles de l'établissement

### 📈 Rapports & statistiques
- Taux de réussite par classe, par matière, par enseignant
- Évolution des performances par trimestre
- Palmarès trimestriel et annuel (top 3 par classe)
- Tableau d'honneur
- Comparaison inter-établissements (pour les réseaux scolaires)
- Export PDF et Excel

---

## 🤖 Module IA — Analyse des performances

> L'analyse est assurée par un **moteur de scoring intégré au backend Laravel** (comparaison
> aux moyennes de classe, détection des décrochages et des progressions). Aucun service externe
> ni modèle Python n'est requis. Les fonctions ci-dessous décrivent la cible fonctionnelle.

### Fonctionnalités IA

| Fonctionnalité | Description |
|---|---|
| **Détection précoce** | Identification des élèves en difficulté dès le 1er trimestre |
| **Prédiction BEPC / BAC** | Probabilité de réussite basée sur l'historique des notes |
| **Recommandations** | Suggestions de révision personnalisées par matière et par élève |
| **Simulation** | « Et si ? » — impact d'une amélioration de notes sur la moyenne |
| **Analyse enseignant** | Corrélation entre méthodes pédagogiques et résultats |
| **Benchmark** | Comparaison anonymisée entre établissements d'un réseau |

### Indicateurs de performance de l'IA

| Métrique | Description |
|---|---|
| **Précision (Accuracy)** | % de bonnes prédictions sur un jeu de test |
| **Rappel (Recall)** | % d'élèves en difficulté correctement identifiés |
| **F1-Score** | Équilibre précision / rappel |
| **MAE** | Écart moyen entre note prédite et note réelle |
| **Délai de réponse** | Temps de réponse moyen de l'IA (ms) |

---

## 🏗️ Architecture technique

### Stack technologique

| Couche | Technologie |
|---|---|
| **Frontend web** | Vue 3 + Vite + Tailwind CSS |
| **Application mobile** | Expo / React Native (TypeScript) |
| **Backend** | Laravel 13 (PHP 8.3+) |
| **Base de données** | MySQL 8 / MariaDB |
| **Analyse pédagogique** | Moteur de scoring intégré au backend (Laravel) |
| **Authentification** | Laravel Sanctum (jetons d'API) |
| **Notifications** | Passerelles SMS (OnOff, RouteSMS, SMS Partner) + e-mail SMTP |
| **Déploiement** | Nginx + PHP-FPM + VPS (sans Docker) |
| **Cache / files d'attente** | Redis (ou base de données) |
| **Tests** | PHPUnit (backend) + Vitest (frontend) |

---

## 📁 Structure du projet

```
ColLyc/
+-- backend/                             # API Laravel
|   +-- app/
|   |   +-- Models/                      # Élève, Classe, Bulletin, Annonce…
|   |   +-- Http/Controllers/            # Notes, bulletins, espace, annonces…
|   |   +-- Services/                    # Logique métier (moyennes, PDF, SMS…)
|   +-- database/
|   |   +-- migrations/                  # Schéma BDD
|   |   +-- seeders/                     # Données de référence
|   +-- routes/api.php                   # Endpoints /api/v1
|   +-- tests/                           # PHPUnit
|
+-- frontend/                            # Application web Vue 3 + Vite
|   +-- src/
|   |   +-- views/                       # Écrans (dashboard, notes, bulletins…)
|   |   +-- components/                  # Composants UI réutilisables
|   |   +-- services/api.js              # Client HTTP
|   |   +-- stores/                      # Auth / état global
|   +-- tests/                           # Vitest
|
+-- mobile/                              # Application mobile Expo / React Native
|   +-- src/
|   |   +-- app/                         # Écrans (expo-router)
|   |   +-- components/                  # Composants partagés
|   |   +-- lib/api.ts                   # Client HTTP (EXPO_PUBLIC_API_URL)
|
+-- docs/deploiement.md                  # Guide de mise en production
+-- .github/workflows/ci.yml             # Intégration continue
+-- image/                               # Logos, cachets, signatures
+-- LICENSE
+-- README.md
```

> Le troisième composant, l'**application mobile** (`mobile/`), est une application Expo / React Native destinée aux familles et aux enseignants : consultation des bulletins, annonces internes, notifications et situation de chaque enfant.


---

## ⚙️ Installation et configuration

### Prérequis

- PHP 8.3+ & Composer
- Node.js 20+ & npm
- MySQL 8 / MariaDB (ou SQLite pour un essai rapide)
- (Optionnel en production) Redis pour le cache et les files d'attente

### 1. Cloner le dépôt

```bash
git clone git@github.com:OKE-Joseph-S-G/ColLyc.git
cd ColLyc
```

### 2. Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# Configurer DB_DATABASE, DB_USERNAME, DB_PASSWORD dans .env
php artisan migrate --seed   # charge aussi les matières, coefficients & Conduite
php artisan serve
```

### 3. Frontend

```bash
cd frontend
npm install
cp .env.example .env.local
npm run dev
```

### 4. Application mobile (Expo)

```bash
cd mobile
npm install
npx expo start
```

Créez un fichier `mobile/.env` avec l'URL de l'API (sinon l'app déduit l'hôte du bundler en développement) :

```dotenv
EXPO_PUBLIC_API_URL=http://127.0.0.1:8000/api/v1
```

Vérifications avant livraison : `npx tsc --noEmit`, `npx expo lint`, `npx expo-doctor`.

### 5. Tests

```bash
# Backend (PHPUnit)
cd backend && php artisan test

# Frontend (Vitest)
cd frontend && npm test
```

### 6. Déploiement

Guide complet : [`docs/deploiement.md`](docs/deploiement.md) — cible
**Nginx + PHP-FPM + VPS**, sans Docker.

---

## 🚀 Rôles et utilisation

### Rôles utilisateurs

| Rôle | Accès |
|---|---|
| **Super Admin** | Gestion de tous les établissements (réseau) |
| **Directeur** | Gestion complète + saisie notes Conduite + palmarès |
| **Censeur / Surv. Général** | Emplois du temps, discipline, présences, conduite |
| **Enseignant** | Saisie des interros & devoirs, visualisation des classes |
| **Parent d'élève** | Consultation des notes, bulletins, rang, paiements |
| **Élève** | Consultation du bulletin, rang et emploi du temps |

### Flux de travail trimestriel

```
1. Le Directeur configure l'année scolaire, les classes & les matières
        |
2. Les élèves sont inscrits et affectés dans leurs classes
        |
3. Les enseignants sont affectés aux matières et aux classes
        |
4. L'emploi du temps est généré
        |
5. Pendant le trimestre :
     Enseignant saisit chaque Interrogation  →  note / 20
     Enseignant saisit chaque Devoir Surveillé  →  note / 20
     Direction saisit la note de Conduite  →  note / 20 (coeff. 1)
        |
6. À la fin du trimestre, ColLyc calcule automatiquement :
     ✔ Total Interros  &  Moyenne Interros
     ✔ Total Devoirs   &  Moyenne Devoirs
     ✔ Moyenne de chaque matière = (Moy.Interros×1 + Moy.Devoirs×2) / 3
     ✔ Intégration de la note de Conduite (coeff. 1)
     ✔ Moyenne Générale pondérée (toutes matières + Conduite)
     ✔ Rang de chaque élève dans sa classe
     ✔ Premier de chaque classe (promotion)
     ✔ Premier de chaque niveau (toutes classes du même niveau)
     ✔ Premier de chaque cycle (premier cycle / second cycle)
     ✔ Mention  &  Décision (Admis / Jury / Redoublant)
     ✔ Alertes automatiques (difficultés, régressions, progressions)
        |
7. Les bulletins PDF sont générés et disponibles pour les parents
        |
8. Le palmarès et le tableau d'honneur sont générés
        |
9. L'IA analyse les données et produit des rapports & recommandations
```

---

## 🗺️ Roadmap

### Phase 1 — MVP Collège (Mois 1–3)
- [x] Documentation et conception de la base de données
- [ ] Authentification & gestion des rôles
- [ ] Inscription des élèves et gestion des classes
- [ ] Saisie des interrogations, devoirs et note de Conduite
- [ ] Calcul automatique : Moy. Interros, Moy. Devoirs, Moy. Générale
- [ ] Calcul du rang de chaque élève dans sa classe
- [ ] Détection du premier de classe, de niveau et de cycle
- [ ] Génération des bulletins PDF (format officiel béninois)
- [ ] Palmarès trimestriel & Tableau d'honneur

### Phase 2 — Fonctionnalités avancées (Mois 4–6)
- [ ] Gestion des emplois du temps
- [ ] Module financier (frais de scolarité / APEE)
- [ ] Notifications SMS / Email (alertes, bulletins, palmarès)
- [ ] Application mobile (React Native)

### Phase 3 — Module IA (Mois 7–9)
- [ ] Détection précoce des élèves en difficulté
- [ ] Prédiction BEPC / BAC
- [ ] Recommandations pédagogiques personnalisées
- [ ] Dashboard analytique avancé

### Phase 4 — Déploiement & Scaling (Mois 10–12)
- [ ] Déploiement cloud (OVH / AWS)
- [ ] Onboarding des premiers établissements pilotes
- [ ] Module multi-établissements (réseau scolaire)
- [ ] Audit de sécurité & conformité

---

## 🤝 Contribuer

```bash
# 1. Forker le dépôt
# 2. Créer une branche
git checkout -b feature/nom-de-la-fonctionnalite

# 3. Commiter (Conventional Commits)
git commit -m "feat: ajout de la fonctionnalité X"

# 4. Pousser
git push origin feature/nom-de-la-fonctionnalite

# 5. Ouvrir une Pull Request
```

---

## 📞 Contact & Support

- **Email** : contact@collyc.bj
- **Site web** : https://collyc.bj *(à venir)*
- **Documentation** : https://docs.collyc.bj *(à venir)*

---

## 📄 Licence

Logiciel **propriétaire** — © 2026 **OKE S.G Joseph** et **JSG Code Crafters Solutions**. Tous droits réservés.
Toute utilisation, copie, modification, distribution ou vente est interdite sans autorisation écrite préalable.
Voir le fichier [`LICENSE`](LICENSE). Demande de licence : `geslycorpentsolution@gmail.com`.

---

<div align="center">

**Fait avec ❤️ pour l'éducation au Bénin 🇧🇯**

*ColLyc — Digitaliser l'école pour un Bénin plus compétitif*

</div>
