#!/usr/bin/env bash
# Creates resized WebP versions of every photos. Originals are left untouched
set -euo pipefail

SRC=app/assets/img
OUT=$SRC/webp

mkdir -p "$OUT"

for photo in "$SRC"/*.*; do
    name=$(basename "${photo%.*}")
    for width in 360 960 1920; do
        # -auto-orient applies the EXIF rotation before -strip removes the metadata
        magick "$photo" -auto-orient -resize "${width}x>" -strip -quality 75 "$OUT/$name-$width.webp"
    done
done
