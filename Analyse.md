# Audit de performance et de sobriété numérique

**Projet :** Web Performances Optimization — page `/carousel`  
**Auteur :** Baptiste ROY  
**Date :** 14 décembre 2026  
**Version :** 0.3 — Introduction, hypothèses, tests et mesures Lighthouse

## 1. Introduction

### 1.1. Contexte

À la suite de la réécriture de son site web, le responsable d'une boutique constate une diminution importante de sa fréquentation, susceptible d'affecter son chiffre d'affaires. Dans ce contexte, une mission d'audit est réalisée afin d'identifier les défauts de performance de la page `/carousel` et de proposer des corrections techniques adaptées.

L'application repose sur PHP, Symfony 7, Tailwind CSS et PostgreSQL. Elle est hébergée sur un VPS situé au Canada, disposant de deux cœurs CPU et de 2 Go de mémoire vive. L'audit est limité au code source et à la base de données : aucun accès au serveur de production n'est disponible.

### 1.2. Importance des performances web

Les performances web constituent un enjeu technique, économique et environnemental. Une page lente peut dégrader l'expérience utilisateur, favoriser l'abandon de la navigation et réduire les possibilités de conversion. Les performances peuvent également contribuer à la qualité de l'expérience prise en compte par les moteurs de recherche, sans constituer à elles seules une garantie de visibilité.

Sur une infrastructure limitée, les traitements redondants, les requêtes SQL répétées et les ressources trop volumineuses peuvent accroître la sollicitation du processeur, de la mémoire et du réseau. La localisation géographique du serveur peut également augmenter la latence pour les visiteurs éloignés.

Dans une démarche de sobriété numérique, l'objectif consiste à fournir un service équivalent en mobilisant moins de ressources informatiques. Il s'agit notamment de réduire les transferts inutiles, d'adapter les ressources aux besoins d'affichage et de limiter les traitements répétitifs, sans dégrader les fonctionnalités ni la qualité visuelle du catalogue. Ces indicateurs ne constituent toutefois pas une mesure directe de la consommation énergétique ou des émissions de carbone.

### 1.3. Objectifs et méthodologie

L'audit vise à identifier les goulots d'étranglement de la page `/carousel`, à vérifier les hypothèses par des mesures reproductibles, puis à mettre en œuvre les corrections pertinentes et à comparer les résultats avant et après optimisation.

La démarche associe une analyse statique du code source à une analyse dynamique de l'application à l'aide de Symfony Profiler, PostgreSQL, Chrome DevTools et cURL.

Les mesures initiales sont réalisées en environnement local. Elles ne reproduisent pas intégralement les contraintes du VPS et ne permettent pas d'établir à elles seules un lien de causalité entre les défauts techniques constatés et la baisse de fréquentation du site.

## 2. Présentation des hypothèses

Les hypothèses suivantes sont issues de la première inspection du code et des observations réalisées sur l'application. Leur statut reflète les éléments disponibles à ce stade. Les protocoles et résultats détaillés seront présentés dans la partie consacrée aux tests et mesures.

### H01 — Multiplication des requêtes SQL (N+1)

Le contrôleur `CarouselController.php` effectue plusieurs appels aux repositories Doctrine à l'intérieur de boucles imbriquées. Cette organisation entraîne une multiplication des accès à PostgreSQL en fonction du nombre de modèles et de fichiers associés.

Le profilage initial recense 164 requêtes SQL pour quatre structures de requêtes différentes, dont 121 sur la table `directus_files`. Cette architecture est susceptible de limiter la capacité de l'application à supporter une augmentation du trafic ou du catalogue.

**Statut : validée.**

### H02 — Récupération excessive de données

Le contrôleur utilise notamment les méthodes `findAll()`, `find()` et `findBy()`, qui récupèrent des entités complètes. Certaines informations sont potentiellement inutiles pour l'affichage : les entités `Modeles` sont notamment chargées alors que seul leur identifiant est utilisé dans le traitement observé.

Les requêtes sur `directus_files` sélectionnent 26 colonnes par fichier. Cependant, la table `galaxy` ne contient que 21 lignes et le pic mémoire PHP observé est de 6 Mio. L'absence de pagination ne constitue donc pas, en elle-même, une anomalie démontrée.

**Statut : partiellement validée.** La récupération de certaines données inutiles est établie ; son impact sur les performances reste à quantifier.

### H03 — Images non optimisées et chargement excessif

