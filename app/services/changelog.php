<?php
declare(strict_types=1);
defined('CLASSYAR_APP') || die('Error: 404. page not found');

/**
 * خواندن CHANGELOG.md (قالب «## [x.y.z] — تاریخ») و تبدیل امنِ آن به HTML برای نمایش در پنل.
 * خروجی html() همیشه ابتدا escape می‌شود؛ هیچ HTML خامی از CHANGELOG عبور نمی‌کند.
 */
final class Changelog {
    private const HEADING = '/^## \[(\d+\.\d+\.\d+)\](?: — (\d{4}-\d{2}-\d{2}))?[^\n]*$/m';

    /** @return array<int,array{version:string,date:?string,body:string}> به ترتیب فایل (جدیدترین اول) */
    public static function parse(string $md): array {
        $md = str_replace(["\r\n", "\r"], "\n", $md);
        if (!preg_match_all(self::HEADING, $md, $m, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        $out = [];
        $n = count($m[0]);
        for ($i = 0; $i < $n; $i++) {
            $start = $m[0][$i][1] + strlen($m[0][$i][0]);
            $end = $i + 1 < $n ? $m[0][$i + 1][1] : strlen($md);
            $body = substr($md, $start, $end - $start);
            $body = preg_split('/^## /m', $body, 2)[0];           // بخش‌های دیگر مثل «## آرشیو» جزو این نسخه نیستند
            $body = trim(preg_replace('/\n-{3,}\s*$/', '', trim($body)));
            $out[] = ['version' => $m[1][$i][0], 'date' => $m[2][$i][0] !== '' ? $m[2][$i][0] : null, 'body' => $body];
        }
        return $out;
    }

    /** @return array{version:string,date:?string,body:string}|null */
    public static function section(string $md, string $version): ?array {
        foreach (self::parse($md) as $s) {
            if ($s['version'] === $version) {
                return $s;
            }
        }
        return null;
    }

    /** n نسخهٔ آخر. */
    public static function latest(string $md, int $n = 1): array {
        return array_slice(self::parse($md), 0, max(1, $n));
    }

    /**
     * نسخه‌های بعد از $from تا (و شامل) $to؛ جدیدترین اول، حداکثر $max مورد.
     * @return array<int,array{version:string,date:?string,body:string}>
     */
    public static function between(string $md, string $from, ?string $to = null, int $max = 8): array {
        $out = [];
        foreach (self::parse($md) as $s) {
            if (version_compare($s['version'], $from, '>') && ($to === null || version_compare($s['version'], $to, '<='))) {
                $out[] = $s;
            }
        }
        return array_slice($out, 0, max(1, $max));
    }

    /** متن مارک‌دان ← HTML امن (عنوان ###، فهرست، نقل‌قول، پاراگراف، `کد` و **پررنگ**). */
    public static function html(string $body): string {
        $html = '';
        $open = false;
        $close = function () use (&$html, &$open): void {
            if ($open) {
                $html .= '</ul>';
                $open = false;
            }
        };
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $body)) as $line) {
            $line = rtrim($line);
            if (trim($line) === '') {
                $close();
                continue;
            }
            if (preg_match('/^#{3,4}\s+(.*)$/', $line, $m)) {
                $close();
                $html .= '<h4>' . self::inline($m[1]) . '</h4>';
            } elseif (preg_match('/^(\s*)[-*]\s+(.*)$/', $line, $m)) {
                if (!$open) {
                    $html .= '<ul>';
                    $open = true;
                }
                $html .= '<li' . (strlen($m[1]) >= 2 ? ' class="cy-cl-sub"' : '') . '>' . self::inline($m[2]) . '</li>';
            } elseif (preg_match('/^>\s?(.*)$/', $line, $m)) {
                $close();
                $html .= '<blockquote>' . self::inline($m[1]) . '</blockquote>';
            } else {
                $close();
                $html .= '<p>' . self::inline(trim($line)) . '</p>';
            }
        }
        $close();
        return $html;
    }

    private static function inline(string $text): string {
        $t = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $t = preg_replace('/`([^`]+)`/', '<code dir="ltr">$1</code>', $t);
        return (string)preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $t);
    }
}
