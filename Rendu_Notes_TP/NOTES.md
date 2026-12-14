# Analyse de la page /carousel

## Introduction et contexte

Nous avons été contacté par le responsable de cette application afin d'améliorer les performances de la page `/carousel` car à la suite de la refonte il a eu une perte quasi totale de visiteurs sur son site ce qui implique que les revenus de sa boutique sont quasi nuls.
D'après une étude de Google, _The Need for Mobile Speed_ publiée en 2016, sur mobile, plus de la moitié des gens partent si une page met plus de 3 secondes à s'afficher. De plus, Google prend également la vitesse du site en compte dans son classement donc au niveau du référencement les sites lents comme celui-ci est mal référencé.
Enfin, le serveur est petit (2 cœurs, 2 Go de RAM), il ne peut pas se permettre de gaspiller des ressources.

## Hypothèses

1. Les images sont beaucoup trop lourdes. Le premier indice est apparu dès le clonage du dépôt, qui a pris beaucoup de temps. En regardant son contenu, le dossier `app/assets/img/` pèse à lui seul environ 918 Mo pour 230 fichiers, dont certains dépassent 19 Mo. La page affiche les photos originales, certaines font 6000 x 4000 px. Les miniatures utilisent le même fichier que la grande image alors qu'elles font 56 px de haut. Il n'y a pas de lazy loading, donc toutes les images sont chargées d'un coup.
2. Il y a trop de requêtes SQL. En lisant `CarouselController.php` on voit que le contrôleur récupère les galaxies avec `findAll()` puis lance dans une boucle un `find()` pour le modèle et un `findBy()` pour ses fichiers et enfin un `find()` pour chaque image dans une boucle imbriquée. Donc pour chargé une galaxie il fait plusieurs `find()`donc le serveur va mettre plus de temps à construire le HTML à cause des n allers-retours vers la base.
   C'est le problème N+1 : le nombre de requêtes augmente avec le nombre de guitares et d'images, au lieu d'une seule requête avec des jointures. Comme PHP est synchrone, il attend la réponse de chaque `find()` avant de lancer le suivant, donc les temps d'attente s'additionnent.
   De plus, en lisant `app/var/db.sql`, on voit que seules les clés primaires (`id`) sont indexées. Les colonnes utilisées pour les recherches et les jointures (`modeles_files.modeles_id`, `modeles_files.directus_files_id`, `galaxy.modele`) ne le sont pas, ce qui oblige PostgreSQL à parcourir toute la table.

3. En arrivant sur le site on peut remarquer la barre Profiler de symphony et dans le code ce qui nous confirme que c'est bien ça c'est que l'application tourne en mode développement comme le définit `APP_ENV=dev` dans `.env.dist`. Dans ce mode Symfony vérifie ses fichiers collecte des données de débogage et écrit des logs à chaque requête ce qui ralentit toutes les réponses. On devrait utiliser le mode production. De plus, dans ce mode, il traite les requêtes une par une,les visiteurs et les fichiers demandés font donc la queue.
   Source :
   https://www.nicelydev.com/symfony/barre-debug-profiler-symfony
   https://www.nicelydev.com/symfony/env#h3_0

4. Le serveur est au Canada alors que les clients sont plutôt en France, ce qui ajoute environ 100 ms de latence à chaque aller-retour.
   Ce problème ne pourra pas être corrigé car on ne touche pas au côté serveur, mais je le mets quand même.

5. La page n'est pas adaptée aux mobiles. Lighthouse signale « Optimize viewport for mobile », et en lisant `app/templates/base.html.twig` on voit qu'il n'y a pas de balise `<meta name="viewport">` dans le `<head>`. Sans cette balise un téléphone affiche la page comme sur un écran d'ordinateur d'environ 980 px de large puis la rétrécit pour qu'elle tienne dans l'écran ce qui entraine que le texte devient minuscule et l'utilisateur doit zoomer.

## Tests et mesures

### Hypothèse 1 : les images

Test réalisé avec l'onglet Network de Chrome, cache désactivé, sur la page `/carousel` en local.

- 130 requêtes
- 737 Mo transférés
- Chargement terminé en 7,59 s, alors que le site tourne en local, donc le réseau n'est pas prit en compte, ça aurait prit sans doute beaucoup plus de temps.
- En triant par taille j'ai remarsuénque les plus gros fichiers sont tous des images de plus de 11 Mo, la plus lourde pèse 19,3 Mo.

