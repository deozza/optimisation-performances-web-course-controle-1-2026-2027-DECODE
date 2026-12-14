# REVIEW

## 1. Introduction

La performance d'une application web est cruciale pour offrir une expérience utilisateur optimale. Des temps de chargement rapides et une navigation fluide sont essentiels pour maintenir l'engagement des utilisateurs et réduire le taux de rebond. En effet, le propriétaire du site web en est le parfait exemple, car après avoir réécrit le site web, il a constaté une baisse significative du nombre de visiteurs et des ventes. Cela peut être attribué à des problèmes de performance qui ont un impact direct sur l'expérience utilisateur.

De plus, son VPS n'a que 2 cœurs et 2 Go de RAM. Chaque requête inutile (SQL ou HTTP) consomme une ressource rare. Avec quelques visiteurs simultanés, le serveur peut rapidement devenir surchargé.

La performance a aussi un impact sur le référencement : Google utilise les Core Web Vitals (LCP, INP, CLS) dans son classement. Une page lente descend dans les résultats de recherche et reçoit donc encore moins de visiteurs.

C'est pourquoi il est important d'identifier les problèmes de performance et de mettre en place des solutions pour les résoudre. Dans ce rapport, nous allons examiner les problèmes de performance du site web et proposer des recommandations pour améliorer la vitesse de chargement et l'expérience utilisateur globale.

## 2. Hypothèse

En premier lieu, nous allons lancer Lighthouse sur la page d'accueil du site web pour identifier les problèmes de performance. Lighthouse est un outil disponible sur Chrome DevTools qui permet d'analyser les performances, l'accessibilité et les bonnes pratiques d'une application web. Il fournit des recommandations pour améliorer la vitesse de chargement et l'expérience utilisateur.

[Lighthouse Screenshots](./assets/lighthouse.png)

On peut constater que le score de performance est de 54/100, ce qui est relativement faible. Cela indique qu'il y a des problèmes de performance qui doivent être résolus pour améliorer l'expérience utilisateur.

### Hypothèse 1 : Problèmes de performance liés aux images

En consultant le site web, j'ai remarqué que les images des produits mettaient beaucoup de temps à se charger. Dès qu'elles ne sont plus dans le viewport, elles sont rechargées. Les images sont donc chargées, en même temps et à chaque fois qu'elles sont visibles, ce qui ralentit le temps de chargement.

Aussi, j'ai remarqué les images ont une grande résolution (par exemple pour la première image : 3729 × 5612 px), ce qui peut ralentir le temps de chargement. Il serait intéressant de vérifier si les images sont optimisées pour le web et si elles sont servies dans un format approprié.

### Hypothèse 2 : Problèmes de cache du navigateur

Avec la première hypothèse, on peut se demander si le problème de performance peut être lié à un problème de cache du navigateur. Si les images ne sont pas correctement mises en cache, cela peut entraîner des temps de chargement plus longs et une expérience utilisateur médiocre.

Lorsqu'on navigue sur le site web, on peut constater que les images sont rechargées à chaque fois qu'on rafraîchit la page. Cela peut être dû à un problème de configuration du serveur ou à une mauvaise gestion des en-têtes HTTP.

### Hypothèse 3 : Beaucoup de requêtes SQL

Sur le Symfony Profiler, on peut constater qu'il y a beaucoup de requêtes vers la base de données pour charger la page d'accueil : 164 requêtes. Cela peut entraîner des temps de chargement plus longs et une expérience utilisateur médiocre. Il serait intéressant de vérifier si le code est optimisé pour réduire le nombre de requêtes nécessaires pour charger la page d'accueil.

[Voir le screenshot](./assets/http-requests.png)

En regardant le contrôleur [CarouselController](./app/src/Controller/CarouselController.php), on voit que les méthodes `find()` et `findBy()` sont appelées dans deux boucles imbriquées, ce qui crée un problème de type N+1. On peut aussi se demander si la colonne utilisée pour la jointure (`modeles_files.modeles_id`) possède un index.

