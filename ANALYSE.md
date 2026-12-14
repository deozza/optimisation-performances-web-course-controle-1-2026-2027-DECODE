# Analyse des performances de la page `/carousel`

**Auteur :** Iris AYIVODJI

---

## Sommaire

1. [Introduction : pourquoi la performance est importante](#1-introduction--pourquoi-la-performance-est-importante)
2. [Hypothèses](#2-hypothèses)
3. [Tests et mesures](#3-tests-et-mesures)
4. [Solutions mises en place](#4-solutions-mises-en-place)
5. [Conclusion](#5-conclusion)

---

## 1. Introduction : pourquoi la performance est importante

Le responsable de la boutique constate que la page `/carousel` ne reçoit presque plus de visiteurs depuis la refonte du site, et que son chiffre d'affaires baisse. La performance d'une page web a un effet direct sur ces deux points.

- **Les visiteurs partent quand la page est lente.** 
- **Google classe moins bien les pages lentes.** Une page lente est moins visible, donc reçoit moins de trafic.
- **Le contexte d'hébergement aggrave chaque défaut.** Le site tourne sur un seul VPS de 2 cœurs et 2 Go de RAM, situé au Canada, alors que les clients sont en France
- **Coût pour l'utilisateur et l'environnement.** Une page lourde consomme le forfait mobile des visiteurs et de l'énergie 

L'objectif est donc de trouver pourquoi la page est lente, de le prouver par des mesures, de corriger le code, puis de mesurer à nouveau pour confirmer le gain.

---

## 2. Hypothèses

La lecture du code et de la base de données permet de formuler les hypothèses suivantes:

| # | Hypothèse | Où dans le code | Impact attendu |
|---|---|---|---|
| H1 | **Les images sont beaucoup trop lourdes** Ce sont des photos brutes en JPG, souvent entre 10 et 19 Mo chacune, jamais redimensionnées ni compressées. | `app/assets/img/` | Très fort : poids de la page, LCP |
| H2 | **Les miniatures utilisent l'image originale** Une photo de plus de 10 Mo est téléchargée pour être affichée sur 56 pixels de haut (`max-h-14`). | `templates/carousel/index.html.twig` | Très fort |
| H3 | **Aucun chargement différé (lazy loading)** Toutes les images de la page sont téléchargées immédiatement, même celles que le visiteur ne voit pas encore. | `templates/carousel/index.html.twig` | Fort |
| H4 | **Problème de requêtes N+1** Le contrôleur récupère les galaxies, puis fait une requête par modèle, une par liste de fichiers et une par fichier. | `src/Controller/CarouselController.php` | Moyen : temps serveur |
| H5 | **Aucun index sur les colonnes de jointure** (`modeles_files.modeles_id`, `modeles_files.directus_files_id`, `galaxy.modele`). Seules les clés primaires sont indexées. | Base de données | Faible aujourd'hui, fort quand les données grossiront |
| H6 | **Pas de dimensions sur les images** (`width` / `height`). Le navigateur ne peut pas réserver la place, ce qui provoque des décalages de mise en page (CLS). | Templates | Moyen |
| H7 | **Application en mode développement** servie par le serveur PHP intégré, qui ne traite qu'une requête à la fois. | `.env`, commande de lancement | Moyen : temps serveur, SEO |
| H8 | **Aucun cache HTTP** : chaque visite régénère entièrement la page. | Contrôleur | Moyen |
| H9 | **HTML incomplet** : pas d'attribut `lang`, pas de balise `viewport`, pas de meta description, pas de texte alternatif (`alt`) sur les images, pas de `robots.txt`, titre par défaut « Hello CarouselController! ». | Templates, `public/` | SEO et accessibilité |

---

## 3. Tests et mesures

### 3.1 Outils utilisés

| Outil | Ce qu'il mesure | Hypothèses vérifiées |
|---|---|---|
| **Chrome DevTools, onglet Network** (cache désactivé, débit limité à « Fast 4G ») | Nombre de requêtes HTTP, poids transféré, temps de chargement complet | H1, H2, H3 |
| **Lighthouse** (Chrome DevTools) | Scores Performance, Accessibilité, Bonnes pratiques et SEO ; métriques FCP, LCP, TBT, CLS, Speed Index | Toutes |
| **Symfony Profiler** (barre de debug) | Nombre et durée des requêtes SQL, temps de génération de la page, mémoire utilisée | H4, H8 |
| **`EXPLAIN ANALYZE`** (PostgreSQL) | Plan d'exécution d'une requête : lecture complète de la table (Seq Scan) ou utilisation d'un index | H5 |
| **PowerShell** (`Get-ChildItem \| Measure-Object`) | Poids total des images sur le disque | H1 |

Toutes les mesures ont été faites en local, avec le cache du navigateur désactivé et un débit limité à « Fast 4G », pour s'approcher des conditions d'un visiteur sur mobile.

### 3.2 Mesures avant correction

#### Poids et chargement de la page (onglet Network)

![Onglet Network avant correction](captures/avant-network.png)

- **127 requêtes HTTP**
- **737 Mo transférés**
- **DOMContentLoaded : 18,73 s**
- **Chargement complet (Load) : 12,6 minutes**
- Certaines images prennent à elles seules plus de 12 minutes à se télécharger.

Ces chiffres confirment **H1, H2 et H3** : la quasi-totalité du poids vient des images, toutes téléchargées dès l'ouverture de la page.

#### Poids des images sur le disque

![Poids du dossier des images avant correction](captures/avant-poids-images.png)

Le dossier `assets/img` pèse **917,2 Mo** pour 230 images.

#### Lighthouse

![Scores Lighthouse avant correction](captures/avant-lighthouse-scores.png)

| Catégorie | Score |
|---|---|
| Performance | **55** |
| Accessibilité | **63** |
| Bonnes pratiques | 100 |
| SEO | **42** |

Lighthouse signale aussi : *« The page loaded too slowly to finish within the time limit. Results may be incomplete. »* La page est si lente que l'outil abandonne l'analyse avant la fin. 

![Métriques Lighthouse avant correction](captures/avant-lighthouse-metriques.png)

| Métrique | Valeur | Seuil « bon » selon Google |
|---|---|---|
| First Contentful Paint (FCP) | **16,4 s** | moins de 1,8 s |
| Largest Contentful Paint (LCP) | **53,1 s** | moins de 2,5 s |
| Total Blocking Time (TBT) | 0 ms | moins de 200 ms |
| Cumulative Layout Shift (CLS) | 0,016 | moins de 0,1 |
| Speed Index | **19,2 s** | moins de 3,4 s |

Le LCP de 53 secondes est plus de 20 fois au-dessus du seuil recommandé.

![Diagnostics Lighthouse avant correction](captures/avant-lighthouse-diagnostics.png)


![Audit SEO avant correction](captures/avant-lighthouse-seo.png)

Problèmes SEO :
- *Page is blocked from indexing* : en mode debug, Symfony ajoute l'en-tête `X-Robots-Tag: noindex`, qui interdit l'indexation par les moteurs de recherche ;
- *robots.txt is not valid* : le fichier n'existe pas. 
- *Links are not crawlable* : liens de la barre de debug Symfony ;
- *Document does not have a meta description*.

#### Requêtes SQL (Symfony Profiler)

![Barre de debug Symfony avant correction](captures/avant-profiler-barre.png)

![Détail des requêtes SQL avant correction](captures/avant-profiler-sql.png)

- **164 requêtes SQL** pour afficher une seule page, avec seulement **4 requêtes différentes**,
- Temps cumulé des requêtes : **106,39 ms** (146,17 ms lors d'une autre mesure).
- Temps total de génération de la page : environ **3 à 5 s**.
- Mémoire utilisée : **6,0 Mio**.


#### Plan d'exécution PostgreSQL

![EXPLAIN ANALYZE avant ajout des index](captures/avant-explain.png)

```sql
EXPLAIN ANALYZE SELECT * FROM modeles_files WHERE modeles_id = '10977d37-...';
```

Résultat : **Seq Scan on modeles_files**, **157 lignes lues puis rejetées** pour en garder 7. PostgreSQL lit toute la table faute d'index (confirme **H5**).

---

## 4. Solutions mises en place


### 4.1 Conversion des images en WebP redimensionné (H1, H2)

**Problème :** des photos de 10 à 19 Mo.

**Solution :** un script Node.js utilise la bibliothèque `sharp` pour générer, à partir de chaque image originale, deux versions au format WebP :
- `-large.webp` : 1280 px de large, pour l'image principale ;
- `-thumb.webp` : 200 px de large, pour les miniatures.

Le script corrige aussi l'orientation des photos (données EXIF) et n'agrandit jamais une image plus petite que la taille cible.

```js
await sharp(path.join(SRC, file))
  .rotate()                                     
  .resize({ width, withoutEnlargement: true }) 
  .webp({ quality: 75 })
  .toFile(path.join(OUT, `${name}-${suffix}.webp`));
```

**Pourquoi `sharp` plutôt que PHP :** sharp` est la solution la plus simple et la plus rapide

![Exécution du script de conversion](captures/conversion-images.png)

**Résultat :** le dossier des images optimisées pèse **13,2 Mo** au lieu de **917,2 Mo**, soit **98,6 % de moins**.

![Poids des images après conversion](captures/apres-poids-images.png)

### 4.2 Lazy loading, dimensions et priorité de chargement 

Dans `templates/carousel/index.html.twig` :

```twig
<img src="{{ asset('img/optimized/' ~ main ~ '-large.webp') }}"
     width="1280" height="640"
     alt="{{ item.title|striptags }}"
     {% if loop.first %}fetchpriority="high"{% else %}loading="lazy" decoding="async"{% endif %}
     class="w-full h-[640px] object-cover">
```

- **`loading="lazy"`** : les images situées plus bas dans la page ne sont téléchargées que lorsque le visiteur s'en approche.
- **`fetchpriority="high"`** sur la première image : c'est l'élément le plus grand visible au chargement (l'élément LCP), le navigateur le télécharge en priorité.
- **`decoding="async"`** : le décodage de l'image ne bloque pas l'affichage du reste de la page.
- **`width` et `height`** : le navigateur réserve la place de l'image avant son arrivée, la page ne « saute » plus (CLS).
- **`alt`** : texte alternatif pour l'accessibilité et le référencement.
- Les miniatures utilisent la version `-thumb.webp` de 200 px au lieu de l'original.

### 4.3 Suppression du problème N+1 (H4)

**Avant**, le contrôleur faisait des requêtes dans deux boucles imbriquées :

```php
foreach ($galaxies as $galaxy) {
    $modele = $modelesRepository->find($galaxy->getModele());                // 1 requête par galaxie
    $modelesFiles = $modelesFilesRepository->findBy([...]);                  // 1 requête par galaxie
    foreach ($modelesFiles as $modelesFile) {
        $file = $directusFilesRepository->find($modelesFile->getDirectusFilesId()); // 1 requête par fichier
    }
}
```

**Après**, une seule requête avec jointures, dans `GalaxyRepository::findCarousel()` :


![Profiler après correction](captures/apres-profiler-sql.png)

![Détail de la requête unique](captures/apres-doctrine-requete.png)

**Résultat :** **1 requête SQL** au lieu de 164, exécutée en **36,97 ms** au lieu de 106,39 ms (27,51 ms lors d'une mesure suivante). La mémoire utilisée passe de **6,0 Mio à 2,0 Mio**.

### 4.4 Cache HTTP (H8)

Dans le contrôleur :

```php
$response = $this->render('carousel/index.html.twig', [
    'carousel' => $galaxyRepository->findCarousel(),
]);

$response->setPublic();
$response->setMaxAge(3600);
```

La page peut maintenant être conservée une heure par le navigateur.

### 4.5 Index sur les colonnes de jointure (H5)

Migration Doctrine `migrations/Version20261214093222.php` :

```php
public function up(Schema $schema): void
{
    $this->addSql('CREATE INDEX idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
    $this->addSql('CREATE INDEX idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
    $this->addSql('CREATE INDEX idx_galaxy_modele ON galaxy (modele)');
}
```

![EXPLAIN ANALYZE après ajout des index](captures/apres-explain.png)

### 4.6 Compilation et minification de Tailwind 

```bash
php bin/console tailwind:build --minify
```

Le fichier `app.css` ne contient plus les directives `@tailwind` brutes, mais uniquement les classes réellement utilisées dans les templates, minifiées.

### 4.7 Mode production (H7)

Dans `app/.env` :

```
APP_ENV=prod
APP_DEBUG=0
```

Effets :
- la barre de debug et son JavaScript disparaissent ;
- l'en-tête `X-Robots-Tag: noindex` n'est plus envoyé, la page peut être indexée ;
- Symfony utilise ses caches de production (conteneur, routes, templates compilés).


### 4.8 Corrections HTML et SEO (H9)

- `<html lang="fr">` ;
- `<meta name="description">` décrivant la page ;
- vrai titre : « Galaxie Boissières - Guitares » ;
- textes alternatifs sur les images ;
- fichier `public/robots.txt`, servi directement comme fichier statique, sans passer par Symfony :

```
User-agent: *
Allow: /
```

---

## 5. Conclusion

### 5.1 Mesures après correction

![Onglet Network après correction](captures/apres-network.png)

![Scores Lighthouse après correction](captures/apres-lighthouse-scores.png)

![Métriques Lighthouse après correction](captures/apres-lighthouse-metriques.png)

### 5.2 Comparaison avant / après

| Mesure | Avant | Après | Évolution |
|---|---|---|---|
| **Lighthouse Performance** | 55 (analyse incomplète) | **98** | +43 points |
| **Lighthouse Accessibilité** | 63 | **83** | +20 points |
| **Lighthouse Bonnes pratiques** | 100 | 96 | -4 points |
| **Lighthouse SEO** | 42 | **92** | +50 points |
| First Contentful Paint | 16,4 s | **1,4 s** | -91 % |
| **Largest Contentful Paint** | 53,1 s | **1,9 s** | -96 % |
| Speed Index | 19,2 s | **3,4 s** | -82 % |
| Cumulative Layout Shift | 0,016 | **0,012** | -25 % |
| Total Blocking Time | 0 ms | 0 ms | = |
| **Poids transféré** | 737 Mo | **774 Ko** | -99,9 % |
| Requêtes HTTP au chargement | 127 | [à compléter] | |
| DOMContentLoaded | 18,73 s | 8,39 s | -55 % |
| **Chargement complet (Load)** | 12,6 min | **8,40 s** | -98,9 % |
| **Requêtes SQL** | 164 | **1** | -99,4 % |
| Temps SQL cumulé | 106,39 ms | 36,97 ms | -65 % |
| Mémoire PHP | 6,0 Mio | 2,0 Mio | -67 % |
| Poids des images utilisées | 917,2 Mo | 13,2 Mo | -98,6 % |

Toutes les hypothèses sont confirmées. 

### 5.3 Ce qui reste à améliorer

Les mesures « après » montrent aussi les limites des corrections faites dans le code :
- **Bonnes pratiques (96).** identifier et corriger.
- **Accessibilité (83).** Il reste des points à traiter : ordre des titres, contrastes, texte des liens.
- **Mise en page mobile.** Les sections utilisent une disposition en ligne (`flex-row`) , mal adaptée aux petits écrans.

### 5.4 Pistes pour l'avenir

**Côté code :**
- **Images responsives** 
- **Vrai carrousel** qui n'affiche et ne charge qu'une galaxie à la fois ;
- **Mise en cache du résultat de la requête** (cache Symfony ou Redis), puisque le contenu change rarement.

**Côté infrastructure :**
- **CDN** avec des serveurs en Europe pour les images et le CSS
- **Rapprocher le serveur des clients** en hébergeant le VPS en Europe


 