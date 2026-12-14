# Analyse de performance – page `/carousel` (Guitares Boissières)

 YANISS LAMBEAU 4TH

## 1. Introduction – pourquoi la performance est importante

Le gérant constate un trafic quasi nul depuis la refonte. Or la vitesse est directement liée au chiffre d'affaires d'une boutique en ligne :

- **Conversion / abandon** : au-delà de 3 s de chargement, une part importante des visiteurs mobiles quitte la page ; chaque seconde gagnée augmente le taux de conversion.
- **Référencement (SEO)** : Google utilise les Core Web Vitals (LCP, CLS, INP) comme critères de classement. Une page lente est moins bien classée, donc moins visible : c'est un cercle vicieux qui explique un trafic « quasi inexistant ».
- **Coût et environnement** : chaque Mo transféré coûte de la bande passante (VPS 2 cœurs / 2 Go) et de l'énergie ; un VPS saturé par quelques visiteurs est un risque de panne.
- **Contexte** : le serveur est au **Canada**, la clientèle est probablement en Europe : chaque requête paie ~100 ms de latence, ce qui rend toute page lourde ou « bavarde » encore plus pénalisante.

## 2. Hypothèses – qu'est-ce qui ne va pas ?

Lecture du code (`CarouselController`, `templates/carousel/index.html.twig`), de la base (`var/db.sql`) et du dossier `assets/img` :

| # | Hypothèse | Indice dans le code / les données |
|---|-----------|-----------------------------------|
| H1 | **Images énormes, jamais redimensionnées** : on envoie les photos d'origine (jusqu'à 19 Mo, 6000×4000 px) alors qu'elles sont affichées à ~640 px de haut, et les **miniatures de 56 px de haut sont aussi les originaux**. | `assets/img` = 918 Mo ; `<img src="img/<original>">` partout, y compris `max-h-14` |
| H2 | **Toutes les images (121) sont chargées immédiatement**, y compris les 20 sections situées sous la ligne de flottaison : aucun `loading="lazy"`, aucune priorité pour l'image principale (LCP). | 121 balises `<img>` sans attribut de chargement |
| H3 | **Problème N+1 côté base de données** : une requête par galaxie pour le modèle, une pour ses liaisons, puis **une requête par fichier**. | `foreach` + `find()` / `findBy()` imbriqués → 1 + 21 + 21 + 121 = **164 requêtes** |
| H4 | **Pas de mise en cache HTTP** de la page (identique pour tous les visiteurs) et pas d'index sur les colonnes de jointure. | pas d'en-tête `Cache-Control` ; index seulement sur les clés primaires |
| H5 | Détails : images sans `width`/`height` (risque de CLS), sans `alt` (SEO / accessibilité), `<html>` sans `lang`. | `base.html.twig`, template |
| H6 | Configuration d'exécution probablement non optimisée (APP_ENV=dev par défaut dans `.env.dist`, serveur `php -S` mono-processus, pas de compression ni de cache long sur les assets). Hors du code applicatif : non corrigeable ici, à signaler au gérant. | `.env.dist`, README |

La cause dominante attendue est **H1 + H2** (poids de la page), le N+1 (H3) étant secondaire à petite échelle mais dangereux quand le trafic ou la base grossissent.

## 3. Tests et mesures

### Outils
- **Chrome headless piloté par Playwright** (protocole CDP) : poids transféré, nombre de requêtes, TTFB, DOMContentLoaded, **LCP** (PerformanceObserver), nombre d'images réellement chargées. Cache navigateur désactivé.
- **Throttling réseau** pour simuler un visiteur éloigné du serveur canadien : **latence 100 ms, 10 Mbit/s** descendants.
- **Journal PostgreSQL** (`log_statement = all`) pour compter exactement les requêtes SQL émises par une visite.
- `identify` (ImageMagick) et `du` pour les dimensions et poids des images ; `psql` pour inspecter les données.
- En complément à refaire en conditions réelles : **Lighthouse / PageSpeed Insights**, onglet *Network* des DevTools, Symfony Profiler (onglet Doctrine) et WebPageTest depuis un point de mesure proche du serveur.

### Résultats AVANT correction

| Indicateur | Mesure | Ce que ça confirme |
|---|---|---|
| Requêtes SQL par visite | **164** | H3 |
| Images dans la page | **121**, toutes chargées d'emblée | H2 |
| Poids transféré (cache désactivé) | **737 Mo** | H1 |
| Photo type | 6000×4000 px, 10–19 Mo, affichée à ~550×640 px (visuel) ou ~60×56 px (miniature) | H1 |
| Réseau limité (100 ms / 10 Mbit/s) | après **60 s : 9 images sur 121**, 64,6 Mo reçus, DOMContentLoaded à **15,6 s**, LCP **3,2 s** | H1/H2 |
| Temps théorique pour tout charger à 10 Mbit/s | 737 Mo × 8 / 10 ≈ **10 minutes** | H1 |
| En local, sans limitation | chargement complet en 4,2 s, 737 Mo | le problème est le volume de données, pas le calcul PHP |