On remarque aussi que les images sont envoyées avec le type `text/html` au lieu de `image/jpeg` ou `image/webp`.

Ces mesures confirment l'hypothèse 1 qui sont le poids des images est la cause principale de la lenteur de la page.
Voir screenshot dans `Rendu_Notes_TP/Screenshot/hypothese1_avant_network.png`

Test Lighthouse (mobile, navigation privée) :

| Métrique                 | Résultat | Seuil « bon » Google |
| ------------------------ | -------- | -------------------- |
| Score performance        | 70 / 100 | 90+                  |
| First Contentful Paint   | 1,5 s    | < 1,8 s              |
| Largest Contentful Paint | 137,9 s  | < 2,5 s              |
| Total Blocking Time      | 240 ms   | < 200 ms             |
| Cumulative Layout Shift  | 0        | < 0,1                |
| Speed Index              | 1,6 s    | < 3,4 s              |

Le score de 70 sous-estime le problème : le texte s'affiche vite (FCP 1,5 s), mais la plus grande image n'apparaît qu'après 137,9 s (LCP). Lighthouse mesure un poids total de 719 709 KiB (environ 737 Mo), ce qui correspond à la mesure faite dans l'onglet Network. Il recommande d'optimiser la livraison des images, d'utiliser le cache et d'ajouter les attributs `width` et `height` aux images.

Voir screenshot dans `Rendu_Notes_TP/Screenshot/hypothese1_avant_lighthouse_metriques.png` et `Rendu_Notes_TP/Screenshot/hypothese1_avant_lighthouse_diagnostics.png`

### Hypothèse 2 : les requêtes SQL

Test réalisé avec le Symfony Profiler, onglet Doctrine, sur la page `/carousel`. (voir screenshot : `Rendu_Notes_TP/Screenshot/hypothese2_avant_doctrine.png` )

- 164 requêtes SQL pour une seule page
- seulement 4 requêtes différentes, répétées en boucle (1 sur `galaxy`, 21 sur `modeles`, 21 sur `modeles_files`, 121 sur `directus_files`)
- temps total des requêtes : 23,80 ms

| Table                         | Nombre de requêtes | Temps    |
| ----------------------------- | ------------------ | -------- |
| `directus_files` (par image)  | 121                | 15,42 ms |
| `modeles` (par galaxie)       | 21                 | 3,49 ms  |
| `galaxy`                      | 1                  | 2,53 ms  |
| `modeles_files` (par galaxie) | 21                 | 2,35 ms  |
| Total                         | 164                | 23,80 ms |

Le problème N+1 est confirmé : le nombre de requêtes augmente avec le nombre de guitares et d'images. Même si le temps total reste faible, car la base est petite, l'impact sera présent et non négligeable lorsqu'il y aura beaucoup plus de données.
En cliquant sur « Explain query » dans le Profiler, on voit que la recherche dans `modeles_files` par `modeles_id` se fait avec un `Seq Scan` (lecture de toute la table), alors que la recherche dans `directus_files` par `id` utilise un `Index Scan`. Cela confirme que `modeles_id` n'a pas d'index. Avec le volume actuel, l'effet reste faible.
Comparé au LCP de 137,9 secondes l'impact actuel est mineur ce n'est pas la cause principale de la lenteur.

### Hypothèse 3 : le mode dev

Comme expliqué dans les hypothèses on remarque sur le site le Symphony Profiler, de plus on l'avait déjà remarqué dans le code dans le `.env.dist`.

Test réalisé avec le Symfony Profiler, onglets Configuration et Performance, sur la page `/carousel`. (voir screenshot : `Rendu_Notes_TP/Screenshot/hypothese3_avant_configuration.png` )

- Environnement : `dev`, debug activé
- Temps total d'exécution : 155 ms, dont 44 ms pour l'initialisation de Symfony
  (voir screen `Rendu_Notes_TP/Screenshot/hypothese3_avant_performance.png`)

Le mode développement est confirmé. Il ajoute du travail à chaque requête (vérification des fichiers, collecte des données pour le Profiler, logs), ce qui alourdit le temps de réponse. Comparé au LCP de 137,9 secondes, cet impact reste mineur, mais un site en production ne doit pas tourner dans ce mode, qui affiche en plus des informations de débogage aux visiteurs.

