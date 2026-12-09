<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
/** مقداردهی اولیهٔ تم (روشن/تیره/خودکار) پیش از رسم صفحه؛ هدر و صفحه‌های مستقل از همین‌جا استفاده می‌کنند. */
?>
<script>
(function() {
    function readCookie(name) {
        const key = `${name}=`;
        const parts = document.cookie ? document.cookie.split(';') : [];
        for (let i = 0; i < parts.length; i += 1) {
            const c = parts[i].trim();
            if (c.startsWith(key)) {
                return decodeURIComponent(c.substring(key.length));
            }
        }
        return '';
    }

    try {
        const cookiePref = readCookie('classyar_theme_mode');
        const storagePref = localStorage.getItem('classyar_theme_mode');
        const pref = (cookiePref || storagePref || 'auto');
        const validPref = ['auto', 'dark', 'light'].includes(pref) ? pref : 'auto';
        const systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        const resolved = validPref === 'auto' ? (systemDark ? 'dark' : 'light') : validPref;
        document.documentElement.setAttribute('data-theme', resolved);
        document.documentElement.setAttribute('data-theme-mode', validPref);
        localStorage.setItem('classyar_theme_mode', validPref);
    } catch (err) {
        document.documentElement.setAttribute('data-theme', 'light');
        document.documentElement.setAttribute('data-theme-mode', 'auto');
    }
})();
</script>