Le template `carousel/index.html.twig` utilise les fichiers originaux pour les images principales et les miniatures, sans chargement différé natif ni adaptation de la résolution dans les balises étudiées.

Les mesures réseau recensent 121 requêtes d'images représentant 736,864 Mo sur un total de 736,983 Mo transférés, soit environ 99,984 % du volume total. Certaines photographies de 6 000 × 4 000 pixels sont affichées dans des miniatures de seulement 84 × 56 pixels CSS. Aucun des 121 éléments images recensés ne possède l'attribut `loading="lazy"`.

Cette stratégie entraîne des transferts disproportionnés et peut accroître les coûts de décodage et de mémoire côté navigateur. Elle constitue le principal axe d'optimisation identifié.

**Statut : validée. Priorité critique.**

### H04 — Indexation SQL insuffisante

Les requêtes effectuées sur les tables associatives utilisent notamment la colonne `modeles_id` comme critère de recherche. Une indexation inadaptée pourrait entraîner des parcours de tables coûteux lorsque le volume de données augmente.

La présence d'un index sur la clé primaire de `galaxy` est vérifiée. En revanche, les index des tables concernées et leurs plans d'exécution doivent encore être examinés. La faible volumétrie actuelle ne permet pas de conclure à un problème significatif d'indexation.

**Statut : non démontrée.**

### H05 — Absence d'exploitation du cache applicatif

Le contrôleur reconstruit les données du carousel sans mécanisme explicite de cache applicatif. Les chargements observés génèrent chacun 164 requêtes SQL, ce qui indique une absence de réutilisation de leurs résultats sur le périmètre étudié.

Les configurations Symfony et Doctrine mettent néanmoins à disposition des mécanismes de cache. La ressource image testée bénéficie également d'un cache HTTP de sept jours. L'hypothèse concerne donc l'exploitation du cache des données du carousel et non une absence générale de cache.

**Statut : validée sur les chargements locaux observés.** L'intérêt d'un cache supplémentaire devra être évalué après optimisation des requêtes.

### H06 — Type MIME incorrect des ressources images

L'inspection des en-têtes HTTP d'une ressource JPEG révèle un type de contenu `text/html; charset=UTF-8` au lieu du type attendu `image/jpeg`. Cette anomalie pourrait être liée au mécanisme de distribution des ressources en développement.

**Statut : validée localement sur la réponse HEAD testée.** La confirmation du contenu de la réponse GET et l'évaluation de son impact sur les performances restent à réaliser.

### H07 — Complexité excessive du DOM

Les boucles imbriquées du template Twig génèrent les éléments du carousel et leurs images dès le rendu initial. Cette structure pourrait augmenter le coût des calculs de styles et des opérations de rendu du navigateur.

L'analyse du DOM recense 565 éléments HTML, dont 136 balises `div`, 121 images et deux boutons. Ces mesures ne suffisent pas à démontrer une complexité excessive ou un ralentissement imputable à la structure HTML.

**Statut : non démontrée.**

### 2.1. Synthèse des hypothèses

| ID | Hypothèse | Statut | Priorité d'investigation ou de correction |
|---|---|---|---|
| H01 | Requêtes SQL N+1 | Validée | Haute |
| H02 | Récupération excessive de données | Partiellement validée | Moyenne |
| H03 | Images non optimisées | Validée | Critique |
| H04 | Indexation SQL insuffisante | Non démontrée | Faible |
| H05 | Cache applicatif non exploité | Validée localement | Moyenne |
| H06 | Type MIME incorrect | Validée localement sur HEAD | Faible |
| H07 | Complexité excessive du DOM | Non démontrée | Faible |

Les investigations orientent prioritairement les corrections vers la gestion des images et la rationalisation des accès à la base de données. Les autres hypothèses feront l'objet de vérifications complémentaires lorsque leur intérêt est justifié par les mesures.

## 3. Tests et mesures

### 3.1. Protocole et outils

Les observations initiales ont été réalisées le 14 décembre 2026 sur `http://127.0.0.1:8888/carousel`, en environnement Docker local, avec Symfony Profiler actif. Le relevé Network est effectué avec le cache navigateur désactivé et sans limitation réseau. Les valeurs proviennent de plusieurs chargements et ne constituent pas une moyenne statistique.

