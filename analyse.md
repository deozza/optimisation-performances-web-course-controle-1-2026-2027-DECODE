# Web performances analysis

## Intro

## Frontend

### H1 : images trop lourdes et résolutions inadaptées

**Hypothèse** : les images sont envoyées dans leur taille d'origine (photos jusqu'à 6000×4000 px et 19 Mo) alors qu'elles s'affichent en petit.

- **Outils** : DevTools , Lighthouse
- **Métriques** : nombre de requêtes, poids et temps de chargement des images, LCP

**Mesures** :

- 121 requêtes d'images pour 737 Mo transférés. Chargement complet en environ 7s
- Des photos de 6000×4000 px s'affichent en 516×773 px et en 37×56 px.
- Lighthouse estime l'économie possible sur les images à 473 Mo. Le LCP est de 138 s sur mobile.

![Onglet Network avant correction](docs/h1-network-avant.png)

**Solution** :

- **Redimensionner** chaque image à sa taille d'affichage
- **Compresser les images** : convertir en webp avec jpg de backup. Utilisation de ImageMagick
- **Prioriser le chargement des images** : rajouter du lazy loading et prioriser le LCP

**Résultat** :

| Métrique                                | Avant  | Après   |
| --------------------------------------- | ------ | ------- |
| Poids de la page au chargement (mobile) | 737 Mo | 0,89 Mo |
| Requêtes d'images au chargement         | 121    | 36      |
| Poids de toutes les images              | 737 Mo | 2,7 Mo  |
| LCP mobile                              | 138 s  | 2,1 s   |
| LCP desktop                             | 44,9 s | 0,6 s   |
| Score Performance Lighthouse            | 75     | 99      |

### H2 : SEO insuffisant

**Hypothèse** : le score SEO est bas, ce qui expliquerait le manque de visiteurs.

- **Outils** : Lighthouse
- **Métriques** : score SEO, audits en échec

**Mesures** :

- Score SEO de 36/100, puis 45 après l'ajout des `alt`.
- En-tête HTTP `X-Robots-Tag: noindex` : la page demande à ne pas être indexée.
- Pas de `<meta name="description">`, de `<meta name="viewport">`, ni de `lang` sur `<html>`.
- `<title>` générique (« Hello CarouselController! »)
- pas de `robot.txt` et `sitemap.xml`

![Lighthouse SEO avant correction](docs/h2-lighthouse-seo-avant.png)

**Solution** :

- **Compléter le `<head>`** : titre descriptif, meta description, viewport et `lang="fr"`
- **Ajouter `robots.txt` et `sitemap.xml`** pour guider les robots d'indexation
- **Retirer le `noindex`** : passer l'application en production, on est en mode dev ce qui baisse le score SEO

**Résultat** :

| Métrique                 | Avant | Après (dev) | Après (prod simulée) |
| ------------------------ | ----- | ----------- | -------------------- |
| Score SEO                | 36    | 58          | 100                  |
| robots.txt / sitemap.xml | 404   | 200         | 200                  |

## Backend

### H3 : requêtes SQL en boucle

**Hypothèse** : le contrôleur fait une requête SQL par guitare et par image, au lieu de tout récupérer en une fois.

- **Outils** : profiler Symfony
- **Métriques** : nombre de requêtes SQL, temps passé en base, temps d'exécution, mémoire

**Mesures** :

- 164 requêtes SQL pour afficher 21 guitares, mais seulement 4 requêtes différentes répétées en boucle.
- Une requête par modèle inutile : l'id du modèle est déjà connu.
- Chaque image charge toutes les colonnes de l'objet chargé

![Profiler Doctrine avant correction](docs/h3-profiler-avant.png)

**Solution** :

- **Une seule requête avec jointures** en sélectionnant que les colonnes utiles
- **Regrouper les images par guitare en PHP** avec un tableau indexé par l'id de la guitare

**Résultat** :

| Métrique          | Avant | Après |
| ----------------- | ----- | ----- |
| Requêtes SQL      | 164   | 1     |
| Temps SQL         | 21 ms | 1 ms  |
| Temps d'exécution | 74 ms | 43 ms |
| Mémoire           | 6 Mo  | 4 Mo  |

![Profiler Doctrine après correction](docs/h3-profiler-apres.png)

### H4 : aucun cache HTTP

**Hypothèse** : la page est identique pour tous les visiteurs, mais recalculée à chaque visite car sa il n'ya pas de mise en cache.

- **Outils** : curl (en-têtes HTTP), ab (test de charge)
- **Métriques** : en-tête `Cache-Control`, TTFB, requêtes par seconde

**Mesures** :

- En-tête `Cache-Control: no-cache, private` : ni le navigateur ni un CDN ne peuvent garder la page.
- Avec 10 visiteurs simultanés, chaque requête prend 446 ms (22 requêtes/s).

**Solution** :

- **mise en cache pendant 1 h** (`Cache-Control: public, max-age=3600`)
- **Activer le cache HTTP de Symfony en production**

**Résultat** (cache Symfony activé, en local) :

| Métrique                         | Avant  | Après |
| -------------------------------- | ------ | ----- |
| TTFB                             | 40 ms  | 8 ms  |
| Requêtes/s (1 visiteur)          | 22     | 223   |
| Temps par requête (10 visiteurs) | 446 ms | 23 ms |
| Requêtes/s (10 visiteurs)        | 22     | 434   |

### Autres

- on est en mode dev donc la métrique seo n'est pas exacte
- le serveur est au Canada. Si la clientèle est européenne, chaque aller retour réseau prendra plus de temps. L'idéal serait un CDN ou hébergement en Europe
