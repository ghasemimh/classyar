#!/bin/bash
# ساخت CSS: پالت متغیرمحور + Tailwind (فقط کلاس‌های استفاده‌شده). اجرا از ریشهٔ پروژه: bash tools/ui/build.sh
set -e
cd "$(dirname "$0")/../.."
node tools/ui/gen-palette.cjs
npx tailwindcss -c tools/ui/tailwind.config.cjs -i tools/ui/input.css -o app/views/assets/css/tailwind.css --minify