| Outil | Objectif |
|---|---|
| grep | Identifier les motifs suspects dans le code source |
| Symfony Profiler | Compter les requêtes SQL et relever les temps et la mémoire PHP |
| psql | Examiner la volumétrie et les index PostgreSQL |
| Chrome DevTools Network et Console | Mesurer les transferts, les dimensions des images et le DOM |
| du | Examiner l'espace disque occupé par les fichiers |
| cURL | Inspecter les en-têtes HTTP |

### 3.2. H01 — Multiplication des requêtes SQL

**Test statique :** rechercher les appels Doctrine et les boucles.

```bash
grep -RnE 'findAll\(|findBy\(|findOneBy\(|foreach|->find\(' app/src
```

Résultat : `CarouselController.php` appelle `findAll()` à la ligne 18, `find()` et `findBy()` aux lignes 27–28, puis un autre `find()` à la ligne 34 dans une boucle imbriquée.

**Test dynamique :** ouvrir `/carousel`, puis Symfony Profiler > Doctrine > Queries. Relever les métriques et activer « Group similar statements ».

![Synthèse Doctrine : 164 requêtes](captures/01-doctrine-synthese.webp)

*Figure 1 — 164 requêtes SQL, quatre structures différentes et 30,93 ms de temps SQL cumulé.*

![Requêtes Doctrine regroupées](captures/02-doctrine-groupes.webp)

*Figure 2 — Répartition des requêtes par structure.*

| Table | Requêtes | Temps cumulé |
|---|---:|---:|
| galaxy | 1 | 1,43 ms |
| modeles | 21 | 4,30 ms |
| modeles_files | 21 | 3,46 ms |
| directus_files | 121 | 21,74 ms |
| Total | 164 | 30,93 ms |

**Interprétation :** les appels dans les boucles expliquent la multiplication des accès. Les fichiers représentent 73,78 % des requêtes. Le temps SQL local reste modeste, mais le nombre d'opérations augmente avec le catalogue. H01 validée.

### 3.3. H02 — Récupération excessive de données

```bash
grep -RnE 'setMaxResults|setFirstResult|LIMIT|Paginator' app/src
grep -RnE 'findAll\(|SELECT \*|getResult\(|findBy\(' app/src
```

Les limitations trouvées dans les repositories sont commentées. Les requêtes réelles des figures 1 et 2 sélectionnent 15 colonnes de `modeles` et 26 de `directus_files`, alors que le contrôleur utilise uniquement l'identifiant du modèle et que les balises images exploitent `filename_disk`.

**Test de volumétrie PostgreSQL :**

```sql
SELECT COUNT(*) FROM galaxy;
SELECT relname AS table_name,
       pg_size_pretty(pg_total_relation_size(relid)) AS total_size,
       n_live_tup AS estimated_rows
FROM pg_stat_user_tables
ORDER BY pg_total_relation_size(relid) DESC;
```

| Table | Taille totale | Lignes |
|---|---:|---:|
| directus_files | 176 kB | 229 estimées |
| modeles_files | 80 kB | 164 estimées |
| modeles | 72 kB | 28 estimées |
| galaxy | 72 kB | 21 confirmées |

Le pic mémoire PHP relevé dans la barre Symfony de la figure 3 est de 6 Mio. **H02 partiellement validée :** certaines colonnes sont inutiles, mais la nécessité d'une pagination et l'impact mémoire ne sont pas démontrés.

### 3.4. H03 — Images non optimisées et chargement excessif

**Test statique :**

```bash
grep -RnE '<img|srcset|loading=' app/templates
find app/public app/assets -type f -exec du -h {} + | sort -hr | head -20
```

Les lignes 20 et 25 de `carousel/index.html.twig` utilisent directement les fichiers originaux :

```twig
<img src="{{asset('img/' ~ item.files[0].filename_disk)}}" class="w-full h-[640px] object-cover">
<img src="{{asset('img/' ~ file.filename_disk)}}" class="w-full max-h-14 object-cover">
```

Les plus gros fichiers occupent environ 12 à 18 Mio sur le disque.

**Test réseau :** Chrome DevTools > Network, cocher Disable cache, conserver No throttling, recharger et sélectionner Img.

![Mesures réseau des images](captures/03-network-images.webp)

*Figure 3 — 121 requêtes images sur 125, 736,864 Mo d'images transférées et événement Load à 8,99 s.*

