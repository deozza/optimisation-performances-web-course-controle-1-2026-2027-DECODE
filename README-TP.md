## 1) Intro - pourquoi la performance est importante

Quand une page met du temps à s'afficher, les visiteurs s'en vont. Ici, c'est une boutique de guitares : moins de visiteurs, ça veut dire moins de ventes. Le LCP, c'est le moment où la plus grosse image de l'écran s'affiche. Plus il arrive tard, plus les gens quittent la page

## 2) Hypothèses - ce qui ne va pas dans l'application

J'ai regardé la page /carousel et j'ai vu 4 choses qui peuvent la ralentir :

-**Les photos sont trop lourdes :** La page affiche 21 guitares et 121 photos, et ce sont les fichiers d'origine. Par exemple, une photo fait 3729 × 5612 px et pèse 1,8 Mo, alors qu'elle s'affiche dans un cadre de 640 px de haut. Les petites photos en dessous font environ 56 px de haut, mais elles utilisent le même gros fichier. Au total, les 121 photos pèsent environ 737 Mo, et le navigateur les charge toutes dès l'ouverture, même celles tout en bas qu'on ne voit pas encore

-**La base de données est appelée trop souvent :** Dans CarouselController.php, il y a des requêtes SQL dans des boucles. Une requête récupère les 21 guitares, puis pour chaque guitare, une requête va chercher le modèle, une autre la liste des photos, et encore une requête par photo. À la fin, ça fait 164 requêtes pour 1 seule page. C'est le problème N+1 : 1 requête, puis 1 de plus pour chaque élément. Si le catalogue grandit, le nombre de requêtes grandit aussi 

-**L'appli n'est pas lancée comme un vrai site :** Le README la lance avec php -S, qui est un serveur de test. Il ne traite qu'une demande à la fois, donc les photos attendent les unes derrière les autres. Le .env.dist est en mode dev : Symfony affiche sa barre noire en bas de la page et écrit plein de logs. Les photos passent aussi par PHP au lieu d'être envoyées comme de simples fichiers et le Dockerfile n'active pas OPcache, qui évite de relire le code PHP à chaque visite

-**Le serveur est loin :** Le sujet dit que le site est sur un serveur au Canada, avec 2 processeurs et 2 Go de mémoire. Le site est en français, donc si les clients sont en France, chaque fichier met plus de temps à arriver

## 3) Tests et mesures - ce qui confirme mes hypothèses et les outils utilisés

J'ai utilisé 3 outils :

- l'onglet Réseau de Chrome, pour voir le nombre de fichiers et leur poids
- Lighthouse, dans Chrome
- la barre Symfony en bas de page, pour les requêtes SQL

Ce que j'ai trouvé :

- 121 photos, pour environ 737 Mo
- 164 requêtes SQL, qui prennent 21,5 ms en tout
- les photos restent 1 semaine en cache dans le navigateur, mais la page HTML est recalculée à chaque visite (on est en mode dev) 
- Lighthouse : je l'ai lancé 2 fois, en mode mobile, sur http://127.0.0.1:8888/carousel
  - Le texte s'affiche en 1,3 s (FCP)
  - La plus grosse image a mis 63 s la 1ère fois, puis 10,7 s la 2ème. Le temps change parce que la photo est très lourde et que php -S l'envoie toute seule, donc le chrono n'est pas stable
  - Les 2 temps sont mauvais, car un bon LCP est sous 2,5 s. La note du LCP est donc à 0 les 2 fois, et le score de performance reste à 75
  - Le décalage de la page (CLS) est à 0,022
  - Lighthouse a vu 199 270 Ko téléchargés (environ 195 Mo), et il dit qu'on peut en économiser environ 198 000 Ko en allégeant les photos
  - Ces 2 derniers chiffres sont les mêmes aux 2 lancements

Pour moi, ce qui explique vraiment la lenteur, c'est le poids des photos. Les 164 requêtes, ça fait beaucoup, mais elles ne prennent que 21,5 ms en tout, donc ce n'est pas ça qui fait attendre le visiteur. Pour le serveur au Canada et php -S, je les ai juste lus dans le sujet et dans le README, je ne les ai pas mesurés. Et de toute façon, je ne peux pas changer le serveur du sujet, je n'ai accès qu'au code et à la base

## 4) Solutions - ce que je peux corriger tout de suite

J'ai modifié 2 choses :

-**Le lazy loading :** Dans app/templates/carousel/index.html.twig, j'ai ajouté loading="lazy" sur toutes les photos sauf la 1ère. Le navigateur charge d'abord la photo du haut, et les autres se chargent quand on descend dans la page

-**Un test en mode prod.** J'ai essayé APP_ENV=prod dans app/.env. La barre noire disparaît, et Symfony utilise app/var/cache/prod à la place de app/var/cache/dev. Mais en prod, les photos ne s'affichent plus : leur adresse répond 404, parce que Symfony ne les envoie tout seul qu'en mode dev. J'ai donc remis le mode dev pour que le site reste visible. Le mode prod reste une piste, à condition de préparer les fichiers avant

## 5) Conclusion - nouvelles mesures et pistes pour la suite

-**Ce que j'ai mesuré après la modification :** J'ai rechargé la page dans Chrome sans descendre, avec une fenêtre d'environ 775 × 650. Le navigateur a demandé 13 photos sur 121, pour environ 93 Mo. Avant, les 121 photos étaient demandées dès l'ouverture, pour environ 737 Mo

-**Ce qui ne change pas :** Avec Lighthouse en mobile, le LCP est de 63 s, puis de 10,7 s au 2ème lancement. Le chiffre bouge, mais il reste bien au-dessus de 2,5 s, donc la note du LCP reste à 0. loading="lazy" évite de tout charger d'un coup, mais la 1ère photo est toujours le gros fichier d'origine, et c'est elle qui fait monter le LCP. Si je descends jusqu'en bas, les autres photos se chargent quand même. Comme ce sont toujours les fichiers d'origine, le poids total de la page reste d'environ 737 Mo

-**Le test en prod :** Le HTML passe d'environ 66 Ko à environ 34 Ko, parce que la barre Symfony n'est plus dedans. Mais les photos répondent 404, donc je n'ai pas laissé le site dans ce mode. Et le LCP vient de la 1ère photo, pas de la barre Symfony

## **Pour aller plus loin, je pourrais :**

-**créer des photos plus petites (JPEG compressé ou WebP)** : on pourrait peut être réduire chaque fichier avant de le mettre dans le site comme environ 1000 px de haut pour la grande photo, et environ 200 px pour les miniatures, en JPEG autour de 70 % ou en WebP. Dans le fichier Twig, la grande image et les miniatures pointeraient vers ces copies et non plus vers le fichier d'origine

-**remplacer les 164 requêtes par une seule, avec des jointures** : dans CarouselController.php, les 2 boucles font un find ou un findBy à chaque tour. On pourrait enlever et mettre 1 seule requête SQL qui relie galaxy, modeles, modeles_files et directus_files

-**activer OPcache et mettre un vrai serveur à la place de php -S** : dans le Dockerfile, on pourrait peut être ajouter opcache.enable=1, pour que PHP ne relise pas le code à chaque visite et à la place de php -S, on lancerait Apache, qui peut envoyer plusieurs photos en même temps. Et pour le mode prod, on copie les photos dans public/, pour qu'elles ne passent plus par Symfony et ne répondent plus 404

-**mettre les photos sur un CDN, pour qu'elles viennent de plus près que le Canada** : on pourrait déposer les fichiers chez un hébergeur qui a un point en Europe et dans le Twig on change l'adresse des images pour qu'elle pointe là-bas