### Hypothèse 5 : la balise viewport

Test réalisé avec le mode appareil des DevTools et Lighthouse.

En mode mobile la page s'affiche comme sur un écran d'ordinateur puis est rétrécie : le texte est difficile à lire sans zoomer. Lighthouse confirme le problème avec l'alerte « Optimize viewport for mobile », et précise que les interactions tactiles peuvent être retardées de jusqu'à 300 ms. Ce problème n'est pas pris en compte dans le score Lighthouse. Sa correction n'améliorera pas le score mais la lisibilité et la réactivité sur mobile.
Voir screenshots : `Rendu_Notes_TP/Screenshot/hypothese5_mobile_avant.png` et `Rendu_Notes_TP/Screenshot/hypothese5_lighthouse_avant.png`

## Solutions

### Hypothèse 1 : les images

Toutes les images ont été converties en WebP et réduites à 1600 px maximum avec ImageMagick. Elles sont enregistrées dans un dossier à part, pour conserver les originaux :

```bash
magick mogrify -path app/assets/img/webp -auto-orient -resize '1600x1600>' -quality 80 -format webp app/assets/img/*.*
```

C'est surtout le redimensionnement qui fait gagner du poids : les originaux font jusqu'à 6000 x 4000 px, et plusieurs images étaient déjà en WebP.

Le template utilise maintenant ces nouvelles images. J'ai aussi ajouté `loading="lazy"` pour que les images ne se chargent qu'au défilement. Seule la première grande image, qui détermine le LCP, est chargée en priorité grâce à `fetchpriority="high"`.

Le résultat est visible dès le premier chargement de la page : 27 requêtes au lieu de 130, les suivantes n'arrivant qu'au fur et à mesure du défilement. Le poids transféré passe de 737 Mo à 2,8 Mo, et le chargement se termine en 6,93 s au lieu de 7,59 s.
Voir screenshot : `Rendu_Notes_TP/Screenshot/hypothese1_apres_network.png`

| Métrique                 | Avant   | Après (images) |
| ------------------------ | ------- | -------------- |
| Requêtes au chargement   | 130     | 27             |
| Poids transféré          | 737 Mo  | 2,8 Mo         |
| Score Lighthouse         | 70      | 94             |
| Largest Contentful Paint | 137,9 s | 3,1 s          |
| First Contentful Paint   | 1,5 s   | 1,1 s          |
| Total Blocking Time      | 240 ms  | 80 ms          |
| Cumulative Layout Shift  | 0       | 0,025          |
| Speed Index              | 1,6 s   | 1,1 s          |

Le LCP passe de 137,9 s à 3,1 s, proche du seuil de 2,5 s recommandé par Google. Il reste légèrement au-dessus, car Lighthouse simule un mobile en 4G lente et les images de 1600 px restent plus grandes que nécessaire sur un petit écran. Les résultats de Lighthouse varient d'un test à l'autre : ces chiffres sont ceux du test le plus représentatif, en navigation privée.

Voir screenshot : `Rendu_Notes_TP/Screenshot/hypothese1_apres_lighthouse_metriques.png` et `Rendu_Notes_TP/Screenshot/hypothese1_apres_lighthouse_score.png`

### Hypothèse 2 : les requêtes SQL

Les boucles du contrôleur ont été remplacées par une seule requête avec des jointures ajoutée dans `GalaxyRepository` :

```sql
SELECT galaxy.id, galaxy.title, galaxy.description, directus_files.filename_disk
FROM galaxy
JOIN modeles_files ON modeles_files.modeles_id = galaxy.modele
JOIN directus_files ON directus_files.id = modeles_files.directus_files_id
ORDER BY galaxy.sort, modeles_files.id::int
```

Elle récupère toutes les galaxies et leurs images en une seule fois. Le contrôleur regroupe ensuite les lignes par galaxie sans faire d'autre requête.La table `modeles` n'est plus interrogée car son `id` est déjà présent dans `galaxy.modele`.

Un index a aussi été ajouté sur `modeles_files.modeles_id` (`app/var/indexes.sql`). Avec le volume actuel, PostgreSQL ne l'utilise pas forcément mais il servira quand la base grandira car ce seront des problèmes dans le futur.

