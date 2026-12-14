# Performance analysis of the `/carousel` page

## 1. Introduction

The performance of a website is very important for multiple reasons, the main ones are :
- Speed : A slow page makes visitors leave before they see the products, so the shop loses sales and visibility.
- Accessibility : a page that is hard to use on mobile, or without `alt` texts, is harder to read and can rank lower in search results.
- SEO : without a clear title, a description, `robots.txt` and `sitemap.xml`, search engines understand the page less well. 

Two studies confirm the link between speed and sales :
- Vodafone improved its Largest Contentful Paint (LCP) by 31% and got 8% more sales ([case study](https://web.dev/case-studies/vodafone)).
- Renault studied more than 10 million visits: the faster the LCP, the lower the bounce rate ([case study](https://web.dev/case-studies/renault)).

This application uses Symfony 7, Tailwind CSS and PostgreSQL. Everything runs on one VPS in Canada, with 2 CPU cores and 2 GB of RAM. Only the source code and the database are accessible.

**Objective** : an LCP under 2.5 s on mobile, and a page that search engines can index.

## 2. Hypotheses

| What could be wrong | How to check it |
|---|---|
| The images are too heavy and sent at their original size | Firefox DevTools, Lighthouse |
| All the images load at once, even those at the bottom of the page | Firefox DevTools |
| The controller queries the database inside its loops | Symfony Profiler |
| The PHP built-in server (`php -S`) handles one request at a time | oha |
| The page isn't properly indexed : `noindex` header, generic title, no meta description, no `alt`, no `robots.txt`, no `sitemap.xml` | Lighthouse (SEO) |
| The Tailwind CSS file is too heavy | Firefox DevTools |
| The VPS is too small | oha, with more CPU cores |

## 3. Tests and measurements

**Environment:** [`bench.yml`](bench.yml) makes both containers share 2 CPU cores and 2 GB of RAM, just like the VPS. The same commands run before and after the fixes.

| Tool | Used for |
|---|---|
| Lighthouse 13.8 (mobile, slow 4G, median of 5 runs) | LCP, performance and SEO scores |
| oha 1.17 (100 requests, with 1 then 10 visitors) | Response time, requests per second |
| Symfony Profiler | Number of SQL queries |
| Firefox DevTools | Page weight |

### Results before the fixes

| Metric | Before | What it shows |
|---|---|---|
| LCP | 21.3 s | More than 8 times the 2.5 s objective |
| Page weight | 737 MB for 121 photos | Photos are the main problem |
| SQL queries | 164 | One query per photo and two per guitar |
| Load with 1 visitor | 83 ms, 12 requests/s | Baseline for the next line |
| Load with 10 visitors | 673 ms, 14 requests/s | Requests wait in line |
| Performance score | 65/100 | The score alone hides the 21 s LCP |
| SEO score | 33 to 36/100 | The page is blocked from indexing |
| CSS size | 13 KB | Hypothesis rejected : Tailwind is not a problem |
| PHP Docker image | 858 MB | 229 MB of it is Node.js, which the app does not use |
| Load with 1, 2 or 4 CPU cores | about 15.8 requests/s each time | Hypothesis rejected: more cores do not help `php -S` |

![Symfony toolbar showing 164 SQL queries](assets/perfs.png)

![Firefox network tab showing high latency and high weight on image loading](assets/firefox_network.png)

## 4. Solutions

- **Photos:** convert them to compressed WebP, resize them to their display size, and lazy load those below the first screen.
- **SQL:** replace the queries inside the loops with a join.
- **Server:** run the app in production mode behind Apache instead of `php -S`, with a lighter Docker image.
- **SEO:** real title, meta description, page language, `alt` texts, `robots.txt` and `sitemap.xml`.

| Change | LCP | Performance | SEO | Page weight | SQL queries | Load (10 visitors) |
|---|---|---|---|---|---|---|
| Before | 21.3 s | 65 | 36 | 737 MB | 164 | 14 requests/s |
| WebP and resizing | 3.4 s | 90 | 36 | 4.14 MB | 164 | 15 requests/s |
| Lazy loading | 2.5 s | 96 | 36 | 1.15 MB | 164 | 15 requests/s |
| SQL join | 2.0 s | 99 | 36 | 1.43 MB | 1 | 37 requests/s |
| SEO tags | 2.0 s | 99 | 58 | 1.44 MB | 1 | 36 requests/s |
| Apache in production mode | 1.8 s | 99 | 100 | 1.32 MB | 1 | 153 requests/s |

(Note that the SQL join improves the load not the LCP. The gain comes from the new guitar order, the new first image is lighter)

## 5. Conclusion

### Results after the fixes

| Metric | Before | After |
|---|---|---|
| LCP | 21.3 s | 1.8 s |
| Performance score | 65 | 99 |
| SEO score | 36 | 100 |
| Page weight | 737 MB | 1.3 MB |
| SQL queries | 164 | 1 |
| Load (10 visitors) | 14 requests/s | 153 requests/s |
| PHP Docker image | 858 MB | 542 MB |

The 2.5 s LCP goal is reached.

![Firefox network tab after the image fixes: 17 requests, 728 kB](assets/firefox-network-after-compression-and-lazy.png)

![Symfony toolbar after the SQL fix: 1 query in 1.52 ms](assets/perfs-after-sql-fix.png)

### What did not work

- **More CPU cores:** no gain with `php -S`, which handles one request at a time. With Apache they now help: 127, 145 and 265 requests/s with 1, 2 and 4 cores.

### Future improvements

- Use a CDN, so that visitors far from Canada get the photos from a nearby server.
- Optimize new photos automatically when they are uploaded.
- Upgrade to Symfony 7.4 LTS, because version 7.2 is no longer supported.
- Add a real mobile layout: the page still shows two columns on a phone, so the text is very small.
- Move to a VPS with 4 CPU cores if traffic grows. It is not needed today: the current one already handles about 145 requests/s.
- Not a performance improvement but still useful : add a CI with the bench script to test the performance.