### Hypothèse 4 : Les images passent par Symfony

L'application tourne en mode `dev` (il n'y a pas de fichier `.env`, Symfony utilise donc `.env.dist` avec `APP_ENV=dev`). Dans ce mode, AssetMapper sert chaque image en démarrant Symfony, au lieu de laisser le serveur web envoyer un simple fichier. En plus, le serveur utilisé est `php -S`, le serveur intégré de PHP, qui ne traite qu'**une seule requête à la fois**. Les 121 images passent donc les unes après les autres dans PHP.

## 3. Tests et mesures

Pour tester les hypothèses, nous allons effectuer des mesures de performance sur la page d'accueil du site web. Nous allons utiliser des outils tels que Lighthouse, Chrome DevTools, psql et Symfony Profiler pour mesurer le temps de chargement, le poids des images et le nombre de requêtes HTTP.

### Tests et mesures pour l'hypothèse 1 et 2

Si on s'attarde aux requetes HTTP, sur 130 requêtes, 122 sont des images. Elles font au total 736 Mo, ce qui est très lourd. [Voir le screenshot](./assets/image-request-http.png)

On remarque aussi sur ce screenshot que la colonne « Type » indique `text/html` pour toutes les images : le serveur annonce un mauvais type de fichier.

Voici un tableau récapitulatif des mesures concernant les images sur la page d'accueil du site web :

| Mesure                              | Valeur                                        |
| ----------------------------------- | --------------------------------------------- |
| Images dans la page                 | 121                                           |
| Poids total des images téléchargées | 736 Mo                                        |
| Images de plus de 1 Mo              | 83                                            |
| Images de plus de 5 Mo              | 60                                            |
| Plus grosse image                   | 19,3 Mo                                       |
| Image LCP                           | 3729×5612 px, 1,87 Mo, affichée en 516×640 px |
| Images en `loading="lazy"`          | Aucune                                        |

Dans le rapport Lighthouse, on peut voir que les images sont identifiées comme un problème de performance, l'élément LCP est une image. Elle met 671.4 s à se charger. Cela signifie que l'image est le principal élément visible pour l'utilisateur et qu'elle doit être chargée rapidement pour offrir une bonne expérience utilisateur. [Voir le screenshot Lighthouse LCP](./assets/image-lcp.png)

Si on observe le temps de chargement de l'image, on constate que le téléchargement de l'image ne prend que 90 ms mais le « délai de rendu de l'élément » est de 9 010 ms. Le cache ne suffit donc pas à régler le problème : l'image est trop grosse, même une fois téléchargée.

De plus, aucune image n'est chargée en lazy loading, ce qui signifie que toutes les images sont chargées en même temps, même celles qui ne sont pas visibles à l'écran.
Sur une connexion à 9 Mbit/s, télécharger 736 Mo prend environ 10 minutes. La page ne finit jamais de charger pour un visiteur réel.

L'hypothèse 1 est confirmée.

Pour le cache (hypothèse 2), on revient sur le screenshot de l'onglet Network. Dans la colonne « Size », toutes les images indiquent `(disk cache)` : elles sont donc bien gardées en cache par le navigateur. [Voir le screenshot](./assets/image-request-http.png)

Le rechargement observé ne vient donc pas d'un manque de cache, mais de la taille des images : même lues depuis le cache, le navigateur doit décoder à nouveau des photos de plus de 20 millions de pixels, ce qui prend du temps (voir le délai de rendu de 9 010 ms plus haut). L'hypothèse 2 est donc une conséquence de l'hypothèse 1.

### Tests et mesures pour l'hypothèse 3

Le Symfony Profiler confirme le problème, on voit 164 requêtes SQL pour afficher une seule page, mais seulement 4 requêtes sont différentes. [Voir le screenshot](./assets/http-requests.png)