| Métrique | Résultat |
|---|---:|
| Volume total transféré | 736,983 Mo |
| Volume images transféré | 736,864 Mo |
| Part des images | 99,984 % |
| Poids moyen par requête image | 6,09 Mo |
| DOMContentLoaded | 598 ms |
| Load | 8,99 s |

**Test des dimensions :** dans Chrome DevTools > Console, après chargement :

```javascript
console.table([...document.images].map(img => ({
    file: img.currentSrc.split('/').pop(),
    naturalWidth: img.naturalWidth,
    naturalHeight: img.naturalHeight,
    displayedWidth: img.clientWidth,
    displayedHeight: img.clientHeight,
    loading: img.loading
})));
```

Extraits du tableau réellement relevé :

| Dimensions intrinsèques | Dimensions affichées (px CSS) | Rapport de surface |
|---|---|---:|
| 6000 × 4000 | 84 × 56 | 5102 |
| 4000 × 6000 | 37 × 56 | 11583 |
| 6000 × 4000 | 578 × 640 | 64,9 |

Ces rapports ne tiennent pas compte de la densité de pixels de l'écran. Le test DOM présenté en figure 4 confirme également zéro image avec `loading="lazy"`.

**Interprétation :** H03 validée. Les images constituent la priorité de correction. Le temps Load ne doit pas être confondu avec le LCP.

### 3.5. H04 — Indexation SQL insuffisante

**Tests effectués :**

```bash
grep -RnE 'ORM\\Index|CREATE INDEX|CREATE UNIQUE INDEX' app/src app/migrations
```

```sql
\d galaxy
```

La recherche dans les migrations relève des index pour `messenger_messages`. La table `galaxy` possède un index B-tree sur sa clé primaire `id`. Ces résultats ne prouvent pas l'absence d'index sur les autres tables.

**Tests complémentaires à effectuer :**

```sql
SELECT tablename, indexname, indexdef
FROM pg_indexes
WHERE schemaname = 'public'
AND tablename IN ('galaxy','modeles','modeles_files','directus_files');

EXPLAIN (ANALYZE, BUFFERS)
SELECT id, modeles_id, directus_files_id
FROM modeles_files
WHERE modeles_id = '10977d37-82b3-405a-8ca8-6f255b28d3c';
```

Insérer ici la future capture du plan d'exécution ou sa sortie texte. Relever le type de scan, les lignes filtrées, les buffers et le temps d'exécution. Un Seq Scan peut être adapté à une petite table. **H04 non démontrée.**

### 3.6. H05 — Cache applicatif non exploité

**Test HTTP réalisé :**

```bash
curl -s -D - -o /dev/null http://127.0.0.1:8888/carousel
```

Extrait du résultat réel :

```http
HTTP/1.1 200 OK
Cache-Control: no-cache, private
Content-Type: text/html; charset=UTF-8
X-Robots-Tag: noindex
```

L'examen de `cache.yaml` et `doctrine.yaml` montre des mécanismes disponibles, notamment des pools de cache Doctrine en production. Leur présence ne signifie pas que les résultats sont automatiquement mis en cache. Les deux chargements observés recensent chacun 164 requêtes SQL (figures 1 et 3), avec respectivement 30,93 et 35,67 ms de temps SQL.

**Interprétation :** absence de réutilisation observable des résultats sur les chargements locaux étudiés. `no-cache, private` implique une revalidation et interdit le stockage partagé, mais n'interdit pas tout cache. L'image testée en H06 dispose déjà d'un cache HTTP de sept jours. H05 validée sur le périmètre observé.

### 3.7. H06 — Type MIME incorrect

**Test HEAD réalisé :**

```bash
curl -I 'http://127.0.0.1:8888/assets/img/822c8b07-fdda-476b-85d2-f059533255ae-Nu0bTE0.JPG'
```

Extrait du résultat réel :

```http
HTTP/1.0 200 OK
Cache-Control: immutable, max-age=604800, public
X-Assets-Dev: 1
Content-type: text/html; charset=UTF-8
```

Le type annoncé ne correspond pas au type attendu `image/jpeg`. La figure 3 montre également `text/html` pour les images listées.

**Test complémentaire à effectuer :**

```bash
URL='http://127.0.0.1:8888/assets/img/822c8b07-fdda-476b-85d2-f059533255ae-Nu0bTE0.JPG'
curl -s -D /tmp/image-headers.txt "$URL" -o /tmp/audit-image.jpg
cat /tmp/image-headers.txt
file /tmp/audit-image.jpg
```

