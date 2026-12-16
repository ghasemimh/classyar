// تولید app/views/assets/css/palette.css: پالت Tailwind به‌صورت متغیر CSS با دو مجموعه
//   --{رنگ}-{سایه}   : برای زمینه/حاشیه/حلقه/گرادیان («fill»)
//   --{رنگ}-t{سایه}  : برای متن («ink»)  — در تم تیره سایه‌های متن روشن می‌شوند ولی دکمه‌های توپر سر جایشان می‌مانند.
// n = خنثی (slate/gray/…)، p = رنگ اصلی (پیش‌فرض teal؛ در اجرا از تنظیمات ظاهر جایگزین می‌شود).
const fs = require('fs'), path = require('path');
const colors = require('tailwindcss/colors');
const S = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const rgb = (h) => { h = h.replace('#', ''); return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16)).join(' '); };
const hues = ['rose', 'red', 'amber', 'orange', 'yellow', 'emerald', 'green', 'sky', 'blue', 'indigo', 'violet', 'purple', 'pink', 'cyan', 'fuchsia', 'lime'];
const L = {}, D = {};
function addHue(key, hue) {
  for (const s of S) { L[`--${key}-${s}`] = rgb(colors[hue][s]); L[`--${key}-t${s}`] = rgb(colors[hue][s]); }
  const rev = { 50: 950, 100: 900, 200: 800, 300: 700 };
  for (const s of [50, 100, 200, 300]) D[`--${key}-${s}`] = rgb(colors[hue][rev[s]]);
  const ink = { 900: 100, 800: 200, 700: 300, 600: 400, 500: 400 };
  for (const s of Object.keys(ink)) D[`--${key}-t${s}`] = rgb(colors[hue][ink[s]]);
}
addHue('p', 'teal'); addHue('n', 'slate'); hues.forEach((h) => addHue(h, h));
L['--n-0'] = '255 255 255'; L['--a-400'] = rgb(colors.indigo[400]); L['--a-500'] = rgb(colors.indigo[500]);
Object.assign(D, {
  '--n-0': '24 32 51', '--n-50': '13 19 33', '--n-100': '21 29 47', '--n-200': '40 52 79', '--n-300': '57 72 104',
  '--n-t950': '255 255 255', '--n-t900': '248 250 252', '--n-t800': '241 245 249', '--n-t700': '226 232 240', '--n-t600': '203 213 225',
  '--n-t500': '148 163 184', '--n-t400': '113 128 150', '--n-t300': '84 99 124', '--n-t200': '51 65 85', '--n-t100': '30 41 59', '--n-t50': '21 29 47',
});
const block = (o) => Object.entries(o).map(([k, v]) => `  ${k}: ${v};`).join('\n');
const out = `/* تولیدشده توسط tools/ui/gen-palette.cjs — دستی ویرایش نکنید */\n:root {\n${block(L)}\n}\n[data-theme="dark"] {\n${block(D)}\n}\n`;
fs.writeFileSync(path.join(__dirname, '../../app/views/assets/css/palette.css'), out);
console.log('palette.css', out.length, 'bytes');