| Métrique     | Avant    | Après   |
| ------------ | -------- | ------- |
| Requêtes SQL | 164      | 1       |
| Temps SQL    | 23,80 ms | 5,04 ms |

Voir screenshot : `Rendu_Notes_TP/Screenshot/hypothese2_apres_doctrine.png`

### Hypothèse 3 : le mode dev

Non corrigée dans ce TP. La solution serait de passer en `APP_ENV=prod` et de vider le cache (`bin/console cache:clear --env=prod`). D'après les mesures son impact est faible comparé à celui des images.

### Hypothèse 4 : le serveur au Canada

Non corrigée, car elle concerne l'hébergement, auquel nous n'avons pas accès. Une solution serait d'utiliser des serveurs en Europe, pour servir les images plus près des visiteurs.

### Hypothèse 5 : la balise viewport

Ajout de la balise `<meta name="viewport" content="width=device-width, initial-scale=1">` dans le `<head>` de `base.html.twig`. Le navigateur mobile utilise maintenant la vraie largeur de l'écran au lieu de simuler un écran d'ordinateur, et l'alerte Lighthouse « Optimize viewport for mobile » a disparu.
Voir screenshots : `Rendu_Notes_TP/Screenshot/hypothese5_mobile_apres.png` et `Rendu_Notes_TP/Screenshot/hypothese5_lighthouse_apres.png`

## Conclusion

## Conclusion

Les corrections apportées ont fortement amélioré les performances de la page `/carousel`. La cause principale de la lenteur était bien le poids des images. Leur conversion en WebP, leur redimensionnement et le lazy loading améliorent complètement la vitesse de chargement du site. La réduction des requêtes SQL et l'ajout de la balise viewport complètent ces corrections.

| Métrique                   | Avant    | Après   |
| -------------------------- | -------- | ------- |
| Score Lighthouse           | 70       | 97      |
| Largest Contentful Paint   | 137,9 s  | 2,5 s   |
| First Contentful Paint     | 1,5 s    | 1,1 s   |
| Total Blocking Time        | 240 ms   | 50 ms   |
| Cumulative Layout Shift    | 0        | 0.019   |
| Speed Index                | 1,6 s    | 1,1 s   |
| Requêtes au chargement     | 130      | 37      |
| Poids transféré            | 737 Mo   | 3,6 Mo  |
| Fin du chargement (Finish) | 7,59 s   | 6,59 s  |
| Requêtes SQL               | 164      | 1       |
| Temps SQL                  | 23,80 ms | 5,04 ms |
| Alerte viewport mobile     | Oui      | Non     |

Le temps « Finish » baisse peu (de 7,59 s à 6,59 s), car il réuni aussi des requêtes tardives qui ne concernent pas l'affichage, comme celles de la barre du Profiler. Pour juger la vitesse ressentie par l'utilisateur ce sont le LCP et le poids transféré qui comptent.
Voir screenshots : `Rendu_Notes_TP/Screenshot/conclusion_network.png` et `Rendu_Notes_TP/Screenshot/conclusion_lighthouse.png`

### Pour aller plus loin

- **Images adaptées à l'écran** : générer plusieurs tailles et utiliser l'attribut `srcset`, pour que les mobiles téléchargent des images plus petites.
- **Mode production** (hypothèse 3) : passer en `APP_ENV=prod` et compiler les assets avec `asset-map:compile`, ce qui permettrait aussi de mettre les images en cache dans le navigateur.
- **Page adaptée aux mobiles** : passer sur une seule colonne sur petit écran. Aujourd'hui, les miniatures dépassent de l'écran sur certaines guitares.
- **Serveurs en Europe** (hypothèse 4), pour réduire la latence liée au serveur situé au Canada.
- **Alléger le dépôt Git** : supprimer les 109 images inutilisées (225 Mo) et ne plus versionner les originaux. Pour régler le problème du clone ressenti dès le début.
- **Mettre à jour Symfony** : En regardant la version depuis la racine du projet grâce à cette commande `docker compose exec optimization-php php bin/console --version` j'ai vu que la version 7.2.3 n'est plus maintenue depuis juillet 2025 donc ne reçoit plus de correctif de sécurité.
