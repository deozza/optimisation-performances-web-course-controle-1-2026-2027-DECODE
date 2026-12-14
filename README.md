# Web performances optimization <!-- omit in toc -->

## Table of content <!-- omit in toc -->

- [About this exercice](#about-this-exercice)
- [Pre requisite](#pre-requisite)
- [How to install](#how-to-install)
- [Objectives](#objectives)
  - [Notation](#notation)
    - [Analysis document](#analysis-document-10)
    - [Programming fixes](#programming-fixes-10)
- [Rendu](#rendu)

## Pre requisite

You need to have these installed on your machine :

- docker engine
- docker compose
- psql

## Objective

You have been contacted by the maintainer of this application to improve the performances of the page `/carousel`. The maintainer notices that, after a rewrite of the website, there are little to none visitors. It impacts the revenue of its shop.

Your goal is to analyze the webpage to spot what could lead to its poor performances, how would you fix them, and try to fix them.

The application has been written in PHP with Symfony 7 and is using Tailwindcss. It pulls data from a postgresql database.

Everything is hosted on a singular VPS, which has 2 CPU cores and 2Go of RAM. The VPS is located in Canada (North America).

You only have access to the application source code and the database. You don't have access to the server that host.

### Notation

#### Analysis document /10

- intro
  - why performance is important
- hypothesis
  - what is wrong with the application
- tests and measurements
  - what metrics confirm your hypothesis
  - what tools you will use to measure/test
- solutions
  - what immediate programming solutions could fix the application
- conclusion
  - new measurements to confirm your solutions
  - what could be done in the future to improve the performances again

#### Programming fixes /10

The pull request containing the programming solutions you chose to do in your analysis document. 

## Installation

```bash
# Step 1 : download the project

git clone https://github.com/<your-username>/optimization-php

cd optimization-php

# Step 2 : initialize the docker containers

docker compose up -d --build

docker compose exec optimization-php composer install

# Step 3 : initialize the database

docker compose exec optimization-php bin/console d:d:c

psql postgres://postgres:password@localhost/guitareboissieres -f app/var/db.sql

# Step 4 : start the web server

#docker compose exec optimization-php php -S 0.0.0.0:8000 -t public/

# Step 4 (J'ai changer un peu donc je mets la bonne version) build for production (Apache is started by the container)

docker compose exec optimization-php composer dump-autoload --optimize
docker compose exec optimization-php bin/console tailwind:build --minify
docker compose exec optimization-php bin/console cache:clear
docker compose exec optimization-php bin/console asset-map:compile
docker compose exec optimization-php chown -R www-data:www-data var
```

Your application should now be live at `http://127.0.0.1:8888/carousel`

## How to submit

Fork this project by clicking on this button :

![fork button](assets/fork.png)

Github will clone this repository on your account so you won't modify this template.

Once the execice is done, you will do a Pull Request from the Github page of your repository

![pull request](assets/PR.png)

The title of your Pull Request must contain your name, you firstname and you class.

You will then submit the link of your Pull Request in the Codex app.


## Mes réponses

### Intro

La performance est importante parce qu'elle améliore l'expérience utilisateur: une application fluide affiche vite son contenu, réagit rapidement et reste stable pendant le chargement.
Elle améliore aussi le référencement (SEO). Un site bien positionné attire plus de trafic et gagne en réputation, ce qui peut générer plus de ventes.
Enfin, elle réduit la consommation de ressources (CPU, RAM, stockage, bande passante), et donc la consommation d'électricité et les coûts.
Dans le cas de cette boutique, le mainteneur constate qu'il n'y a presque plus de visiteurs depuis la réécriture du site, ce qui pèse sur le serveur. Une page /carousel trop lente est une cause probable: un visiteur qui attend trop longtemps quitte le site avant d'avoir vu les guitares.

### Hypothèses

**Des images beaucoup trop lourdes.** 
La page charge 121 images, soit environ 737 Mo. Certaines meusurent s'affiche sur 56px de haut. Toutes sont demandées dès l'ouverture, même celles hors écran, ce qui sature la bande passante et retarde l'affichage.

**Les requêtes SQL en cascade.**
Le fichier /CarouselController.php lance des requêtes dans des boucles: 1 requêtes pour les 21 éléments de la galaxie, puis pour chacun 1 requête pour le modèle et 1 pour le liste de ses fichiers, puis 1 requête pour chacun des 121 fichiers. Cela fait 164 requêtes pour une seule page. Chasue aller-retour vers la base ajoute du temps et consomme des ressources du du serveur, et ce nombre augumente avec le catalogue. Quelques requêtes avec des jointures suffiraient.

**Le serveur et l'environnement**
La procédure d'installation lance l'application avec php -S, un serveur de développement qui traite par défaut une requête à la fois : les images attendent les unes derrières les autres. Le fichier d'exemple .env.dist utlise le mode dev, qui ajoute le profiler et des logs détaillés. Les assets ne sont pas compilés, donc les images passent par Synfony, et le Dockerfile n'active pas OPcache.

**Pas de cache et un serveur éloigné**
Aucun cache n'est configuré pour la page, les données ou images: tout est recalculé ou retéléchargé. De plus, le serveur est au Canada. Si les clients sont en Europe, comme le laisse penser le site en français, chaque requête subit une latence supplémentaire.

**Un type de fichier incorrect**
Les images .JPG sont servies avec le type text/html au lieu de image/jpeg.

### Tests et mesures

Les mesures sont faites en local [test](http://127.0.0.1:8888/carousel), avant toute correction.

| Métrique | Outil | Avant |
|---|---|---|
| Score de performance | Lighthouse | 87/100 |
| First Contentful Paint (FCP) | Lighthouse | 0,8 s |
| Largest Contentful Paint (LCP) | Lighthouse | 2,3 s |
| Cumulative Layout Shift (CLS) | Lighthouse | 0 |
| Total Blocking Time (TBT) | Lighthouse | 0 ms |
| Time To First Byte (TTFB) | Lighthouse | 110 ms |
| Économie possible sur les images | Lighthouse | 185 431 Kio |
| Nombre de requêtes HTTP | DevTools Network | 125 |
| Poids transféré | DevTools Network | 737 Mo |
| Temps de chargement complet (Load) | DevTools Network | 7,12 s |
| Nombre de requêtes SQL | Profiler Symfony | 164 (20 à 41 ms) |
| Temps de génération de la page | Profiler Symfony | 119 à 172 ms |
| Mémoire utilisée | Profiler Symfony | 6 Mio |

![Réseau avant correction](captures/avant-network.png)

![Scrore Lighthouse avant correction](captures/avant-lighthouse.png)

![Recommandation Lighthouse](captures/avant-recommandations.png)

**Interprétation.**
Les images sont le problème principal : 737 Mo sont transférés pour une seule page. Même en local, sans limite de débit, le chargement complet prend 7,12 s. Avec une connexion à 10 Mbit/s, ce transfert prendrait théoriquement environ 10 minutes. Sur le graphique réseau, les images arrivent par vagues successives : elles attendent leur tour avant d'être servies.

Lighthouse signale aussi une durée de cache insuffisante. Les 164 requêtes SQL sont confirmées, mais elles pèsent peu en local (20 à 41 ms). Le CLS est de 0 : la page reste stable.

Le score de 87/100 est à relativiser : il ne mesure pas directement le poids total de la page, et le test est fait sans la distance qui sépare un visiteur du serveur.

### Les solutions

Les corrections sont classées par gain attendu.

**1. Optimiser les images.**
Créer pour chaque photo des versions redimensionnées en WebP : une petite pour les miniatures (environ 200 px de large) et une moyenne pour l'image principale (environ 1200 px). Ajouter loading="lazy" aux images hors écran. Renseigner aussi width, height et alt. Cela réduit fortement le poids transféré et le nombre d'images chargées à l'ouverture.

**2. Mettre les fichiers statiques en cache.**
Compiler les assets avec bin/console asset-map:compile : ils sont alors servis directement par le serveur web, sans passer par Symfony. Comme leur nom contient une empreinte du contenu, on peut leur donner une durée de cache longue avec l'en-tête Cache-Control. La conversion en WebP corrige aussi le type envoyé pour les fichiers .JPG.

**3. Utiliser un environnement de production.**
Passer en APP_ENV=prod, remplacer php -S par Apache (déjà présent dans le Dockerfile, mais à configurer), activer OPcache et la compression du HTML et du CSS.

**4. Réduire le nombre de requêtes SQL.**
Remplacer les requêtes dans les boucles par une ou deux requêtes avec des jointures dans un repository. Ajouter un index sur modeles_files.modeles_id, qui sera utile si le catalogue grandit.

**5. Mettre la page en cache.**
Le catalogue change peu : on peut garder en cache les données ou la page quelques minutes, ce qui évite de les recalculer à chaque visite.

### Conclusion

| Métrique | Avant | Après |
|---|---|---|
| Poids transféré à l'ouverture | 737 Mo | 362 ko (après les images) |
| Requêtes HTTP à l'ouverture | 125 | 12 (après les images) |
| Temps de chargement (Load) | 7,12 s | 273 ms (après les images) |
| Poids des 121 images de la page | 737 Mo | 2,4 Mo (taille des fichiers) |
| Requêtes SQL | 164 | 1 |
| Page HTML transférée | 83 ko | 7,4 ko (compression) |

![Réseau après optimisation des images](captures/apres-images-network.png)

![Une seule requête SQL](captures/apres-doctrine.png)


Les mesures « après » à l'ouverture ont été faites en émulation mobile, et celles « avant » sur ordinateur : elles donnent un ordre de grandeur et ne sont pas strictement comparables. Le poids total des images et le nombre de requêtes SQL ne dépendent pas de l'écran.

Le problème principal venait des images. La réduction des requêtes SQL a peu d'effet visible en local, mais évite que leur nombre augmente avec le catalogue.

**Améliorations possibles**
- Utiliser un CDN pour rapprocher les fichiers des visiteurs.
- Adapter la page aux mobiles (balise viewport et mise en page responsive).
- Ajouter srcset pour servir une image adaptée à chaque écran.
- Paginer le catalogue ou charger les guitares au fil du défilement.
- Générer automatiquement les versions réduites à l'ajout d'une photo.
- Activer HTTPS et HTTP/2.