Insérer ici la future sortie GET et `file`. H06 validée sur HEAD en local ; impact sur les performances non démontré.

### 3.8. H07 — Complexité excessive du DOM

**Test réalisé dans Chrome DevTools > Console :**

```javascript
console.table({
    totalElements: document.querySelectorAll('*').length,
    totalImages: document.images.length,
    totalDivs: document.querySelectorAll('div').length,
    totalButtons: document.querySelectorAll('button').length,
    lazyImages: document.querySelectorAll('img[loading="lazy"]').length
});
```

![Inventaire du DOM et des images](captures/04-dom-console.webp)

*Figure 4 — 565 éléments HTML, 136 div, 121 images, deux boutons et aucune image en lazy loading.*

**Interprétation :** H07 non démontrée. Le nombre d'éléments ne suffit pas à établir un coût excessif. Un enregistrement Chrome Performance (recalcul des styles, layout et rendu) serait nécessaire si cette piste est poursuivie. La figure confirme en revanche H03.

### 3.9. Mesures globales complémentaires avant correction

#### Audit Lighthouse — Résultats avant optimisation

L'audit Lighthouse réalisé le 14 décembre 2026 sur `http://127.0.0.1:8888/carousel` fournit un score de performance de **74/100**, classé dans la catégorie « à améliorer » (50–89).

![Figure 5 — Score Lighthouse avant optimisation](captures/05-lighthouse.webp)

*Figure 5 — Synthèse Lighthouse de la page /carousel, en environnement local.*

| Indicateur | Évaluation visible | Valeur détaillée |
|---|---|---|
| Score Performance | À améliorer | 74/100 |
| Largest Contentful Paint (LCP) | Rouge | 138.0 s |
| First Contentful Paint (FCP) | Vert | 1.7 s| 
| Speed Index (SI) | Vert | 2.0 s |
| Total Blocking Time (TBT) | Vert | 0 ms |
| Cumulative Layout Shift (CLS) | Vert | 0.001 |

Le LCP constitue le principal point faible visible : l'affichage du plus grand élément de contenu dans la zone visible est pénalisé. Au regard des 736,864 Mo d'images transférées et de leur surdimensionnement observés précédemment, ce résultat est cohérent avec H03. Il ne suffit toutefois pas à identifier l'élément LCP exact ni à démontrer sa cause précise. Les autres indicateurs apparaissent favorables sur cette exécution. Le score global ne reflète pas directement le poids total de la page : un score de 74 n'exclut donc pas un défaut majeur de sobriété numérique.

La barre Symfony indique également 116 ms de traitement, 6 Mio de mémoire, 36 ms de rendu Twig et 164 requêtes SQL en 41,71 ms pour le chargement affiché. Ces valeurs constituent une observation supplémentaire, distincte des précédents profilages ; elles ne sont pas nécessairement issues de la navigation mesurée par Lighthouse.

**Limites :** la capture ne montre ni les valeurs numériques détaillées des métriques ni le profil de test (mobile ou desktop), ni les paramètres de limitation réseau et CPU. Il faudra conserver le rapport complet, identifier l'élément LCP et reproduire le même protocole après correction. Le score est une mesure de laboratoire locale, pas une mesure des visiteurs réels.

#### Mesures restant à effectuer

Les tests suivants restent à compléter :

- Temps de réponse HTTP : effectuer dix requêtes avec la commande ci-dessous, relever la médiane et conserver les résultats bruts.
- CPU et mémoire : observer `docker stats` pendant les chargements et, si possible, durant un test de charge contrôlé.

```bash
for i in $(seq 1 10); do
  curl -s -o /dev/null -w 'HTTP=%{http_code} TTFB=%{time_starttransfer}s Total=%{time_total}s\n' http://127.0.0.1:8888/carousel
done
```

### 3.10. Tableau de référence avant/après

| Indicateur | Avant | Après |
|---|---:|---:|
| Requêtes SQL | 164 | À mesurer |
| Temps SQL | 30,93 / 35,67 / 41,71 ms | À mesurer |
| Temps Symfony | 159 / 116 ms | À mesurer |
| Pic mémoire PHP | 6 Mio | À mesurer |
| Requêtes HTTP | 125 | À mesurer |
| Requêtes images | 121 | À mesurer |
| Volume transféré | 736,983 Mo | À mesurer |
| Volume images transféré | 736,864 Mo | À mesurer |
| DOMContentLoaded | 598 ms | À mesurer |
| Load | 8,99 s | À mesurer |
| Éléments DOM | 565 | À mesurer |
| Images avec lazy loading | 0 | À mesurer |
| Score Lighthouse Performance | 74/100 | À mesurer |
| LCP | Rouge, 138.0 s| À mesurer |
| FCP, TBT, CLS, Speed Index | Vert| À mesurer |



