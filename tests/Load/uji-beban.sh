#!/usr/bin/env bash
#
# Uji beban baca untuk halaman utama HMS. Hanya memakai metode GET, sehingga tidak mengubah
# data. Jalankan hanya pada basis data uji atau salinan data, bukan pada basis data operasional.
# Skrip memakai curl paralel dan python3 untuk menghitung persentil, tanpa dependensi baru.
#
# Pemakaian:
#   HMS_LOAD_EMAIL=... HMS_LOAD_PASSWORD=... bash tests/Load/uji-beban.sh
#
# Variabel opsional: HMS_BASE_URL (default http://127.0.0.1:8001), HMS_LOAD_CONNECTIONS
# (default 50 pengguna bersamaan), dan HMS_LOAD_REQUESTS_PER_USER (default 20 permintaan per
# pengguna untuk setiap halaman).
#
# Server harus berjalan dengan beberapa worker. `php artisan serve` hanya satu proses, sehingga
# hasilnya tidak mewakili beban nyata.  Jalankan dengan `php -S` dari folder public, dengan PHP_CLI_SERVER_WORKERS lebih dari 1.
set -euo pipefail

BASE_URL="${HMS_BASE_URL:-http://127.0.0.1:8001}"
CONNECTIONS="${HMS_LOAD_CONNECTIONS:-50}"
REQUESTS_PER_USER="${HMS_LOAD_REQUESTS_PER_USER:-20}"
TOTAL_REQUESTS=$((CONNECTIONS * REQUESTS_PER_USER))
PAGES=("/dashboard" "/reservasi" "/kalender-reservasi" "/kamar" "/persediaan")

: "${HMS_LOAD_EMAIL:?Isi HMS_LOAD_EMAIL dengan akun uji}"
: "${HMS_LOAD_PASSWORD:?Isi HMS_LOAD_PASSWORD dengan kata sandi akun uji}"

WORK_DIR="$(mktemp -d)"
trap 'rm -rf "$WORK_DIR"' EXIT
JAR="$WORK_DIR/cookies.txt"

echo "Masuk sebagai $HMS_LOAD_EMAIL di $BASE_URL"
TOKEN="$(curl -fsS -c "$JAR" -b "$JAR" "$BASE_URL/login" \
    | grep -oE 'name="_token" value="[^"]+"' | head -1 | sed -E 's/.*value="([^"]+)"/\1/')"
curl -fsS -o /dev/null -c "$JAR" -b "$JAR" \
    --data-urlencode "_token=$TOKEN" \
    --data-urlencode "email=$HMS_LOAD_EMAIL" \
    --data-urlencode "password=$HMS_LOAD_PASSWORD" \
    "$BASE_URL/login"

STATUS="$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE_URL/dashboard")"
if [[ "$STATUS" != "200" ]]; then
    echo "Gagal masuk: /dashboard mengembalikan status $STATUS" >&2
    exit 1
fi

echo "Uji beban: $CONNECTIONS pengguna bersamaan, $TOTAL_REQUESTS permintaan per halaman"
FAILED=0
for PAGE in "${PAGES[@]}"; do
    RESULT="$WORK_DIR/hasil-$(echo "$PAGE" | tr '/' '_').tsv"
    START="$(date +%s.%N)"
    seq "$TOTAL_REQUESTS" \
        | xargs -P "$CONNECTIONS" -I{} curl -s -o /dev/null -b "$JAR" \
            -w '%{http_code} %{time_total}\n' "$BASE_URL$PAGE" > "$RESULT"
    END="$(date +%s.%N)"

    python3 - "$PAGE" "$RESULT" "$START" "$END" <<'PY' || FAILED=1
import sys

page, path, start, end = sys.argv[1], sys.argv[2], float(sys.argv[3]), float(sys.argv[4])
rows = [line.split() for line in open(path, encoding="utf-8") if line.strip()]
codes = [row[0] for row in rows]
times_ms = sorted(float(row[1]) * 1000 for row in rows)


def percentile(p):
    if not times_ms:
        return 0.0
    index = min(len(times_ms) - 1, round(p / 100 * (len(times_ms) - 1)))
    return times_ms[index]


wall = max(end - start, 0.001)
failed = sum(1 for code in codes if not code.startswith("2"))
print(
    f"{page:<22} total={len(rows):>5}  rps={len(rows) / wall:>7.1f}"
    f"  p50={percentile(50):>7.1f} ms  p95={percentile(95):>7.1f} ms"
    f"  p99={percentile(99):>7.1f} ms  bukan-2xx={failed}"
)
sys.exit(1 if failed or len(rows) == 0 else 0)
PY
done

if [[ "$FAILED" -ne 0 ]]; then
    echo "Ada respons bukan 2xx atau permintaan yang tidak terkirim." >&2
    exit 1
fi
echo "Selesai tanpa respons gagal."
