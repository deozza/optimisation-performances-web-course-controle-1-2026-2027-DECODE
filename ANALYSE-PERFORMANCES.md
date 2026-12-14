# Analyse des performances de la page `/carousel`

## Introduction

Une page lente fait perdre des clients vu le temps d'attentes et le manque de patience.Qui par la suite reduit le chiffre des ventes ou le nombre d'adhérant.
L'objectif est d'améliorer le chargement de `http://127.0.0. 1:8888/carousel` qui présente les guitares d'une boutique.

## Hypothèses

Le contrôleur charge d'abord toutes les images guitares puis fait des recherches séparées pour trouver chaque modèle ses images et les fichiers correspondants et ces requêtes répétées peuvent retarder la génération de la page.

La page affiche aussi plusieurs photos par guitare. Le dossier `app/assets/img` contient 230 images et pèse environ 918 Mo. Les images utilisées par la page peuvent donc représenter une grande partie des données à charger.

## Tests et mesures

Outils utilisés : Lighthouse dans Chrome et inspection du code et des fichiers du projet.

Sur le premier rapport exporté on as pu recensé lighthouse a donné 25/100 avec les extensions Chrome activées(a signalé que les extensions pouvaient affecter le chargement). 

Ce rapport affichait:
FCP à 7,3 s 
LCP à 72,8 s 
TBT à 2 960 ms
CLS à 0,01
Speed Index à 10,8 s
Le poids transféré était de 268 692 KiB ; Lighthouse estimait que l'optimisation des images pouvait économiser 266 665 KiB.

Un nouvel audit en navigation privée( qui élimine lex extensions) après les premiers changements a donné 56/100 : 
FCP et LCP à 6,9 s
TBT à 0 ms
CLS à 0,01s
Speed Index à 6,9 s
Le score est meilleur sans extensions, mais FCP et LCP restent lents.

Après la compression des images, le dernier audit a donné 80/100 : 
FCP et LCP à 2,0 s
TBT à 0 ms
CLS à 0,011
Speed Index à 2,1 s
Le poids transféré était de 6 276 KiB et lighthouse estimait encore une économie possible de 5 964 KiB sur les images et de 780 ms sur les requêtes bloquant l'affichage.

Après l'ajout des vignettes de 320 pixels, un nouvel audit a donné 71/100 : 
FCP et LCP à 2,2 s
TBT à 0 ms
CLS à 0,011s
Speed Index à 5,2 s
Lighthouse estimait alors une économie restante de 1 907 KiB sur les images et de 880 ms sur les requêtes bloquant l'affichage
Le score global a baissé même si FCP et LCP sont restés proches le Speed Index a augmenté
Les scores et estimations peuvent varier entre les audits

Après la compilation du CSS et les changements SEO et Accessibilité Lighthouse a donné 86/100 en Performance, 92/100 en Accessibilité, 100/100 en Bonnes pratiques et 54/100 en SEO
FCP et LCP étaient à 1,5 s
TBT à 0 ms
CLS à 0,011s
Speed Index à 2,3 s

Après la conversion des 121 photos de la galerie en WebP un audit a encore donné 86/100. 
FCP et LCP étaient à 1,6 s
les économies d'images restantes à 562 KiB.

L'ajout de versions WebP de 400 et 800 pixels avec `srcset` a ensuite donné 62/100.
FCP et LCP étaient à 3,3 s
TBT à 0 ms
CLS à 0,011s
Speed Index à 6,6 s
Lighthouse estimait les économies restante à 159 KiB (modification a été retirée)

Après le retrait de `srcset`, le dernier audit a donné 90/100 en Performance, 88/100 en Accessibilité, 100/100 en Bonnes pratiques et 54/100 en SEO. FCP et LCP étaient à 1,2 s
TBT à 0 ms
CLS à 0,011
Speed Index à 2,2 s
Lighthouse estimait 674 KiB d'économies sur les images, 400 ms sur les requêtes bloquant l'affichage, 83 KiB sur le cache et 52 KiB sur la latence du document

Constats faits dans le code (ces constats viennent de la lecture du projet):
- le contrôleur faisait des recherches en base à l'intérieur de boucles 
- le template affichait toutes les images associées à toutes les guitares sans chargement différé 
- le dossier d'images contient 230 fichiers pour environ 918 Mo