## 4. Solutions techniques et corrections apportées

À partir des résultats de l'audit initial, plusieurs corrections ont été mises en œuvre afin de réduire les traitements redondants et le volume des ressources utilisées. Les interventions portent principalement sur les accès à PostgreSQL et la gestion des images. Certaines pistes restent à valider ou n'ont pas encore été traitées.

### 4.1. H01 et H02 — Optimisation des requêtes SQL et des données récupérées

Les fichiers `CarouselController.php` et `GalaxyRepository.php` ont été modifiés. Le contrôleur ne sollicite désormais qu'un seul repository et délègue la récupération des données à la méthode `findCarouselData()`.

```php
return $this->render('carousel/index.html.twig', [
    'carousel' => $galaxyRepository->findCarouselData(),
]);
```

Les appels SQL effectués dans les boucles ont été remplacés par une requête unique utilisant Doctrine DBAL et trois jointures `LEFT JOIN`.

```sql
SELECT
    g.id AS galaxy_id,
    g.title,
    g.description,
    df.id AS file_id,
    df.filename_disk
FROM galaxy g
LEFT JOIN modeles m ON g.modele = m.id
LEFT JOIN modeles_files mf ON mf.modeles_id = m.id
LEFT JOIN directus_files df ON mf.directus_files_id = df.id
ORDER BY g.sort ASC NULLS LAST, g.id, mf.id;
```

La requête sélectionne cinq champs nécessaires à la construction du carousel. Les résultats sont récupérés avec `fetchAllAssociative()` puis regroupés par identifiant de Galaxy en PHP. Cette approche évite l'hydratation complète des entités Doctrine et les accès à la base dans les boucles, tout en conservant la structure de données attendue par Twig.

Les jointures externes préservent les entrées Galaxy sans fichier associé. Il reste toutefois à vérifier que le template gère ces entrées et que le nouvel ordre de tri respecte l'ordre métier attendu.

![Symfony Profiler après optimisation SQL](captures/06-doctrine-apres.webp)

*Figure 6 — Une seule requête SQL exécutée en 4,60 ms, le 14 décembre 2026.*

| Indicateur | Avant | Après | Gain observé |
|---|---:|---:|---:|
| Nombre de requêtes SQL | 164 | 1 | -99,39 % |
| Structures SQL différentes | 4 | 1 | -75 % |
| Temps SQL cumulé | 30,93 ms | 4,60 ms | -85,13 % |
| Entités invalides signalées | 0 | 0 | Stable |

Le temps SQL est environ 6,7 fois plus faible sur ces deux profilages. La suppression du N+1 est confirmée et la projection des colonnes utiles est effectivement mise en œuvre. Le gain mémoire reste à mesurer ; les temps SQL sont des observations ponctuelles et non des médianes de benchmarks.

**État : H01 corrigée et vérifiée ; H02 corrigée pour la récupération des colonnes, bénéfice mémoire à mesurer.**

### 4.2. H03 — Optimisation des images et de leur chargement

Un script utilisant ImageMagick a permis de traiter 230 images et de produire trois catégories de ressources WebP : des miniatures, des images mobiles et des images desktop. Les fichiers originaux ont été conservés. Le traitement est réalisé en amont et non lors des requêtes HTTP, afin de ne pas reporter le coût de conversion sur le VPS.

Le template `carousel/index.html.twig` utilise désormais les ressources optimisées. Les images principales sont associées à des variantes mobile et desktop via `srcset` et `sizes`. La première image est chargée en priorité et les autres images bénéficient du chargement différé natif.

```twig
{% set image = item.files[0].filename_disk ~ '.webp' %}
<img
    src="{{ asset('optimized/desktop/' ~ image) }}"
    srcset="{{ asset('optimized/mobile/' ~ image) }} 960w,
            {{ asset('optimized/desktop/' ~ image) }} 1600w"
    sizes="(max-width: 768px) 100vw, 50vw"
    loading="{{ loop.first ? 'eager' : 'lazy' }}"
    fetchpriority="{{ loop.first ? 'high' : 'auto' }}"
    alt="{{ item.title }}"
    class="w-full h-[640px] object-cover"
>
```