En groupant les requêtes identiques dans le profiler, on voit d'où elles viennent : 121 requêtes sur `directus_files` (une par image), 21 sur `modeles` et 21 sur `modeles_files` (une par guitare), plus 1 sur `galaxy`. C'est bien un N+1. [Voir le screenshot](./assets/sql-n-plus-1.png)

La timeline du profiler montre que le contrôleur prend 107 ms sur les 154 ms de la page. [Voir le screenshot](./assets/profiler-performance.png)

| Mesure                               | Valeur                                          |
| ------------------------------------ | ----------------------------------------------- |
| Requêtes SQL                         | 164 (4 différentes)                             |
| Temps SQL (profiler)                 | entre 27 et 40 ms selon les essais              |
| Index sur `modeles_files.modeles_id` | aucun (seules les clés primaires sont indexées) |

Sur un VPS de 2 cœurs, 164 allers-retours vers la base de données coûtent cher dès que plusieurs visiteurs arrivent en même temps. L'hypothèse 3 est confirmée.

### Tests et mesures pour l'hypothèse 4

Dans l'onglet Network, la colonne « Type » indique `text/html` pour toutes les images au lieu de `jpeg`. Cela montre qu'elles ne sont pas envoyées comme de simples fichiers par le serveur web, mais générées par PHP via Symfony. [Voir le screenshot](./assets/image-request-http.png)

Comme le serveur `php -S` ne traite qu'une requête à la fois, la page HTML et les 121 images font la queue dans un seul processus PHP. L'hypothèse 4 est confirmée.

## 4. Solutions

### Solution 1 : Optimiser les images avant leur insertion en base de données

