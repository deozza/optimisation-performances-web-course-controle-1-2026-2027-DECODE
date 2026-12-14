# Rapport d'analyse et d'optimisation des performances

## 1. Introduction — Pourquoi optimiser les performances ?

Une application web lente frustre puis repousse les utilisateurs, ce qui réduit directement les revenus. Plus le **LCP** se dégrade, plus le taux de rebond augmente (étude **Renault**), tandis qu'améliorer le **LCP de 31 %** génère **+8 % de ventes** et **+15 % de leads** (étude **Vodafone**). Au-delà de l'expérience utilisateur et du chiffre d'affaires, optimiser les performances réduit aussi la consommation de ressources (CPU, RAM, électricité, budget).

---

## 2. Hypothèses — Ce qui ralentit et pénalise `/carousel`

L'audit du code, de la base de données et des assets, de ma part, a mis en évidence 4 soucis :

1. **Backend & Base de données** :
   - `CarouselController::index()` exécute des requêtes Doctrine dans deux boucles `foreach` imbriquées (`findAll()`, puis `find()` sur `modeles`, `findBy()` sur `modeles_files`, puis `find()` sur `directus_files`).
   - Les requêtes récupèrent toutes les colonnes (`SELECT *`), interrogent inutilement la table `modeles` (aucune donnée affichée) et parcourent `modeles_files` en `Seq Scan` faute d'index sur les clés étrangères.
   - Aucun en-tête de cache HTTP (`Cache-Control`) n'est envoyé alors que le contenu est public et peu modifié.
2. **Assets & Images** :
   - La page charge **121 images** simultanément pour **~703 Mo** (`112` JPEG bruts jusqu'à **6000 × 4000 px** et **18,39 Mo l'unité**, affichés en `640 px` ou en miniatures de **56 px** de haut `max-h-14`).
3. **Ordre de chargement & Core Web Vitals** :
   - Toutes les **121 images** sont téléchargées dès l'ouverture (aucun `loading="lazy"`), l'image LCP n'est pas préchargée (`preload` / `fetchpriority="high"`), aucune balise `<img>` ne possède d'attributs `width`/`height` (risque de CLS), et le CSS Tailwind généré (`app.built.css`) n'est pas minifié.
4. **SEO technique & Accessibilité** :
   - En-tête HTTP `X-Robots-Tag: noindex` empêchant l'indexation.
   - Absences de `lang="fr"`, `<meta name="viewport">`, `<meta name="description">`, attributs `alt` (0/121), `robots.txt` et `sitemap.xml`.
   - Balises `<p>` imbriquées dans des `<h2>` (HTML invalide).

---

## 3. Tests et mesures

### Outils utilisés
- **Vivaldi**
- **Chrome DevTools — Network & Google Lighthouse 13.4.1** 
- **Symfony Web Profiler** 
- **PostgreSQL (`psql` / `EXPLAIN ANALYZE`)**

### Métriques initiales (AVANT)

| Catégorie | Métrique | Valeur AVANT | Preuve |
|---|---|---|---|
| **Lighthouse** | Score Performance | **44 / 100** | `docs/screenshots/audit-lighthouse.pdf` |
| **Lighthouse** | Largest Contentful Paint (LCP) | **119,5 s** | `docs/screenshots/audit-lighthouse.pdf` |
| **Lighthouse** | First Contentful Paint (FCP) / Speed Index | **2,2 s** / **5,6 s** | `docs/screenshots/audit-lighthouse.pdf` |
| **Lighthouse** | Total Blocking Time (TBT) / CLS | **1 280 ms** / **0,016** | `docs/screenshots/audit-lighthouse.pdf` |
| **Lighthouse** | Score Accessibility / Best Practices / SEO | **85** / **100** / **36** | `docs/screenshots/audit-lighthouse.pdf` |
| **Backend** | Requêtes SQL (Symfony Profiler) | **164** (`77,92 ms`, 4 statements) | `docs/screenshots/01-before-symfony-profiler-db.png` |
| **Backend** | Temps total Symfony / Twig / RAM | **387 ms** / **103 ms** / **6,0 MiB** | `docs/screenshots/01-before-carousel-page.png` |
| **Réseau** | Requêtes d'images au démarrage | **121 / 121** | `docs/screenshots/Images_chargées.png` |
| **Réseau** | Poids total transféré (images) | **702,75 Mo** (max **18,39 Mo**/img) | `docs/screenshots/Images_chargées.png` |
| **CSS** | `app/var/tailwind/app.built.css` | **12,71 Ko** (non minifié) | Audit Lighthouse (`Minify CSS`) |
| **SEO** | `X-Robots-Tag`, `lang`, `viewport`, `meta desc`, `alt` | **Bloqué / Absents (0/121 `alt`)** | `docs/screenshots/audit-lighthouse.pdf` |

