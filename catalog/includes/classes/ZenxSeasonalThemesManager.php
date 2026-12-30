<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/**
 * zenX Seasonal Themes — holiday/season decorations that switch
 * themselves on and off by date. Decorations only: the store layout,
 * colours and content are never changed. A garland strip across the
 * top, corner ornaments and (optionally) gently falling symbols in
 * the theme colours, plus an optional greeting banner.
 *
 * Built-in holidays are computed for any year (Easter by computus,
 * Thanksgiving/Mother's Day/etc. by weekday rules), so the schedule
 * never needs updating. Shops can enable/disable each theme, shift
 * its window earlier/later, edit its banner, force a theme on, add
 * their own custom dated themes, and preview any theme privately
 * with a token link before customers see it.
 *
 * @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE
 */
class ZenxSeasonalThemesManager
{
    public static function e($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    public static function dbPrefix(): string
    {
        return defined('DB_PREFIX') ? DB_PREFIX : '';
    }

    public static function table(): string
    {
        return self::dbPrefix() . 'zenx_seasonal_themes';
    }

    public static function setting(string $key, string $default = ''): string
    {
        return defined($key) ? (string)constant($key) : $default;
    }

    public static function enabled(): bool
    {
        return self::setting('ZENX_SEASONAL_ENABLED', 'true') === 'true';
    }

    public static function timezone(): DateTimeZone
    {
        $tz = trim(self::setting('ZENX_SEASONAL_TIMEZONE', ''));
        try {
            return new DateTimeZone($tz !== '' ? $tz : date_default_timezone_get());
        } catch (Exception $ex) {
            return new DateTimeZone(date_default_timezone_get());
        }
    }

    public static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', self::timezone());
    }

    /**
     * Built-in themes. window = rule name resolved by windowFor().
     * glyphs are plain text symbols (no image files needed).
     */
    public static function builtins(): array
    {
        return [
            'new_year'      => ['name' => "New Year's",        'glyph' => '✦', 'color1' => '#c9a227', 'color2' => '#1d3557', 'banner' => 'Happy New Year!',              'priority' => 90],
            'valentine'     => ['name' => "Valentine's Day",   'glyph' => '♥', 'color1' => '#d6336c', 'color2' => '#ff8fab', 'banner' => "Happy Valentine's Day!",       'priority' => 80],
            'st_patrick'    => ['name' => "St. Patrick's Day", 'glyph' => '☘', 'color1' => '#1e7d32', 'color2' => '#66bb6a', 'banner' => "Happy St. Patrick's Day!",     'priority' => 88],
            'easter'        => ['name' => 'Easter',            'glyph' => '✿', 'color1' => '#7b5ea7', 'color2' => '#f2c6de', 'banner' => 'Happy Easter!',                'priority' => 85],
            'mothers_day'   => ['name' => "Mother's Day",      'glyph' => '❀', 'color1' => '#c2185b', 'color2' => '#f8bbd0', 'banner' => "Happy Mother's Day!",          'priority' => 80],
            'memorial_day'  => ['name' => 'Memorial Day',      'glyph' => '★', 'color1' => '#b22234', 'color2' => '#3c3b6e', 'banner' => 'Memorial Day — thank you to those who served.', 'priority' => 80],
            'fathers_day'   => ['name' => "Father's Day",      'glyph' => '★', 'color1' => '#1565c0', 'color2' => '#90caf9', 'banner' => "Happy Father's Day!",          'priority' => 80],
            'independence'  => ['name' => 'Independence Day',  'glyph' => '★', 'color1' => '#b22234', 'color2' => '#3c3b6e', 'banner' => 'Happy Fourth of July!',        'priority' => 85],
            'back_to_school'=> ['name' => 'Back to School',    'glyph' => '✎', 'color1' => '#ef6c00', 'color2' => '#ffb74d', 'banner' => 'Back to school!',              'priority' => 50],
            'labor_day'     => ['name' => 'Labor Day',         'glyph' => '★', 'color1' => '#37474f', 'color2' => '#90a4ae', 'banner' => 'Happy Labor Day!',             'priority' => 80],
            'halloween'     => ['name' => 'Halloween',         'glyph' => '🎃', 'color1' => '#e65100', 'color2' => '#263238', 'banner' => 'Happy Halloween!',             'priority' => 85],
            'thanksgiving'  => ['name' => 'Thanksgiving',      'glyph' => '🍂', 'color1' => '#a0522d', 'color2' => '#d2691e', 'banner' => 'Happy Thanksgiving!',          'priority' => 85],
            'christmas'     => ['name' => 'Christmas',         'glyph' => '❄', 'color1' => '#b71c1c', 'color2' => '#1b5e20', 'banner' => 'Merry Christmas!',             'priority' => 95],
            'spring'        => ['name' => 'Spring',            'glyph' => '✿', 'color1' => '#558b2f', 'color2' => '#aed581', 'banner' => 'Spring is here!',              'priority' => 10],
            'summer'        => ['name' => 'Summer',            'glyph' => '☀', 'color1' => '#f9a825', 'color2' => '#29b6f6', 'banner' => 'Summer is here!',              'priority' => 10],
            'fall'          => ['name' => 'Fall',              'glyph' => '🍁', 'color1' => '#bf360c', 'color2' => '#ffb300', 'banner' => 'Fall is here!',                'priority' => 10],
            'winter'        => ['name' => 'Winter',            'glyph' => '❄', 'color1' => '#1565c0', 'color2' => '#b3e5fc', 'banner' => 'Winter is here!',              'priority' => 10],
        ];
    }

