#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-sharyo.zip; tmp=$(mktemp -d); d="$tmp/kurage-sharyo"
mkdir -p "$d/docs"
cp public/ksharyo.php public/ksharyo_seido.php public/ksharyo_print.php public/ksharyo_mcp.php public/ksharyo_config.php.example public/ksharyo-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in ksharyo.php ksharyo_seido.php ksharyo_print.php ksharyo_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/ksharyo_config.php" ] && [ ! -e "$d/ksharyo_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' | grep -q .; then echo "データベースが混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|SY_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-sharyo) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