#### Captures de référence (AVANT)

![Page carousel avant optimisation](docs/screenshots/01-before-carousel-page.png)

![Symfony Profiler Doctrine avant optimisation — 164 requêtes](docs/screenshots/01-before-symfony-profiler-db.png)

---

## 4. Solutions implémentées (Avant / Après)



### Étape 1 — Backend, SQL & Cache HTTP

#### Problème AVANT (`app/src/Controller/CarouselController.php`)
```php
public function index(
    GalaxyRepository $galaxyRepository,
    ModelesRepository $modelesRepository,
    ModelesFilesRepository $modelesFilesRepository,
    DirectusFilesRepository $directusFilesRepository
): Response {
    $galaxies = $galaxyRepository->findAll(); // 1 requête
    $carousel = [];

    foreach ($galaxies as $galaxy) {
        $modele = $modelesRepository->find($galaxy->getModele()); // +21 requêtes (inutile)
        $modelesFiles = $modelesFilesRepository->findBy([
            'modeles_id' => $modele->getId(),
        ]); // +21 requêtes (Seq Scan sans index)
        $files = [];

        foreach ($modelesFiles as $modelesFile) {
            $file = $directusFilesRepository->find($modelesFile->getDirectusFilesId()); // +121 requêtes
            $files[] = $file;
        }
        // ...
    }
}
```

#### Solution APRÈS
1. **Une seule requête `INNER JOIN` avec `SELECT` ciblé** + regroupement par tableau associatif (`app/src/Repository/GalaxyRepository.php`) :
```php
public function findCarouselItems(): array
{
    $sql = <<<'SQL'
        SELECT
            g.id AS galaxy_id,
            g.title,
            g.description,
            df.filename_disk,
            df.width,
            df.height
        FROM galaxy g
        INNER JOIN modeles_files mf ON mf.modeles_id = g.modele
        INNER JOIN directus_files df ON df.id = mf.directus_files_id
        WHERE g.status = :status
        ORDER BY g.sort ASC NULLS LAST, g.id ASC, mf.id ASC
    SQL;

    $rows = $this->getEntityManager()
        ->getConnection()
        ->fetchAllAssociative($sql, ['status' => 'published']);

    $carousel = [];
    foreach ($rows as $row) {
        $id = $row['galaxy_id'];
        if (!isset($carousel[$id])) {
            $carousel[$id] = [
                'title' => $row['title'],
                'description' => $row['description'],
                'files' => [],
            ];
        }
        $carousel[$id]['files'][] = [
            'filename_disk' => $row['filename_disk'],
            'width' => $row['width'] !== null && $row['width'] !== '' ? (int) $row['width'] : null,
            'height' => $row['height'] !== null && $row['height'] !== '' ? (int) $row['height'] : null,
        ];
    }

    return array_values($carousel);
}
```

2. **Contrôleur allégé + Cache HTTP public** (`app/src/Controller/CarouselController.php`) :
```php
#[Route('/carousel', name: 'app_carousel')]
#[Cache(public: true, maxage: 3600, smaxage: 3600)]
public function index(GalaxyRepository $galaxyRepository): Response
{
    return $this->render('carousel/index.html.twig', [
        'carousel' => $galaxyRepository->findCarouselItems(),
    ]);
}
```

3. **Migration Doctrine ajoutant les index PostgreSQL** (`app/migrations/Version20261213223000.php`) :
```php
public function up(Schema $schema): void
{
    $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_status_modele ON galaxy (status, modele)');
    $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
    $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
}
```

#### Résultat mesuré (Étape 1)
- **Requêtes SQL** : `164` (`77,92 ms`) → **`1` (`2,77 ms`, `0,801 ms` dans `EXPLAIN ANALYZE`)** → **-99,4 %**.
- **Temps total Symfony** : `387 ms` → **`167 ms`** (**-56,8 %**).
- **En-tête `Cache-Control`** : `max-age=3600, public, s-maxage=3600`.
- **Audit Lighthouse** (`docs/screenshots/2-audit-lighthouse.pdf`) : **Performance `44 → 50`**, **FCP `2,2 s → 1,4 s`**, **Speed Index `5,6 s → 1,4 s`**.

![Symfony Profiler Doctrine après optimisation — 1 requête en 2,77 ms](docs/screenshots/02-after-step2-symfony-profiler-db.png)
![ExplainAnalyze](docs/screenshots/Explain.png)

---

### Étape 2 — Conversion WebP, compression et redimensionnement des images