    private static function d(int $y, int $m, int $day): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $day), self::timezone());
    }

    /** nth weekday of month: $weekday 0=Sun..6=Sat, $n 1..5 (5 = last). */
    private static function nthWeekday(int $y, int $m, int $weekday, int $n): DateTimeImmutable
    {
        if ($n >= 5) {
            $last = self::d($y, $m, 1)->modify('last day of this month');
            $back = ((int)$last->format('w') - $weekday + 7) % 7;
            return $last->modify("-$back days");
        }
        $first = self::d($y, $m, 1);
        $fwd = ($weekday - (int)$first->format('w') + 7) % 7;
        return $first->modify('+' . ($fwd + 7 * ($n - 1)) . ' days');
    }

    /** Easter Sunday by the Anonymous Gregorian computus. */
    public static function easterSunday(int $y): DateTimeImmutable
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100;
        $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        return self::d($y, $month, $day);
    }

    /**
     * Default [start, end] window (inclusive dates) for a built-in
     * theme in a given year, before lead/trail adjustments.
     */
    public static function windowFor(string $key, int $y): ?array
    {
        switch ($key) {
            case 'new_year':       return [self::d($y, 12, 27), self::d($y + 1, 1, 2)];
            case 'valentine':      return [self::d($y, 2, 1),  self::d($y, 2, 14)];
            case 'st_patrick':     return [self::d($y, 3, 10), self::d($y, 3, 17)];
            case 'easter':
                $e = self::easterSunday($y);
                return [$e->modify('-21 days'), $e->modify('+1 day')];
            case 'mothers_day':
                $md = self::nthWeekday($y, 5, 0, 2);
                return [$md->modify('-13 days'), $md];
            case 'memorial_day':
                $md = self::nthWeekday($y, 5, 1, 5);
                return [$md->modify('-3 days'), $md];
            case 'fathers_day':
                $fd = self::nthWeekday($y, 6, 0, 3);
                return [$fd->modify('-13 days'), $fd];
            case 'independence':   return [self::d($y, 6, 24), self::d($y, 7, 4)];
            case 'back_to_school': return [self::d($y, 8, 1),  self::d($y, 9, 5)];
            case 'labor_day':
                $ld = self::nthWeekday($y, 9, 1, 1);
                return [$ld->modify('-3 days'), $ld];
            case 'halloween':      return [self::d($y, 10, 1), self::d($y, 10, 31)];
            case 'thanksgiving':
                $tg = self::nthWeekday($y, 11, 4, 4);
                return [self::d($y, 11, 1), $tg];
            case 'christmas':
                $tg = self::nthWeekday($y, 11, 4, 4);
                return [$tg->modify('+1 day'), self::d($y, 12, 25)];
            case 'spring':         return [self::d($y, 3, 20), self::d($y, 6, 20)];
            case 'summer':         return [self::d($y, 6, 21), self::d($y, 9, 21)];
            case 'fall':           return [self::d($y, 9, 22), self::d($y, 12, 20)];
            case 'winter':         return [self::d($y, 12, 21), self::d($y + 1, 3, 19)];
        }
        return null;
    }

    /** DB override/custom rows, keyed by theme_key. Empty if no table. */
    public static function dbRows(): array
    {
        global $db;
        static $rows = null;
        if ($rows !== null) return $rows;
        $rows = [];
        if (!isset($db) || !is_object($db)) return $rows;
        $check = $db->Execute("SHOW TABLES LIKE '" . self::table() . "'");
        if ($check->EOF) return $rows;
        $rs = $db->Execute("SELECT * FROM " . self::table() . " ORDER BY priority DESC, theme_key");
        while (!$rs->EOF) {
            $rows[(string)$rs->fields['theme_key']] = $rs->fields;
            $rs->MoveNext();
        }
        return $rows;
    }

    /**
     * All themes: built-ins merged with DB overrides, plus customs.
     * Each: key,name,glyph,color1,color2,banner,banner_link,priority,
     * enabled,lead_days,trail_days,is_custom,custom_start,custom_end.
     */
    public static function themes(): array
    {
        $out = [];
        $rows = self::dbRows();
        foreach (self::builtins() as $key => $def) {
            $t = $def + [
                'key' => $key, 'enabled' => 1, 'lead_days' => 0, 'trail_days' => 0,
                'banner_link' => '', 'is_custom' => 0,
                'custom_start' => null, 'custom_end' => null,
            ];
            if (isset($rows[$key])) $t = self::applyRow($t, $rows[$key]);
            $out[$key] = $t;
        }
        foreach ($rows as $key => $row) {
            if (isset($out[$key])) continue;
            $t = [
                'key' => $key, 'name' => (string)$row['name'],
                'glyph' => (string)($row['glyph'] ?: '✦'),
                'color1' => (string)($row['color1'] ?: '#37474f'),
                'color2' => (string)($row['color2'] ?: '#90a4ae'),
                'banner' => (string)$row['banner_text'], 'banner_link' => (string)$row['banner_link'],
                'priority' => (int)$row['priority'], 'enabled' => (int)$row['enabled'],
                'lead_days' => 0, 'trail_days' => 0, 'is_custom' => 1,
                'custom_start' => $row['custom_start'], 'custom_end' => $row['custom_end'],
            ];
            $out[$key] = $t;
        }
        return $out;
    }

    private static function applyRow(array $t, array $row): array
    {
        $t['enabled'] = (int)$row['enabled'];
        $t['lead_days'] = (int)$row['lead_days'];
        $t['trail_days'] = (int)$row['trail_days'];
        if ((string)$row['banner_text'] !== '') $t['banner'] = (string)$row['banner_text'];
        $t['banner_link'] = (string)$row['banner_link'];
        if ((string)$row['color1'] !== '') $t['color1'] = (string)$row['color1'];
        if ((string)$row['color2'] !== '') $t['color2'] = (string)$row['color2'];
        if ((string)$row['glyph'] !== '') $t['glyph'] = (string)$row['glyph'];
        $t['priority'] = (int)$row['priority'];
        return $t;
    }

    /** Adjusted window for a theme in a year (lead/trail applied). */
    public static function themeWindow(array $t, int $y): ?array
    {
        if (!empty($t['is_custom'])) {
            if (empty($t['custom_start']) || empty($t['custom_end'])) return null;
            return [
                new DateTimeImmutable((string)$t['custom_start'], self::timezone()),
                new DateTimeImmutable((string)$t['custom_end'], self::timezone()),
            ];
        }
        $w = self::windowFor((string)$t['key'], $y);
        if ($w === null) return null;
        $lead = (int)($t['lead_days'] ?? 0);
        $trail = (int)($t['trail_days'] ?? 0);
        if ($lead !== 0) $w[0] = $w[0]->modify(($lead > 0 ? '-' : '+') . abs($lead) . ' days');
        if ($trail !== 0) $w[1] = $w[1]->modify(($trail > 0 ? '+' : '-') . abs($trail) . ' days');
        return $w;
    }

    /**
     * The theme decorating the store on a date (default today):
     * highest-priority enabled theme whose window covers the date.
     * Checks this year's and last year's windows (New Year/Winter
     * span the year boundary). Returns theme + window, or null.
     */
    public static function activeTheme(?DateTimeImmutable $date = null): ?array
    {
        $date = $date ?? self::today();
        $best = null;
        foreach (self::themes() as $t) {
            if (empty($t['enabled'])) continue;
            foreach ([(int)$date->format('Y') - 1, (int)$date->format('Y')] as $y) {
                $w = self::themeWindow($t, $y);
                if ($w === null) continue;
                if ($date >= $w[0] && $date <= $w[1]) {
                    if ($best === null || (int)$t['priority'] > (int)$best['priority']) {
                        $best = $t + ['window_start' => $w[0], 'window_end' => $w[1]];
                    }
                }
            }
        }
        return $best;
    }

    /** Next theme to start after a date (for the admin status card). */
    public static function nextTheme(?DateTimeImmutable $date = null): ?array
    {
        $date = $date ?? self::today();
        $best = null;
        foreach (self::themes() as $t) {
            if (empty($t['enabled'])) continue;
            foreach ([(int)$date->format('Y'), (int)$date->format('Y') + 1] as $y) {
                $w = self::themeWindow($t, $y);
                if ($w === null || $w[0] <= $date) continue;
                if ($best === null || $w[0] < $best['window_start']
                    || ($w[0] == $best['window_start'] && (int)$t['priority'] > (int)$best['priority'])) {
                    $best = $t + ['window_start' => $w[0], 'window_end' => $w[1]];
                }
            }
        }
        return $best;
    }

    /** Upcoming schedule rows for the admin: theme windows, next 12 months. */
    public static function schedule(?DateTimeImmutable $from = null): array
    {
        $from = $from ?? self::today();
        $until = $from->modify('+12 months');
        $rows = [];
        foreach (self::themes() as $t) {
            foreach ([(int)$from->format('Y') - 1, (int)$from->format('Y'), (int)$from->format('Y') + 1] as $y) {
                $w = self::themeWindow($t, $y);
                if ($w === null || $w[1] < $from || $w[0] > $until) continue;
                $rows[] = $t + ['window_start' => $w[0], 'window_end' => $w[1]];
            }
        }
        usort($rows, static function ($a, $b) {
            return $a['window_start'] <=> $b['window_start']
                ?: (int)$b['priority'] <=> (int)$a['priority'];
        });
        return $rows;
    }

    // ---- catalog rendering -------------------------------------------

    /** Preview key from a valid token link / session, else null. */
    public static function previewKey(): ?string
    {
        $token = trim(self::setting('ZENX_SEASONAL_PREVIEW_TOKEN', ''));
        if ($token === '') return null;
        if (isset($_GET['zenx_season_preview'])) {
            $want = (string)$_GET['zenx_season_preview'];
            $given = (string)($_GET['zenx_season_token'] ?? '');
            if ($want === 'off') {
                unset($_SESSION['zenx_season_preview']);
                return null;
            }
            if (hash_equals($token, $given)) {
                $_SESSION['zenx_season_preview'] = $want;
            }
        }
        $key = (string)($_SESSION['zenx_season_preview'] ?? '');
        return $key !== '' ? $key : null;
    }

    /** Theme to render now: preview > forced > scheduled. */
    public static function renderTheme(): ?array
    {
        if (!self::enabled()) return null;
        $themes = self::themes();
        $preview = self::previewKey();
        if ($preview !== null && isset($themes[$preview])) {
            return $themes[$preview] + ['is_preview' => 1];
        }
        $force = trim(self::setting('ZENX_SEASONAL_FORCE_THEME', ''));
        if ($force === 'off') return null;
        if ($force !== '' && isset($themes[$force])) return $themes[$force];
        return self::activeTheme();
    }

    private static function skipPage(): bool
    {
        if (self::setting('ZENX_SEASONAL_ON_CHECKOUT', 'false') === 'true') return false;
        $page = (string)($_GET['main_page'] ?? 'index');
        return strpos($page, 'checkout') === 0;
    }

    private static function color(string $c, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', trim($c)) ? trim($c) : $fallback;
    }

    /** <style> for the active theme. Decorations only, no layout. */
    public static function renderHead(): string
    {
        $t = self::renderTheme();
        if ($t === null || self::skipPage()) return '';
        $c1 = self::color((string)$t['color1'], '#37474f');
        $c2 = self::color((string)$t['color2'], '#90a4ae');
        return '<style id="zenx-seasonal-css">'
            . '.zenx-season-garland{position:fixed;top:0;left:0;right:0;height:10px;z-index:9998;pointer-events:none;'
            . 'background:radial-gradient(circle at 6px 5px,' . $c1 . ' 4px,transparent 5px) 0 0/36px 10px repeat-x,'
            . 'radial-gradient(circle at 24px 5px,' . $c2 . ' 4px,transparent 5px) 0 0/36px 10px repeat-x;}'
            . '.zenx-season-corner{position:fixed;top:12px;z-index:9998;pointer-events:none;font-size:26px;line-height:1;'
            . 'color:' . $c1 . ';text-shadow:0 1px 2px rgba(0,0,0,.25);}'
            . '.zenx-season-corner--l{left:10px}.zenx-season-corner--r{right:10px}'
            . '.zenx-season-fall{position:fixed;top:-40px;z-index:9997;pointer-events:none;opacity:.75;'
            . 'animation-name:zenx-season-fall;animation-timing-function:linear;animation-iteration-count:infinite;}'
            . '@keyframes zenx-season-fall{0%{transform:translateY(0) translateX(0) rotate(0deg)}'
            . '50%{transform:translateY(55vh) translateX(18px) rotate(160deg)}'
            . '100%{transform:translateY(110vh) translateX(-12px) rotate(330deg)}}'
            . '.zenx-season-banner{text-align:center;padding:8px 14px;font-weight:600;color:#fff;'
            . 'background:linear-gradient(90deg,' . $c1 . ',' . $c2 . ',' . $c1 . ');}'
            . '.zenx-season-banner a{color:#fff;text-decoration:underline;}'
            . '.zenx-season-preview-bar{position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#263238;color:#fff;'
            . 'text-align:center;padding:8px 12px;font-size:14px;}'
            . '.zenx-season-preview-bar a{color:#ffd54f;font-weight:700;}'
            . '@media (prefers-reduced-motion:reduce){.zenx-season-fall{display:none}}'
            . '</style>' . "\n";
    }

    /** Decoration markup at body start. Fixed/overlay, zero layout. */
    public static function renderBody(): string
    {
        $t = self::renderTheme();
        if ($t === null || self::skipPage()) return '';
        $glyph = self::e($t['glyph']);
        $c1 = self::color((string)$t['color1'], '#37474f');
        $c2 = self::color((string)$t['color2'], '#90a4ae');
        $html = '<div class="zenx-season zenx-season-' . self::e($t['key']) . '" aria-hidden="true">'
            . '<div class="zenx-season-garland"></div>'
            . '<div class="zenx-season-corner zenx-season-corner--l">' . $glyph . '</div>'
            . '<div class="zenx-season-corner zenx-season-corner--r">' . $glyph . '</div>';
        if (self::setting('ZENX_SEASONAL_FALLING', 'true') === 'true') {
            $density = self::setting('ZENX_SEASONAL_DENSITY', 'medium');
            $count = $density === 'light' ? 6 : ($density === 'heavy' ? 22 : 12);
            for ($i = 0; $i < $count; $i++) {
                $left = (int)round(($i + 0.5) * 100 / $count);
                $delay = -($i * 1.7);
                $dur = 11 + ($i % 5) * 2;
                $size = 13 + ($i % 4) * 4;
                $col = $i % 2 === 0 ? $c1 : $c2;
                $html .= '<span class="zenx-season-fall" style="left:' . $left . '%;color:' . $col
                    . ';font-size:' . $size . 'px;animation-delay:' . $delay . 's;animation-duration:' . $dur . 's">'
                    . $glyph . '</span>';
            }
        }
        $html .= '</div>';
        if (self::setting('ZENX_SEASONAL_BANNER', 'false') === 'true' && trim((string)$t['banner']) !== '') {
            $text = self::e($t['banner']);
            if (trim((string)($t['banner_link'] ?? '')) !== '') {
                $text = '<a href="' . self::e($t['banner_link']) . '">' . $text . '</a>';
            }
            $html .= '<div class="zenx-season-banner">' . $text . '</div>';
        }
        if (!empty($t['is_preview'])) {
            $html .= '<div class="zenx-season-preview-bar">Previewing <strong>' . self::e($t['name'])
                . '</strong> decorations — customers do not see this. '
                . '<a href="?zenx_season_preview=off">Exit preview</a></div>';
        }
        return $html . "\n";
    }
}
