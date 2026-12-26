#!/usr/bin/env bash
# 試験用。メールを送らずに outputs/mail/ へ1通ずつ書く
d="$(cd "$(dirname "$0")/.." && pwd)/outputs/mail"; mkdir -p "$d"; cat > "$(mktemp "$d/XXXXXXXX.eml")"
