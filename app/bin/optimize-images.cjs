#!/usr/bin/env node
/**
 * Génère les versions web des photos de assets/img/ :
 *   assets/img/optimized/main/<nom>.webp   -> 1000 px de large (visuel principal du carousel)
 *   assets/img/optimized/thumb/<nom>.webp  ->  240 px de large (miniatures)
 *
 * Les originaux (jusqu'à 19 Mo, 6000x4000 px) ne sont jamais envoyés au navigateur.
 *
 * Usage (depuis app/) :
 *   npm install --no-save sharp
 *   node bin/optimize-images.cjs [fichier-liste.txt]
 * Sans argument : toutes les images de assets/img/. Avec un fichier : un filename_disk par ligne
 * (ex. : psql ... -At -c "select distinct filename_disk from directus_files" > liste.txt).
 */
const fs = require('fs');
const path = require('path');
const sharp = require('sharp');

const SRC = path.join(__dirname, '..', 'assets', 'img');
const OUT = path.join(SRC, 'optimized');
const SIZES = { main: { width: 1000, quality: 72 }, thumb: { width: 240, quality: 70 } };

(async () => {
  const list = process.argv[2]
    ? fs.readFileSync(process.argv[2], 'utf8').split('\n').map(s => s.trim()).filter(Boolean)
    : fs.readdirSync(SRC).filter(f => fs.statSync(path.join(SRC, f)).isFile());

  for (const kind of Object.keys(SIZES)) fs.mkdirSync(path.join(OUT, kind), { recursive: true });

  let done = 0, before = 0, after = 0;
  for (const file of list) {
    const input = path.join(SRC, file);
    if (!fs.existsSync(input)) { console.warn('absent :', file); continue; }
    const name = path.parse(file).name;
    before += fs.statSync(input).size;
    for (const [kind, { width, quality }] of Object.entries(SIZES)) {
      const target = path.join(OUT, kind, `${name}.webp`);
      await sharp(input).rotate().resize({ width, withoutEnlargement: true }).webp({ quality }).toFile(target);
      after += fs.statSync(target).size;
    }
    if (++done % 20 === 0) console.log(`${done}/${list.length}`);
  }
  console.log(`${done} images : ${(before / 1e6).toFixed(0)} Mo -> ${(after / 1e6).toFixed(1)} Mo`);
})();
