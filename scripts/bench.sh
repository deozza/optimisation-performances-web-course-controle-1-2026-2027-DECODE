#!/usr/bin/env bash
# Runs the same measurements after each change.
# Usage: bash scripts/bench.sh <step-name>
set -euo pipefail

URL=${URL:-http://127.0.0.1:8888/carousel}
OUT=../mesures/${1:?step name is missing}

mkdir -p "$OUT"

for i in 1 2 3 4 5; do
  npx -y lighthouse@13.8.0 "$URL" \
    --throttling-method=devtools --max-wait-for-load=60000 \
    --chrome-flags="--headless=new" --no-enable-error-reporting --quiet \
    --output=json --output=html --output-path="$OUT/mobile-$i"
done

# Median of the 5 Lighthouse runs
jq -rs '
  def median(f): map(f) | sort | .[2];
  "LCP (ms):    \(median(.audits["largest-contentful-paint"].numericValue) | round)",
  "Weight (kB): \(median(.audits["total-byte-weight"].numericValue) / 1000 | round)",
  "Performance: \(median(.categories.performance.score))",
  "SEO:         \(median(.categories.seo.score))"
' "$OUT"/mobile-*.report.json

for visitors in 1 10; do
  docker run --rm --network=host ghcr.io/hatoo/oha:latest --no-tui \
    -n 100 -c "$visitors" "$URL" > "$OUT/load-$visitors.txt"
  echo "Load with $visitors visitor(s):"
  grep -E 'Average|Requests/sec' "$OUT/load-$visitors.txt"
done