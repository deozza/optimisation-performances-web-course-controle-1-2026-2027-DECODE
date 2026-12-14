# Performance de la page `/carousel` : analyse et corrections

- Nom :ADJETEY-ADJEVI
- Prénom :Grâce
- Classe :
- Page étudiée : `/carousel` 
- Technologies : PHP 8.4, Symfony 7, Tailwind CSS, PostgreSQL
- Hébergement décrit par le mainteneur : un seul VPS (2 cœurs, 2 Go de mémoire), situé au Canada
- Accès réel : le code source et la base de données uniquement

---

## 1. Introduction : pourquoi la vitesse compte

La page `/carousel` présente les guitares de la boutique. Depuis la refonte du site, le mainteneur constate qu'il n'y a presque plus de visiteurs et que le chiffre d'affaires baisse. La vitesse d'affichage peut expliquer ces deux effets :

- **moins de visiteurs** : les moteurs de recherche tiennent compte de la vitesse. Une page lente est moins bien classée, donc moins visitée ;
- **moins de ventes** : parmi les personnes qui arrivent, beaucoup partent si elles attendent trop. Elles n'atteignent jamais le produit, donc elles n'achètent pas.

Deux mesures permettent de parler de vitesse de façon précise :

- **LCP** : le temps avant que le plus gros élément visible apparaisse. Ici, c'est la première grande photo. C'est bon en dessous de 2,5 secondes et mauvais au-delà de 4 secondes.
- **CLS** : la quantité de « sauts » de la page pendant son chargement, par exemple un texte qui descend quand une image arrive. C'est bon en dessous de 0,1.
---

## 2. Hypothèses : ce qui ne va pas

### Cause 1 : trop de questions posées à la base de données

Pour afficher la page, le code charge les 21 galaxies, puis, pour chacune, pose des questions séparées : son modèle, ses fichiers, puis chaque fichier un par un. Avec 21 galaxies et 164 liaisons entre modèles et fichiers, l'outil de suivi de Symfony a compté 164 requêtes pour afficher une seule page. Une seule suffirait pour récupérer tout ce qui est affiché.

### Cause 2 : des photos beaucoup trop lourdes

Le dossier des images contient 230 fichiers pour 917 Mo. Les 147 JPEG pèsent à eux seuls 905 Mo, et les plus gros font 14 à 18 Mo.

Exemple : la première photo affichée pèse 1,9 Mo et fait 3 729 × 5 612 pixels, alors que le cadre qui l'affiche fait 640 pixels de haut. Les petites vignettes de 56 pixels reçoivent la même photo d'origine. Le navigateur télécharge donc tout, puis réduit les images à l'écran.

 le site lit les 917 Mo de photos pour leur attribuer une adresse unique, ce qui ralentit aussi la première visite.

### Cause 3 : la feuille de style est fabriquée à la visite

Tant que la feuille de style n'est pas arrivée, le navigateur n'affiche rien. En mode développement, elle est fabriquée au moment même de la visite.

---

## 3. Tests et mesures

### 3.1. Ce qui a été mesuré, et avec quoi

Pour savoir si la page s'affiche assez vite, on chronomètre sa fabrication et on relève le LCP. Les outils sont le journal du serveur, la barre de Symfony et Lighthouse.

Pour compter les questions envoyées à la base, on lit le nombre de requêtes dans l'outil de suivi de Symfony.

Pour le poids des photos, on compte les fichiers et leur taille, dans l'explorateur puis dans l'onglet Réseau du navigateur.

Pour voir si une seule question à la base répond vite, on lit son plan d'exécution avec `EXPLAIN ANALYZE`.

Pour voir si la page saute pendant le chargement, on relève le CLS avec Lighthouse.

### 3.2. L'état de départ, avant les corrections

 Sur `http://127.0.0.1:8888/carousel`, le premier affichage a pris 3 min 25 s. L'affichage suivant a pris 25 s. La feuille de style a mis 1 min 32 s. Chaque photo partait l'une après l'autre, en 15 à 25 s.

La barre Symfony de cette ancienne page indiquait **201 s** pour fabriquer la page, dont 176 s rien que pour préparer l'affichage. La base recevait **164** requêtes. Les photos du site pesaient **917 Mo**.

Aucune de ces durées n'est proche du seuil de 4 secondes. Avec de tels temps, la grande photo ne peut pas apparaître vite : la page doit d'abord être fabriquée, puis la feuille de style doit arriver, puis la photo doit se télécharger.



## 4. Solutions : les corrections apportées

Tout a été fait avec le seul accès disponible : le code source et la base de données.

### 4.1. Une seule question à la base de données

Une nouvelle fonction envoie une seule requête qui récupère uniquement ce que la page affiche (titre, description, nom du fichier), dans le bon ordre. Le contrôleur regroupe ensuite les lignes par guitare, en s'appuyant sur l'identifiant et non sur le titre, car plusieurs fiches portent le même titre.

Résultat :

- 1 requête au lieu de 164, qui renvoie 121 lignes en 8 ms ;
- avec le serveur de test déjà démarré, la fabrication de la page passe de 29 s à 4,4 s.

### 4.2. Des photos à la taille du cadre

Une commande (`app:images:resize`) prépare deux versions de chacune des 229 photos, dans un format d'image moderne et beaucoup plus léger (WebP) :

- une grande image d'environ 1 200 pixels de large, pour le cadre principal ;
- une vignette d'environ 160 pixels de large.

Ces versions sont calculées une seule fois et non à chaque visite, car le serveur n'a que 2 Go de mémoire. Dans la page :

- elle pointe maintenant vers ces versions légères ;
- elle indique la taille de chaque image, ce qui réserve la place et évite que la page saute ;
- seule la première image est chargée tout de suite: les 120 autres attendent que le visiteur défile ;
- les photos d'origine ne sont plus publiées (leurs anciennes adresses répondent « introuvable »), ce qui évite aussi de les relire au premier accès.

Résultat :

- le dossier passe de 917 Mo à 10,9 Mo ;
- la photo d'exemple passe de 1,9 Mo à 79 Ko ;
- la plus grosse grande image fait 262 Ko.

### 4.3. Une feuille de style préparée à l'avance

La feuille de style est maintenant fabriquée une fois, avant les visites, et réduite au minimum. La commande est relancée automatiquement quand on installe le projet.

Résultat :

- la feuille passe de 13 695 à 6 894 octets;
- sa fabrication (1,4 s) n'a plus lieu pendant une visite ;

### 4.4. Les modifications à faire prochainement

- **Réécrire la page pour que le navigateur la fabrique** : cela ne réduirait pas le poids des photos, et une page fabriquée par le serveur convient à une boutique.
- **Découper le site en petits services** : avec 2 Go de mémoire, plusieurs programmes se gêneraient, sans gain de vitesse.
- **Ajouter des index à la base** : avec 164 lignes, ce n'est pas le problème. À reconsidérer seulement si l'outil de suivi montre une requête lente.

---

## 5. Conclusion



**Ce que ces mesures prouvent** : les trois corrections, plus le passage en production avec les fichiers déjà écrits, réduisent à la fois ce que le serveur calcule et ce que le visiteur télécharge. La base, à 8 ms, ne fait plus partie du problème.
**Ce qu'elles ne prouvent pas** : le même chiffre sur le VPS. Tout a été mesuré en local, avec Docker sur Windows.

### 5.1. Rapports Lighthouse

Les résultats sont dans `Resultat lightouse-Mesure0.html` (avant) et `Resultat lighthouse-Mesure1.html` (après).


