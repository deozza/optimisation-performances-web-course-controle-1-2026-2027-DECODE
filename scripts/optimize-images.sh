#!/usr/bin/env bash

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

SOURCE="$ROOT/app/assets/img"
OUTPUT="$ROOT/app/assets/optimized"

mkdir -p "$OUTPUT/thumb"
mkdir -p "$OUTPUT/mobile"
mkdir -p "$OUTPUT/desktop"

if ! command -v magick >/dev/null 2>&1; then
    echo "ImageMagick n'est pas installé."
    exit 1
fi

count=0

echo "Début de l'optimisation des images"

while IFS= read -r -d '' image; do

    filename="$(basename "$image")"

    echo "Optimisation : $filename"

    # Miniature
    magick "$image" \
        -auto-orient \
        -resize '192x192>' \
        -strip \
        -quality 75 \
        "$OUTPUT/thumb/$filename.webp"

    # Image mobile
    magick "$image" \
        -auto-orient \
        -resize '960x960>' \
        -strip \
        -quality 80 \
        "$OUTPUT/mobile/$filename.webp"

    # Image desktop
    magick "$image" \
        -auto-orient \
        -resize '1600x1600>' \
        -strip \
        -quality 82 \
        "$OUTPUT/desktop/$filename.webp"

    count=$((count + 1))

done < <(
    find "$SOURCE" -maxdepth 1 -type f \
        \( -iname "*.jpg" \
        -o -iname "*.jpeg" \
        -o -iname "*.png" \
        -o -iname "*.webp" \) \
        -print0
)

echo ""
echo "Optimisation terminée"
echo "Images traitées : $count"

echo ""
echo "Poids des originaux :"
du -sh "$SOURCE"

echo ""
echo "Poids des miniatures :"
du -sh "$OUTPUT/thumb"

echo ""
echo "Poids des images mobiles :"
du -sh "$OUTPUT/mobile"

echo ""
echo "Poids des images desktop :"
du -sh "$OUTPUT/desktop"

echo ""
echo "Poids total des versions optimisées :"
du -sh "$OUTPUT"