Le problème vient de la source : les photos sont envoyées dans le CMS telles qu'elles sortent de l'appareil photo (jusqu'à 6000 × 4000 px et 19 Mo), puis enregistrées telles quelles dans la table `directus_files`. La solution la plus simple est donc de **redimensionner et compresser chaque photo au moment de l'upload, avant de l'enregistrer et de l'insérer en base**. Le site n'affiche alors que des images déjà légères : aucun traitement n'est fait pendant la visite, le code du site ne change pas, et cela fonctionne de la même façon en local et en production.

Le traitement à appliquer à chaque photo :

- réduire le plus grand côté à **1280 px** maximum : c'est suffisant pour un bloc de 640 px de haut, même sur un écran Retina ;
- compresser en JPEG avec une qualité de **75 %** : la différence ne se voit pas à l'œil nu ;
- ne pas toucher aux images déjà plus petites, sinon elles seraient agrandies et deviendraient plus lourdes.

**Pour les nouvelles photos**, ce traitement s'ajoute à l'étape d'upload du CMS (par exemple avec un hook Directus déclenché à chaque upload), avant l'enregistrement du fichier et la création de la ligne dans `directus_files`. Les colonnes `width`, `height` et `filesize` de cette table contiennent alors directement les valeurs de l'image optimisée.

**Pour les photos déjà en base**, on applique une seule fois le même traitement sur les fichiers existants, puis on met à jour les colonnes `width`, `height` et `filesize` correspondantes.

**Preuve :** pour vérifier le gain, nous avons appliqué ce traitement à une copie des images du projet, avec `sips`, l'outil d'images intégré à macOS (sur Linux, `mogrify -resize '1280x1280>' -quality 75` d'ImageMagick fait la même chose) :

```bash
find . -type f \( -iname '*.jpg' -o -iname '*.jpeg' \) -size +1M \
  -exec sips -Z 1280 -s formatOptions 75 {} \;
```

Le filtre `-size +1M` limite le traitement aux photos de plus de 1 Mo : lors d'un premier essai sans ce filtre, `sips` avait agrandi 34 petites images, qui étaient devenues plus lourdes.

| Mesure                          | Avant   | Après le traitement |
| ------------------------------- | ------- | ------------------- |
| Photos réduites                 | –       | 108                 |
| Poids des 121 images de la page | 736 Mo  | **21,2 Mo**         |
| Poids de l'image LCP            | 1,87 Mo | **171 Ko**          |
| Poids du dossier des images     | 962 Mo  | 37 Mo               |

Les images restent servies par Symfony en mode `dev` : cette solution réduit le poids de chaque requête, mais ne règle pas l'hypothèse 4 (voir « Ce qui pourrait être fait dans le futur »).

### Solution 2 : Lazy loading et priorité sur l'image LCP

Dans le template `carousel/index.html.twig`, nous avons modifié les balises `<img>` :

```twig
{# Image principale de la 1re guitare = élément LCP #}
<img src="{{ asset('img/' ~ item.files[0].filename_disk) }}"
     alt="{{ item.title|striptags }}"
     class="w-full h-[640px] object-cover" decoding="async"
     {% if loop.first %}fetchpriority="high"{% else %}loading="lazy"{% endif %}>

{# Vignettes #}
{% for file in item.files|slice(1) %}
    <img src="{{ asset('img/' ~ file.filename_disk) }}"
         alt="{{ item.title|striptags }}"
         class="w-full max-h-14 object-cover" loading="lazy" decoding="async">
{% endfor %}
```

- `loading="lazy"` sur 120 images sur 121 : les images ne sont téléchargées que lorsqu'elles approchent de l'écran.
- `fetchpriority="high"` sur la première image, pour que le navigateur la télécharge en priorité.
- `alt` : le nom de la guitare, pour l'accessibilité et le SEO.

La hauteur fixe `h-[640px]` de l'image principale réserve sa place avant son chargement, ce qui garde le CLS bas.

**Preuve :** dans le code source de la page envoyé au navigateur, la première image porte bien `fetchpriority="high"`, et toutes les suivantes `loading="lazy"`, `decoding="async"` et un `alt` avec le nom de la guitare. Sur les 121 images de la page, 120 sont en lazy loading. [Voir le screenshot](./assets/lazy-loading-apres.png)

### Solution 3 : Une seule requête SQL au lieu de 164

Nous avons remplacé les boucles du contrôleur par une seule requête SQL avec des jointures, dans `GalaxyRepository::findCarouselItems()` :

```sql
SELECT g.id, g.title, g.description, df.filename_disk
FROM galaxy g
LEFT JOIN modeles_files mf ON mf.modeles_id = g.modele
LEFT JOIN directus_files df ON df.id = mf.directus_files_id
ORDER BY g.sort NULLS LAST, g.id, mf.id
```

La requête ne lit que les colonnes affichées et ne crée pas d'entités Doctrine. La jointure sur `modeles` a été retirée, car `galaxy.modele` contient déjà l'identifiant utilisé dans `modeles_files`.

À noter : l'ancien code n'avait pas de `ORDER BY`, donc l'ordre des guitares dépendait de l'ordre de stockage dans PostgreSQL, qui n'est pas garanti. La page suit maintenant `galaxy.sort`, l'ordre choisi dans le CMS. Les 121 images affichées sont les mêmes, mais l'ordre des guitares change un peu.

Nous avons aussi ajouté une migration qui crée un index sur la colonne de jointure :

```sql
CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id);
```

Avec 164 lignes, le gain est négligeable aujourd'hui (la requête prend 0,39 ms), mais l'index évite que la page ralentisse quand le catalogue grandira.

**Preuve :** le Symfony Profiler n'affiche plus qu'**une seule requête SQL**, exécutée en 1,38 ms, contre 164 requêtes avant. [Voir le screenshot](./assets/sql-apres.png)

Dans la timeline du profiler, le « code-barres » de requêtes a disparu : Doctrine ne prend plus que 1,4 ms, le contrôleur 26 ms au lieu de 107 ms, et la page entière 31 ms au lieu de 154 ms. [Voir le screenshot](./assets/profiler-performance-apres.png)

### Solution 4 : Cache HTTP

Nous avons ajouté `#[Cache(maxage: 300, smaxage: 3600, public: true)]` sur le contrôleur. Le navigateur garde la page 5 minutes et un CDN 1 heure. C'est possible car le contenu change rarement et la page est la même pour tout le monde.

**Preuve :** dans l'onglet « Response » du Symfony Profiler, la page renvoie maintenant l'en-tête `cache-control: max-age=300, public, s-maxage=3600`, au lieu de `no-cache, private` avant. [Voir le screenshot](./assets/cache-apres.png)

## 5. Conclusion

### Nouvelles mesures

Après avoir appliqué les solutions 2, 3 et 4, nous avons relancé les mesures avec le Symfony Profiler :

| Mesure                  | Avant               | Après                                | Évolution |
| ----------------------- | ------------------- | ------------------------------------ | --------- |
| Requêtes SQL            | 164 (4 différentes) | **1**                                | −99 %     |
| Temps SQL               | 27 à 40 ms          | **1,4 ms**                           | −96 %     |
| Temps du contrôleur     | 107 ms              | **26 ms**                            | −76 %     |
| Temps total de la page  | 154 ms              | **31 ms**                            | −80 %     |
| Images en lazy loading  | 0 / 121             | **120 / 121**                        |           |
| En-tête `Cache-Control` | `no-cache, private` | `max-age=300, public, s-maxage=3600` |           |

Screenshots : [requête SQL](./assets/sql-apres.png), [timeline](./assets/profiler-performance-apres.png), [lazy loading](./assets/lazy-loading-apres.png), [cache HTTP](./assets/cache-apres.png).

La solution 1 (optimisation des images) n'est pas encore appliquée sur le site. Son effet a été mesuré sur une copie des images (voir Solution 1) :

| Mesure                          | Avant   | Après (copie optimisée) | Évolution |
| ------------------------------- | ------- | ----------------------- | --------- |
| Poids de l'image LCP            | 1,87 Mo | **171 Ko**              | ÷ 11      |
| Poids des 121 images de la page | 736 Mo  | **21,2 Mo**             | ÷ 35      |

Une fois la solution 1 appliquée, il faudra relancer Lighthouse pour mesurer le nouveau score et le LCP réel.

Les hypothèses 1, 3 et 4 sont confirmées. Les solutions 2, 3 et 4 règlent le problème des requêtes SQL et évitent de télécharger toutes les images d'un coup. Le poids des images reste la cause principale de lenteur, et c'est la solution 1 qui la corrigera. Ces gains restent des mesures de laboratoire : pour les confirmer sur de vrais visiteurs, il faudrait suivre les Core Web Vitals dans la Google Search Console pendant environ 28 jours après la mise en production.

### Ce qui pourrait être fait dans le futur

Certaines améliorations ne peuvent pas être faites dans le code, car nous n'avons pas accès au serveur :

1. **Remplacer `php -S` par Apache ou Nginx avec PHP-FPM**, qui peuvent traiter plusieurs requêtes en même temps. Le `Dockerfile` installe déjà Apache mais ne l'utilise pas.
2. **Utiliser un CDN** (Cloudflare, Fastly…) pour distribuer les ressources statiques (images, CSS, JS) depuis des serveurs géographiquement répartis.
3. **Convertir les images en WebP ou AVIF** au moment de l'upload : ces formats sont 25 à 50 % plus légers que le JPEG.
4. **Créer aussi une petite version pour les vignettes** au moment de l'upload,affichées en 56 px de haut, elles utilisent aujourd'hui la même image de 1280 px que l'image principale.
5. **Sortir les 962 Mo d'images d'origine du dépôt Git** et les stocker sur un service de stockage (S3 ou équivalent).
6. **Mettre à jour Symfony** : la version 7.2 n'est plus maintenue depuis juillet 2025.
7. **Mettre en cache le résultat de la requête SQL** et le vider quand le contenu change dans le CMS.
8. **Ajouter un test de performance automatique** (Lighthouse CI) qui échoue si le LCP dépasse 2,5 s, pour éviter qu'une prochaine refonte ne recrée le problème.
