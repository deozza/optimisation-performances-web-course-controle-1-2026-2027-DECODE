import sharp from 'sharp';
import { readdir, mkdir } from 'node:fs/promises';
import path from 'node:path';

const SRC = 'assets/img';
const OUT = 'assets/img/optimized';
const SIZES = { large: 1280, thumb: 200 };

await mkdir(OUT, { recursive: true });
const files = (await readdir(SRC)).filter(f => /\.(jpe?g|png|webp)$/i.test(f));

for (const file of files) {
  const name = path.parse(file).name;
  for (const [suffix, width] of Object.entries(SIZES)) {
    await sharp(path.join(SRC, file))
      .rotate()
      .resize({ width, withoutEnlargement: true })
      .webp({ quality: 75 })
      .toFile(path.join(OUT, `${name}-${suffix}.webp`));
  }
  console.log('OK', file);
}