#### Problème AVANT
- 121 images brutes (jusqu'à 6000 × 4000 px, 18,39 Mo) servies telles quelles via AssetMapper (`702,75 Mo` au total).
```twig
<img src="{{asset('img/' ~ item.files[0].filename_disk)}}" class="w-full h-[640px] object-cover">
...
<img src="{{asset('img/' ~ file.filename_disk)}}" class="object-cover w-full max-h-14">
```

#### Solution APRÈS
1. **Convertisseur en ligne ([Convertio](https://convertio.co/fr/jpeg-webp/))** 
2. **Exposition du nom `.webp`** dans `GalaxyRepository::findCarouselItems()` :
```php
'webp' => pathinfo($row['filename_disk'], PATHINFO_FILENAME) . '.webp',
```
3. **Utilisation des variantes adaptées** dans `app/templates/carousel/index.html.twig` :
```twig
<img src="{{asset('img/carousel/hero/' ~ item.files[0].webp)}}" class="w-full h-[640px] object-cover">
...
<img src="{{asset('img/carousel/thumb/' ~ file.webp)}}" class="object-cover w-full max-h-14">
```

#### Résultat mesuré (Étape 2)
- **Poids total des 121 images** : `702,75 Mo` → **`1,53 Mo`** (**-99,78 %**, soit **459× plus léger**).
- **Plus grosse image** : `18,39 Mo` → **`142,8 Ko`** (**132× plus légère**).
- **Temps Twig** : `103 ms` → **`13 ms`** (AssetMapper n'a plus à calculer les empreintes de 703 Mo de fichiers), temps total Symfony à **`114 ms`** et RAM à **`2,0 MiB`**.

![Page carousel après conversion WebP](docs/screenshots/03-after-step3-images-webp.png)

---

### Étape 3 — Ordre de chargement, Core Web Vitals (LCP / CLS) & Minification CSS 

#### Problème AVANT
- 121 images chargées immédiatement (`loading="lazy"` absent).
- Image LCP sans `preload` ni `fetchpriority="high"`.
- Aucune dimension `width`/`height` sur les `<img>` (CLS).
- `app/var/tailwind/app.built.css` non minifié (`12,71 Ko`).

#### Solution APRÈS
1. **Bloc `preload` dans `app/templates/base.html.twig`** (placé avant les feuilles de style) :
```twig
{% block preload %}{% endblock %}
{% block stylesheets %}
    <link rel="stylesheet" href="{{ asset('styles/app.css') }}">
{% endblock %}
```
2. **Preload LCP + `fetchpriority="high"` + `loading="lazy"` + dimensions explicites** (`app/templates/carousel/index.html.twig`) :
```twig
{% block preload %}
    {% if carousel is not empty and carousel[0].files is not empty %}
        <link rel="preload" as="image" type="image/webp" href="{{ asset('img/carousel/hero/' ~ carousel[0].files[0].webp) }}" fetchpriority="high">
    {% endif %}
{% endblock %}
```
```twig
<img src="{{asset('img/carousel/hero/' ~ item.files[0].webp)}}"
     width="960" height="640"
     {% if loop.first %}fetchpriority="high" decoding="sync"{% else %}loading="lazy" decoding="async"{% endif %}
     class="w-full h-[640px] object-cover">

{# Miniatures #}
<img src="{{asset('img/carousel/thumb/' ~ file.webp)}}"
     width="96" height="56" loading="lazy" decoding="async"
     class="object-cover w-full max-h-14">
```
3. **Minification Tailwind CSS** :
```bash
docker compose exec optimization-php bin/console tailwind:build --minify
```

#### Résultat mesuré (Étape 3)
- **Images chargées au démarrage** : `121` → **`19`** (**-84,3 %**, 102 différées au scroll).
- **Poids d'images téléchargé au démarrage** : `702,75 Mo` → **`171,3 Ko`** (**-99,98 %**, soit **4 200× plus léger**).
- **CSS Tailwind** : `12,71 Ko` → **`6,73 Ko`** (**-47 %**).
- **`loadEventEnd` (local)** : `1 628 ms` → **`531 ms`** (**-67,4 %**).

![Page carousel après optimisation chargement et Core Web Vitals](docs/screenshots/04-after-step4-frontend-cwv.png)

---

### Étape 4 — SEO technique & Accessibilité


#### Problème AVANT
- En-tête `X-Robots-Tag: noindex` (bloquant l'indexation).
- `<html>` sans `lang`, absence de `<meta name="viewport">`, pas de `<meta name="description">`, `0/121` attributs `alt`, balises `<p>` imbriquées dans `<h2>`, pas de `robots.txt` / `sitemap.xml`.

#### Solution APRÈS
1. **Autorisation d'indexation** (`app/config/packages/framework.yaml`) :
```yaml
framework:
    secret: '%env(APP_SECRET)%'
    disallow_search_engine_index: false
```
2. **HTML `lang="fr"`, `viewport` et bloc `meta_description`** (`app/templates/base.html.twig`) :
```twig
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{% block title %}Welcome!{% endblock %}</title>
        {% block meta_description %}{% endblock %}
        ...
    </head>
```
3. **Décodage UTF-8 propre pour les attributs `alt`** (`app/src/Repository/GalaxyRepository.php`) :
```php
$cleanText = static fn (string $html): string => trim(
    preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''
);
```
4. **Métadonnées, `alt` et HTML valide** (`app/templates/carousel/index.html.twig`) :
```twig
{% block meta_description %}
    <meta name="description" content="Bienvenue dans la Galaxie Boissières. Ici découvrez nos modèles et réalisations.">
{% endblock %}
```
```twig
<h2 class="text-4xl uppercase">{{ item.title|replace({'<p>': '', '</p>': ''})|raw }}</h2>
...
<img src="{{asset('img/carousel/hero/' ~ item.files[0].webp)}}" alt="{{ item.plain_title }}" ...>
<img src="{{asset('img/carousel/thumb/' ~ file.webp)}}" alt="{{ item.plain_title }} — photo {{ loop.index }}" ...>
```
5. **Fichiers d'indexation** : création de `app/public/robots.txt` (`Allow: /`, `Sitemap: https://guitareboissieres.fr/sitemap.xml`) et `app/public/sitemap.xml` (tous deux servis en `200 OK`).

#### Résultat mesuré (Étape 4)
- **Audit Lighthouse final** ([docs/screenshots/3-audit-lighthouse.pdf](docs/screenshots/3-audit-lighthouse.pdf)) : **SEO `36 → 92`** (+56 pts), **Accessibility `85 → 92`** (+7 pts), **Best Practices `100`**, **Performance `44 → 82`** (+38 pts), **LCP `119,5 s → 2,2 s`**, **FCP `2,2 s → 1,3 s`**, **Speed Index `5,6 s → 1,3 s`**, **TBT `1 280 ms → 640 ms`**.

![Page carousel après optimisations SEO technique et accessibilité](docs/screenshots/05-after-step5-seo.png)

---

## 5. Conclusion — Bilan chiffré & Pistes d'amélioration futures

### Tableau récapitulatif Avant / Après

*Preuves Lighthouse complètes : [AVANT (`audit-lighthouse.pdf`)](docs/screenshots/audit-lighthouse.pdf) · [Intermédiaire (`2-audit-lighthouse.pdf`)](docs/screenshots/2-audit-lighthouse.pdf) · [APRÈS (`3-audit-lighthouse.pdf`)](docs/screenshots/3-audit-lighthouse.pdf).*

| Indicateur | AVANT | APRÈS |
|---|---|---|
| **Lighthouse — Performance** | 44 / 100 | **82 / 100**|
| **Lighthouse — Accessibility** | 85 / 100 | **92 / 100**|
| **Lighthouse — Best Practices** | 100 / 100 | **100 / 100** |
| **Lighthouse — SEO** | 36 / 100 | **92 / 100** |
| **Lighthouse — LCP** | 119,5 s | **2,2 s** |
| **Lighthouse — FCP / Speed Index** | 2,2 s / 5,6 s | **1,3 s / 1,3 s** |
| **Lighthouse — TBT / CLS** | 1 280 ms / 0,016 | **640 ms / 0,02** |
| **Requêtes SQL (Profiler)** | 164 (`77,92 ms`) | **1 (`2,77 ms`)** |
| **Temps total Symfony (TTFB local)** | 387 ms | **114–125 ms** |
| **Temps Twig** | 103 ms | **7–13 ms** |
| **Poids total des 121 images** | 702,75 Mo | **1,53 Mo** |
| **Images chargées au démarrage** | 121 (`702,75 Mo`) | **19 (`171,3 Ko`)** |
| **CSS Tailwind (`app.built.css`)** | 12,71 Ko | **6,73 Ko** |
| **`loadEventEnd` (local)** | 1 628 ms | **531 ms** |
| **En-tête `Cache-Control`** | `no-cache, private` | **`public, max-age=3600`** |
| **Indexation (`X-Robots-Tag`)** | `noindex` (bloqué) | **Autorisée** + `robots.txt` / `sitemap.xml` |
| **Accessibilité & SEO HTML** | 0/121 `alt`, pas de `lang`/`viewport`/`meta desc` | **121/121 `alt`, `lang="fr"`, `viewport`, `meta desc`** |

### Pistes d'amélioration futures (Infrastructure & Évolutions hors périmètre)

1. **CDN (Cloudflare ou Fastly)** : le VPS actuel étant hébergé au Canada, placer un CDN devant le site permet de servir les images WebP et le CSS depuis des nœuds européens au plus proche des visiteurs.
2. **HTTPS avec certificat SSL valide**.
3. **Monitoring continu** : **Google Search Console** pour suivre l'indexation et les clics, et un suivi **Lighthouse CI** à chaque déploiement.