Les miniatures disposent de leurs propres fichiers, d'un chargement différé et d'un décodage asynchrone.

```twig
<img
    src="{{ asset('optimized/thumb/' ~ file.filename_disk ~ '.webp') }}"
    loading="lazy"
    decoding="async"
    alt="{{ item.title }} - Vue {{ loop.index }}"
    class="w-full max-h-14 object-cover"
>
```

![Résultat du script ImageMagick](captures/07-optimisation-images.webp)

*Figure 7 — Résultat de la génération des variantes optimisées.*

| Ressources | Espace disque affiché par `du -h` |
|---|---:|
| Originaux | 918 Mio |
| Miniatures | 1,1 Mio |
| Variantes mobiles | 9,7 Mio |
| Variantes desktop | 19 Mio |
| Ensemble des variantes optimisées | 30 Mio |

Le volume du jeu de variantes optimisées est inférieur d'environ **96,73 %** à celui des originaux, soit un facteur de réduction d'environ 30,6. Ces chiffres sont approximatifs car `du -h` arrondit les tailles et mesure l'espace occupé sur disque. Les originaux étant conservés, l'espace disque total du projet n'a pas diminué de ce montant. Il s'agit également d'un inventaire de fichiers, et non du volume réellement transféré au navigateur.

La correction maintient les miniatures et la présentation du catalogue tout en réduisant la taille des ressources et en différant les téléchargements secondaires.

**Points de vigilance :** les descripteurs `960w` et `1600w` doivent correspondre aux largeurs réelles des fichiers, notamment pour les photographies portrait ou les images non agrandies. Il faudra générer les dimensions réelles ou utiliser des sources adaptées via `<picture>`. Il faut aussi vérifier le comportement du template lorsque `item.files` est vide, la qualité visuelle et le chargement effectif des images lors de la navigation.

**État : correction implémentée ; réduction du volume des fichiers confirmée, gain réseau et LCP exact à mesurer.**

### 4.3. H04 — Étude de l'indexation PostgreSQL

Une migration Doctrine a été créée pour ajouter des index. Deux plans d'exécution obtenus avec `EXPLAIN (ANALYZE, BUFFERS)` permettent d'observer le comportement de la requête de jointure avant et après cette intervention.

| Indicateur | Premier plan | Second plan |
|---|---:|---:|
| Temps de planification | 3,819 ms | 3,370 ms |
| Temps d'exécution | 0,989 ms | 0,388 ms |
| Coût estimé du plan principal | 23,32..30,09 | 23,32..30,09 |
| Lignes retournées | 121 | 121 |
| Largeur estimée du résultat | 1 589 octets | 437 octets |
| Blocs consultés en cache pendant l'exécution | 20 | 20 |
| Parcours de tables | Seq Scan | Seq Scan |

Le temps d'exécution observé diminue d'environ 60,77 %. Toutefois, les deux plans utilisent toujours des parcours séquentiels et des jointures par hachage. Aucun parcours d'index n'est visible, et la largeur estimée du résultat diffère entre les deux plans. Les conditions de cache peuvent également varier. Le gain ne peut donc pas être attribué à l'ajout des index.

Compte tenu de la faible volumétrie des tables, les parcours séquentiels restent une stratégie plausible. Pour justifier la conservation de la migration, il faudra comparer exactement la même requête sur les mêmes données, avec et sans index, sur plusieurs répétitions.

**État : migration créée ; utilité de l'indexation non démontrée.**

### 4.4. H05 — Mise en place du cache applicatif

Un cache applicatif a été ajouté afin d'éviter de recalculer les données du carousel lors de visites successives. Le principe consiste à récupérer les données depuis PostgreSQL lorsque le cache est absent ou expiré, puis à réutiliser les résultats mémorisés lors des chargements suivants.

Cette approche peut compléter l'optimisation SQL sans nécessiter de modifier l'infrastructure. Il reste à documenter le code effectivement ajouté, la durée de conservation des données et la stratégie d'invalidation lorsque le catalogue est modifié.

La vérification consiste à vider le cache applicatif concerné, effectuer un premier chargement, puis un second chargement avant expiration. Symfony Profiler permettra de comparer le nombre de requêtes SQL et les temps de réponse.

