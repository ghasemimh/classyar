// Tailwind با پالت متغیرمحور: رنگ‌ها از CSS variable می‌آیند تا تم تیره و رنگ اصلی بدون تغییر قالب‌ها عوض شوند.
const path = require('path');
const root = path.join(__dirname, '../..');
const S = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
const mk = (key, pre = '') => Object.fromEntries(S.map((s) => [s, `rgb(var(--${key}-${pre}${s}) / <alpha-value>)`]));
const hues = ['rose', 'red', 'amber', 'orange', 'yellow', 'emerald', 'green', 'sky', 'blue', 'indigo', 'violet', 'purple', 'pink', 'cyan', 'fuchsia', 'lime'];
const fill = {}, ink = {};
for (const n of ['slate', 'gray', 'zinc', 'neutral', 'stone']) { fill[n] = mk('n'); ink[n] = mk('n', 't'); }
fill.teal = fill.primary = mk('p'); ink.teal = ink.primary = mk('p', 't');
for (const h of hues) { fill[h] = mk(h); ink[h] = mk(h, 't'); }
fill.surface = ink.surface = 'rgb(var(--n-0) / <alpha-value>)';
module.exports = {
  content: [path.join(root, 'app/views/**/*.php'), path.join(root, 'app/views/assets/js/ui.js'), path.join(root, 'app/controllers/*.php')],
  theme: {
    colors: { transparent: 'transparent', current: 'currentColor', white: '#ffffff', black: '#000000', ...fill },
    textColor: ({ theme }) => ({ ...theme('colors'), ...ink }),
    extend: {
      fontFamily: { sans: ['var(--font)'] },
      borderRadius: { sm: 'calc(var(--r) * .35)', md: 'calc(var(--r) * .5)', lg: 'calc(var(--r) * .65)', xl: 'calc(var(--r) * .85)', '2xl': 'var(--r)', '3xl': 'calc(var(--r) * 1.35)' },
    },
  },
  safelist: [{ pattern: /^(bg|text|border)-(rose|amber|emerald|sky|indigo|violet|teal)-(50|100|200|700|800)$/ }, 'hidden', 'grid', 'flex'],
  plugins: [],
};