Note : au TTFB (~60–120 ms en local) le HTML n'est pas le problème ; le N+1 pèse peu sur 21 galaxies avec une base locale, mais il coûterait cher avec une base distante ou plus de données (chaque aller-retour réseau SQL s'additionne).

## 4. Solutions de programmation (appliquées dans la pull request)

1. **Images optimisées** (H1) – script `app/bin/optimize-images.cjs` (sharp) qui génère, pour chaque photo utilisée, une version WebP **1000 px de large** (visuel principal) et **240 px** (miniature) dans `assets/img/optimized/{main,thumb}/`. Les originaux ne sont plus jamais servis. Poids des 121 images : **737 Mo → 6,1 Mo** (−99 %).
2. **Chargement différé et priorisation** (H2, H5) – `loading="lazy"` + `decoding="async"` sur toutes les images sauf la première (visuel principal du haut de page : `fetchpriority="high"`, c'est le LCP) ; ajout de `width`/`height` (pas de décalage de mise en page) et d'attributs `alt`.
3. **Suppression du N+1** (H3) – `GalaxyRepository::findCarouselItems()` : **2 requêtes** (galaxies, puis tous les fichiers des modèles concernés via un `JOIN` + `IN (...)`) au lieu de 164, sans hydrater ~160 entités Doctrine. Le contrôleur ne dépend plus que d'un repository. L'ordre d'affichage est strictement conservé (vérifié : mêmes 21 titres, descriptions et ordre des 121 images).
4. **Cache HTTP** (H4) – `#[Cache(public: true, maxage: 600, smaxage: 600)]` sur la route : le navigateur ou un proxy/CDN ne rappelle pas PHP pendant 10 minutes.
5. **Index SQL** (H4) – migration `Version20261214090000` : index sur `galaxy.modele`, `modeles_files.modeles_id` et `modeles_files.directus_files_id` (colonnes de jointure sans index).
6. `lang="fr"` sur `<html>`, titre de page explicite.

Non faits volontairement : ajout de la balise `viewport` (la mise en page 2 colonnes n'est pas responsive : l'ajouter dégraderait l'affichage mobile sans refonte CSS).

## 5. Conclusion

### Nouvelles mesures (mêmes outils, mêmes conditions)

| Indicateur | Avant | Après |
|---|---|---|
| Requêtes SQL | 164 | **2** |
| Poids de la page à l'ouverture (images au-dessus de la ligne de flottaison) | > 64 Mo en 60 s, 737 Mo au total | **≈ 0,2 Mo** |
| Poids total après avoir scrollé toute la page (121 images) | 737 Mo | **1,9 Mo** (−99,7 %) |
| LCP, réseau 100 ms / 10 Mbit/s | 3,2 s (et page inachevée après 60 s) | **≈ 0,3 s** |
| DOMContentLoaded, même réseau | 15,6 s | **0,29 s** |
| Chargement complet à 10 Mbit/s | ≈ 10 min | **≈ 1,6 s de transfert** (1,9 Mo) |
| `Cache-Control` | absent | `public, max-age=600, s-maxage=600` |

Le gain vient presque entièrement de la réduction du poids des images et de leur chargement différé ; la correction du N+1 et les index sont un gain de robustesse (la charge SQL ne croît plus avec le nombre de fichiers).

### Pour aller plus loin
- **Serveur / infra** (hors périmètre du code, à demander à l'hébergeur) : passer en `APP_ENV=prod` / `APP_DEBUG=0` avec `composer install --no-dev -o`, `asset-map:compile`, OPcache activé ; remplacer `php -S` (mono-processus) par Apache/Nginx + PHP-FPM ; activer **compression Brotli/gzip**, **HTTP/2 ou 3** et `Cache-Control: immutable, max-age=1 an` pour les assets versionnés.
- **CDN** (Cloudflare, Bunny…) devant le site : les visiteurs européens ne parlent plus au Canada à chaque requête ; il sert aussi les images en cache. Envisager de rapatrier l'hébergement en Europe.
- **Images** : générer les formats à l'upload (Directus ou commande Symfony / LiipImagine) et fournir `srcset`/`sizes` (écrans 1x/2x, mobile), éventuellement AVIF ; ne plus déployer les originaux de 918 Mo sur le serveur web.
- **CSS/HTML** : `tailwind:build --minify` en production ; rendre la mise en page responsive puis ajouter la balise `viewport` (mobile-first) ; paginer ou charger les sections en différé si le catalogue grandit ; échapper les descriptions plutôt que `|raw` (sécurité).
- **Suivi continu** : budget de performance (poids max, LCP < 2,5 s) dans la CI avec Lighthouse CI, supervision réelle (Real User Monitoring / Search Console – Core Web Vitals).