| Situation | Requêtes SQL du carousel |
|---|---:|
| Version initiale | 164 |
| Version optimisée, requête exécutée | 1 (mesurée) |
| Cache chaud | 0 (objectif à vérifier) |

**État : implémentation déclarée ; efficacité du cache non encore mesurée.**

### 4.5. H06 et H07 — Corrections non réalisées ou non justifiées

La correction du type MIME des ressources statiques (H06) n'est pas documentée à ce stade. Une nouvelle inspection des en-têtes HTTP des images optimisées est nécessaire pour vérifier que le serveur annonce `image/webp`.

La complexité excessive du DOM (H07) n'a pas été démontrée. Il n'est donc pas justifié de restructurer entièrement le frontend uniquement pour réduire le nombre de balises. Les modifications apportées aux images ciblent en priorité le volume des ressources et leur stratégie de chargement.

## 5. Conclusion et validation des corrections

### 5.1. Audit Lighthouse après optimisation

![Score Lighthouse après optimisation](captures/08-lighthouse-apres.webp)

*Figure 8 — Score Lighthouse de performance après les corrections réalisées.*

Le score Lighthouse passe de **74/100 à 91/100**, soit une progression de **17 points**. La page atteint ainsi la catégorie verte de Lighthouse sur cette nouvelle exécution.

Cette amélioration est cohérente avec les corrections SQL et la meilleure gestion des images. Il n'est toutefois pas possible d'isoler la contribution de chaque correction à partir du seul score global. Les valeurs détaillées du LCP, du FCP, du TBT, du CLS et du Speed Index ainsi que le profil de test ne sont pas visibles. La comparabilité des deux audits doit donc être confirmée par des mesures répétées dans des conditions identiques.

### 5.2. Comparatif avant/après

| Indicateur | Avant | Après | Évolution |
|---|---:|---:|---:|
| Requêtes SQL | 164 | 1 | -99,39 % |
| Temps SQL cumulé | 30,93 ms | 4,60 ms | -85,13 % |
| Score Lighthouse | 74/100 | 91/100 | +17 points |
| Volume du jeu d'images sur disque | 918 Mio (originaux) | 30 Mio (variantes) | -96,73 % environ |


Les résultats SQL comparent deux profilages ponctuels. Les mesures sur disque et les mesures réseau sont volontairement distinguées : les 30 Mio de variantes ne correspondent pas au poids d'une visite.

### 5.3. Améliorations futures et vérifications restantes

- Refaire un audit Network avec cache désactivé pour relever le poids réellement transféré et le nombre de requêtes d'images au chargement initial, puis lors de la consultation du catalogue.
- Répéter Lighthouse dans le même mode et conserver les métriques détaillées, notamment le LCP.
- Vérifier les dimensions déclarées dans `srcset`, les images absentes et l'ordre des modèles et photographies.
- Mesurer le cache applicatif à froid et à chaud et vérifier son invalidation.
- Comparer les plans SQL avec et sans index dans des conditions identiques et retirer les index supplémentaires s'ils n'apportent aucun bénéfice démontrable.
- Vérifier les types MIME et envisager la compilation des assets pour la production.
- Mesurer le CPU, la mémoire et les temps de réponse sous charge sur un environnement représentatif des deux cœurs et 2 Go de RAM du VPS.

À plus long terme, une stratégie de chargement des photographies à la demande pourrait réduire davantage les téléchargements inutiles. Les ressources statiques pourraient également être préparées au déploiement afin d'éviter des traitements PHP inutiles.

### 5.4. Conclusion intermédiaire

L'audit a permis d'identifier deux défauts majeurs : la multiplication des accès SQL et l'utilisation de photographies disproportionnées par rapport à leur usage. Les corrections apportées réduisent le nombre de requêtes SQL de 164 à une seule et permettent de produire un ensemble de variantes d'images nettement moins volumineux. Le score Lighthouse observé progresse également de 74 à 91.

Ces premiers résultats montrent qu'il est possible d'améliorer l'efficacité de l'application par des modifications du code et des ressources, sans augmentation des capacités matérielles. Les mesures réseau, mémoire et cache après correction restent nécessaires pour quantifier complètement les gains de sobriété numérique.

Les résultats sont issus d'un environnement local. Ils ne permettent pas de mesurer directement les performances du VPS canadien, les économies d'énergie ou l'évolution de la fréquentation réelle du site. La validation finale devra également vérifier l'absence de régressions fonctionnelles avant la livraison de la Pull Request.


