# Analyse de performance de la page /carousel

NOM Prénom : MHENNI FEDI, classe : 4A - TL, 14/12/2026

## 1. Introduction : pourquoi la performance est importante

Un site qui met trop de temps à s'afficher, les gens le quittent, et sur téléphone une page trop lourde peut même devenir impossible à utiliser en plus de manger les données du visiteur. Ici, le site est celui d'un fabricant de guitares, et ce qu'il vend, ce sont ses photos : si elles mettent une éternité à apparaître, le client ne voit pas le produit et il s'en va. C'est ce que le mainteneur a remarqué : depuis la réécriture du site, il y a très peu de visiteurs, et ça fait baisser les revenus de sa boutique. Google joue aussi un rôle, parce qu'il note les sites avec des critères appelés Core Web Vitals, dont le LCP (le temps que met le plus gros élément de la page à s'afficher) et le CLS (la page bouge-t-elle pendant le chargement ?) que j'utilise ici, et un site lent est moins bien classé. Ça a aussi un coût, car chaque Mo envoyé utilise de la bande passante et de la puissance serveur, et comme le serveur est un petit VPS (2 CPU, 2 Go de RAM), il tiendra mal s'il gaspille ses ressources à chaque visite. Dans ce projet, je n'ai accès qu'au code et à la base de données, pas au serveur, donc mon but est de trouver ce qui ralentit la page `/carousel`, de le prouver avec des mesures, de corriger ce que je peux dans le code, puis de refaire des mesures pour vérifier que ça a marché.

## 2. Hypothèses : ce qui ne va pas

**H1. Trop de requêtes SQL**
Dans le contrôleur, le code récupère toutes les galeries, puis dans une boucle, pour chaque galerie, il refait des requêtes (le modèle, les liens vers les fichiers), et encore une requête par image. Donc plus il y a de galeries et d'images, plus il y a de requêtes. En ouvrant la page `/carousel` et en regardant l'icône base de données en bas, dans la barre du profiler Symfony, j'ai vu **164 requêtes** pour un seul affichage (4 requêtes différentes seulement, pour 67,12 ms de temps SQL). Ce chiffre vient directement du code du contrôleur :

| Table            | Nombre de requêtes | D'où ça vient dans `CarouselController.php` |
| ---------------- | ------------------ | ------------------------------------------- |
| `galaxy`         | 1                  | `findAll()` (ligne 18)                      |
| `modeles`        | 21                 | `find()` pour chaque galerie (ligne 27)     |
| `modeles_files`  | 21                 | `findBy()` pour chaque galerie (ligne 28)   |
| `directus_files` | 121                | `find()` pour chaque image (ligne 34)       |
| **Total**        | **164**            |                                             |

En gros : 1 requête pour les 21 galeries, puis 2 requêtes par galerie (21 × 2 = 42), puis 1 requête par image (121), donc 1 + 42 + 121 = 164. Alors que tout pourrait se faire en une seule requête avec des jointures.

**H2. Les images sont beaucoup trop lourdes.**
En ouvrant le dossier `app/assets/img`, je vois de grosses photos d'appareil photo, de plusieurs Mo chacune. Et dans le template, la même image d'origine est affichée partout, même pour les petites miniatures qui ne font qu'une soixantaine de pixels de haut. Je pense donc qu'on télécharge de grosses photos pour les afficher toutes petites, et que c'est le plus gros problème de la page.

**H3. Toutes les images se chargent d'un coup.**
Dans le template, aucune image n'a `loading="lazy"`, donc le navigateur doit télécharger les 121 images dès l'arrivée sur la page, même celles qui sont tout en bas et qu'on ne voit pas. Il n'y a pas non plus de plusieurs tailles d'image selon l'écran (`srcset`), pas de format plus léger comme WebP, et pas de `width` / `height` pour que le navigateur réserve la place avant le chargement.

**H4. Aucun cache HTTP.**
Le contrôleur ne dit nulle part au navigateur qu'il peut garder la page. Donc à chaque visite le serveur reconstruit toute la page, alors que le contenu ne change presque jamais.

**H5. Le HTML est incomplet.**
En lisant `base.html.twig` et le template de la page, je vois que les images n'ont pas d'attribut `alt`, qu'il n'y a pas de balise `viewport` (pour le mobile), que la balise `<html>` n'a pas de `lang` et que le titre de la page est « Hello CarouselController! ». Ça ne rend pas la page plus lente, mais c'est mauvais pour l'accessibilité, le référencement et l'affichage sur téléphone.

## 3. Tests et mesures

J'ai utilisé quatre outils : la barre du profiler Symfony (qui compte les requêtes SQL), l'onglet Network des DevTools de Chrome (qui montre le poids de la page, le nombre de requêtes et le temps de réponse du serveur), Lighthouse (qui donne un score et des métriques comme le LCP et le CLS) et le terminal (`du -sh`) pour le poids du dossier d'images.

| Mesure                      | Outil            | Résultat                               |
| --------------------------- | ---------------- | -------------------------------------- |
| Requêtes SQL                | profiler Symfony | 164 (4 différentes), 67,12 ms          |
| Requêtes HTTP               | Network          | 125, dont 121 images                   |
| Poids de la page            | Network          | environ 737 Mo, dont 736,9 Mo d'images |
| Image la plus lourde        | Network          | 19,3 Mo                                |
| Poids du dossier d'images   | `du -sh`         | 918 Mo                                 |
| Temps de réponse du serveur | Network > Timing | environ 281 ms                         |
| Temps de chargement (Load)  | Network          | 14,07 s                                |
| Score Lighthouse            | Lighthouse       | 35 / 100                               |
| LCP                         | Lighthouse       | 60,7 s (le seuil « bon » est 2,5 s)    |
| Total Blocking Time         | Lighthouse       | 2 320 ms                               |
| CLS                         | Lighthouse       | 0                                      |
| En-tête `Cache-Control`     | `curl -I`        | `no-cache, private`                    |
| Images sans `alt`           | console Chrome   | 121 sur 121                            |

En regardant le code source de la page (Ctrl+U), il n'y a ni viewport ni lang, et le titre est « Hello CarouselController! ».

Ces mesures montrent que le plus gros problème est le poids des images : sur 737 Mo, presque tout (736,9 Mo) vient des 121 images, alors que le serveur répond vite (environ 281 ms). C'est pour ça que le LCP est à 60,7 s. Les 164 requêtes SQL confirment aussi un vrai problème, mais moins grave sur ma machine parce que la base est en local. Le CLS est à 0, donc la page ne bouge pas pendant le chargement : ce n'est pas un problème ici.

Les captures d'écran de ces mesures (profiler Symfony, Network, Timing, Lighthouse et en-tête de cache) sont dans le dossier `docs/captures/`.

## 4. Solutions : ce que j'ai corrigé dans le code

Les solutions portent le numéro de l'hypothèse qu'elles corrigent (S5 corrige H5)
**S5. Compléter le HTML (pour H5).**
Dans `base.html.twig`, j'ai ajouté `lang="fr"` sur la balise `<html>`, la balise `viewport` pour le mobile et une meta description. Dans le template du carousel, j'ai remplacé le titre « Hello CarouselController! » par un vrai titre qui décrit la page, ajouté une description, et mis un attribut `alt` sur chaque image, à partir du titre de la galerie (sans les balises HTML qu'il peut contenir).

**Remesure :** la même commande dans la console de Chrome, après avoir scrollé jusqu'en bas de la page, donne maintenant **0 image sans `alt`** (avant : 121). Le code source (Ctrl+U) contient bien `lang`, `viewport` et la meta description, et la page s'affiche exactement comme avant.
Cette correction ne change pas la vitesse de la page, comme je m'y attendais : elle améliore l'accessibilité, le référencement et l'affichage sur téléphone.

**S4. Ajouter du cache HTTP (pour H4).**
Dans le contrôleur de la page, j'ai ajouté un attribut `#[Cache]` avec un `maxage` de 300 secondes (le navigateur garde la page 5 minutes), un `smaxage` de 3600 secondes (un cache partagé comme un CDN la garde 1 heure) et `public`. La page est publique et ne contient rien de personnel, donc il n'y a pas de risque à la mettre en cache

**Remesure :** avec la même commande `curl -I`, l'en-tête `Cache-Control` passe de `no-cache, private` à `max-age=300, public, s-maxage=3600`. Ça veut dire que le navigateur peut maintenant réutiliser la page pendant 5 minutes au lieu de la redemander au serveur à chaque visite, et qu'un CDN pourrait la garder 1 heure. La page s'affiche exactement comme avant.

**S3. Ne charger que les images utiles (pour H3).**
Dans le template du carousel, j'ai ajouté `loading="lazy"` et `decoding="async"` sur les images, sauf sur la première grande image, qui est celle du LCP : elle a `fetchpriority="high"` pour que le navigateur la charge en premier. Comme ça, les images qui sont en bas de la page ne se téléchargent que quand on s'en approche.

**Remesure (au chargement de la page, sans scroller) :**

| Mesure                     | Avant   | Après   |
| -------------------------- | ------- | ------- |
| Requêtes HTTP              | 125     | 21      |
| Poids transféré            | 737 Mo  | 97,7 Mo |
| Temps de chargement (Load) | 14,07 s | 385 ms  |

Le nombre de requêtes et le temps de chargement ont beaucoup baissé, parce que le navigateur ne télécharge plus que les images proches de l'écran. Mais il reste 97,7 Mo à charger, parce que les premières images sont toujours les photos d'origine de 10 à 14 Mo : le plus gros gain sur le poids viendra de la correction H2 (images plus petites).

**S2. Alléger les images (pour H2).**
À partir des photos d'origine, j'ai créé deux copies plus légères au format WebP : des « medium » (1600 px de large maximum) pour les grandes images et des « thumb » (200 px de haut) pour les miniatures. Elles sont dans `app/assets/img/medium` et `app/assets/img/thumb`.
Pour comparer : les copies pèsent 20 Mo (medium) et 1,7 Mo (thumb) pour toutes les images, contre 918 Mo pour les originaux.

**Remesure (au chargement de la page, sans scroller) :**

| Mesure                     | Avant (après S3) | Après  |
| -------------------------- | ---------------- | ------ |
| Requêtes HTTP              | 21               | 22     |
| Poids transféré            | 97,7 Mo          | 736 Ko |
| Temps de chargement (Load) | 385 ms           | 324 ms |

Depuis le début, la page est passée de 125 requêtes, 737 Mo et 14,07 s de chargement à 22 requêtes, 736 Ko et 324 ms, donc un poids divisé par environ 1 000. Il reste des améliorations possibles : plusieurs tailles selon l'écran (`srcset`) et des `width` / `height` pour que le navigateur réserve la place avant le chargement.

## 5. Conclusion

| Mesure                               | Avant               | Après                                 |
| ------------------------------------ | ------------------- | ------------------------------------- |
| Requêtes SQL                         | 164                 | 164 (H1 non corrigée)                 |
| Requêtes HTTP (au chargement)        | 125                 | 22                                    |
| Poids transféré                      | 737 Mo              | 736 Ko                                |
| Image la plus lourde chargée         | 19,3 Mo             | environ 166 Ko                        |
| Poids des images servies par la page | 918 Mo (originaux)  | 21,7 Mo (medium 20 Mo + thumb 1,7 Mo) |
| Temps de réponse du serveur          | environ 281 ms      | environ 212 ms                        |
| Temps de chargement (Load)           | 14,07 s             | 324 ms                                |
| En-tête `Cache-Control`              | `no-cache, private` | `max-age=300, public, s-maxage=3600`  |
| Images sans `alt`                    | 121 sur 121         | 0                                     |

J'ai corrigé et mesuré quatre hypothèses : H2 (images plus légères), H3 (chargement différé des images), H4 (cache HTTP) et H5 (HTML complet). Le plus gros gain vient des images, comme je le pensais au départ : la page est passée de 737 Mo à 736 Ko, soit un poids divisé par environ 1 000, et le chargement de 14,07 s à 324 ms.

**Ce que je n'ai pas fait :** je n'ai pas corrigé H1 (les 164 requêtes SQL), faute de temps. Ça se corrigerait en remplaçant les requêtes dans la boucle par une seule requête avec des jointures, dans `GalaxyRepository` (avec le QueryBuilder de Doctrine). Je n'ai pas non plus refait de mesure Lighthouse après les corrections, donc je ne donne pas de nouveau score.

**Améliorations futures :** corriger H1, ajouter `srcset` et `width` / `height` sur les images, adapter la page au mobile .