## Méthodes utilisées

### Mesurer la page
La page `/carousel` a été auditée avec Lighthouse dans Chrom en navigation les résultats relevés sont le score Performance FCP, LCP, TBT, CLS, Speed Index et le poids total transféré
Le premier audit était affecté par des extensions un audit en navigation privée a donc été utilisé pour obtenir un résultat plus représentatif.

### Réduire les recherches en base
Avan le contrôleur récupérait les images puis cherchait séparément le modèle et les images de chaque guitare dans des boucles
La nouvelle méthode fait une requête SQL avec des jointures entre `galaxy`, `modeles`, `modeles_files` et `directus_files`du coup elle regroupe ensuite les noms des images par guitare avant de les envoyer au template.

### Réduire le chargement des images

Les grandes photos ont été redimensionnées à 1 600 pixels maximum et compressées, tout en gardant leurs noms pour que les liens existants continuent de fonctionne et les fichiers JPEG ont été recompressés avec une qualité de 75 puis les fichiers WebP avec une qualité de 78
Les images plus bas dans la page sont chargées au défilement et la première grande photo est chargée en priorité

Des fichiers WebP de 320 pixels ont ensuite été créés pour les petites vignettes et le template utilise ces fichiers dans la galerie au lieu de télécharger les grandes photos 
Les dimensions des images sont aussi ajoutées dans le HTML pour réserver leur place lors du chargement

L'audit à 80/100 a été fait après la compression des grandes photos mais avant les vignettes l'audit à 71/100 inclut les vignettes ses économies d'images estimées sont plus faibles il faut garder les mêmes conditions d'audit elles peuvent faire vaarier les resultats

## Solutions appliquées

1. Remplacer les recherches répété du contrôleur par une requête avec jointures dans `GalaxyRepository`.
2. Charger les images de la page au fur et à mesure du défilement(première grande image est chargée en priorité )
3. Ajouter les dimensions des images pour limiter les déplacements de la page pendant le chargement.
4. Réduire les images à 1 600 pixels maximum et les compresser qui fait passer le dossier de 918 Mo à 36 Mo 
5. Créer des vignettes WebP de 320 pixels pour éviter de télécharger les grandes photos dans les aperçus
6. Compiler et minifier le CSS Tailwind qui passe de 13 015 à 6 894 octets.
7. Ajouter un titre et une description à la page préciser la langue et fournir un texte alternatif pour les images
8. Créer une version WebP des 121 photos utilisées par la galerie en conservant les originaux qui les faits passer de 25,4 Mo à 9 Mo.

## Conclusion 

Le code évite maintenant les recherches en base répétées pour chaque guitare et chaque photo
Les images situées plus bas dans la page ne sont plus toutes demandées dès l'ouverture

Le score est passé de 56 à 80 après la réduction des grandes photos puis à 71 après l'ajout des vignettes ensuite monté à 86 après la compilation CSS et les changements SEO et Accessibilité
L'essai `srcset` a donné 62 après son retrait le dernier audit a donné un socre de 90 
FCP et LCP sont à 1,2 s
les économies d'images restantes sont estimées à 674 KiB
Le premier audit avec extensions n'est pas directement comparable car Lighthouse signalait leur effet sur les résultat
les réglages de cache restants dépendent du serveur de production

### Améliorations possibles
- images : vérifier les 674 KiB d’économies estimées et alléger les images concernées pour réduire les données téléchargé.
- css et chargement de la page: repérer les fichiers qui bloquent l’affichage et les alléger sachant que lighthouse estime un gain pouvant varier autour de 400 à 560 ms 
- serveur : vérifier pourquoi le document pourrait économiser 52 KiB qui pourrait provenir de la réponse HTML qui n’est pas compressé ça pourrait réduire les données transféré
- réseau et cache : regarder l’arbre des dépendances pour repérer les ressources qui attendent les unes après les autres puis vérifier le cache pour éviter des téléchargements répétés
- seo : examiner les problèmes signalés par Lighthouse et compléter les informations de la page pour faciliter son référencement
