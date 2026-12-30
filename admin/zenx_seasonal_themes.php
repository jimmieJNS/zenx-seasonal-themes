<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX Seasonal Themes — admin.
 * Status (active/next theme), 12-month schedule, per-theme on/off,
 * window shift, banner text, private preview links, custom themes,
 * settings. Original code.
 */
require 'includes/application_top.php';
require_once dirname(__DIR__) . '/catalog/includes/classes/ZenxSeasonalThemesManager.php';

function zseason_e($v) { return ZenxSeasonalThemesManager::e($v); }
$action = (string)($_GET['action'] ?? '');
$token = $_SESSION['securityToken'] ?? '';
$table = ZenxSeasonalThemesManager::table();

function zseason_redirect(): void
{
    zen_redirect(zen_href_link(FILENAME_ZENX_SEASONAL_THEMES, ''));
}

function zseason_upsert(array $fields): void
{
    global $db;
    $table = ZenxSeasonalThemesManager::table();
    $key = zen_db_input((string)$fields['theme_key']);
    $rs = $db->Execute("SELECT theme_id FROM $table WHERE theme_key = '$key'");
    $sets = [];
    foreach ($fields as $col => $val) {
        if ($col === 'theme_key') continue;
        $sets[] = $col . " = " . ($val === null ? 'NULL' : "'" . zen_db_input((string)$val) . "'");
    }
    if ($rs->EOF) {
        $cols = implode(',', array_keys($fields)) . ',date_added,last_modified';
        $vals = [];
        foreach ($fields as $val) {
            $vals[] = $val === null ? 'NULL' : "'" . zen_db_input((string)$val) . "'";
        }
        $db->Execute("INSERT INTO $table ($cols) VALUES (" . implode(',', $vals) . ",NOW(),NOW())");
    } else {
        $db->Execute("UPDATE $table SET " . implode(',', $sets)
            . ", last_modified = NOW() WHERE theme_key = '$key'");
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['securityToken']) || !isset($_SESSION['securityToken'])
        || $_POST['securityToken'] !== $_SESSION['securityToken']) {
        $messageStack->add_session('Security token mismatch', 'error');
        zseason_redirect();
    }
    if ($action === 'themes') {
        $themes = ZenxSeasonalThemesManager::themes();
        foreach ($themes as $key => $t) {
            $row = $_POST['theme'][$key] ?? null;
            if (!is_array($row)) continue;
            zseason_upsert([
                'theme_key' => $key,
                'name' => (string)$t['name'],
                'is_custom' => !empty($t['is_custom']) ? 1 : 0,
                'enabled' => !empty($row['enabled']) ? 1 : 0,
                'priority' => (int)$t['priority'],
                'lead_days' => max(-60, min(60, (int)($row['lead_days'] ?? 0))),
                'trail_days' => max(-60, min(60, (int)($row['trail_days'] ?? 0))),
                'custom_start' => $t['custom_start'] ?: null,
                'custom_end' => $t['custom_end'] ?: null,
                'color1' => (string)$t['color1'],
                'color2' => (string)$t['color2'],
                'glyph' => (string)$t['glyph'],
                'banner_text' => trim((string)($row['banner'] ?? '')),
                'banner_link' => trim((string)($row['banner_link'] ?? '')),
            ]);
        }
        $messageStack->add_session('Seasonal themes saved', 'success');
        zseason_redirect();
    }
    if ($action === 'custom_add') {
        $name = trim((string)($_POST['custom_name'] ?? ''));
        $start = trim((string)($_POST['custom_start'] ?? ''));
        $end = trim((string)($_POST['custom_end'] ?? ''));
        $key = 'custom_' . preg_replace('/[^a-z0-9]+/', '_', strtolower($name));
        $key = trim($key, '_');
        if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $end < $start) {
            $messageStack->add_session('Custom theme needs a name and a valid start/end date (end on or after start).', 'error');
            zseason_redirect();
        }
        zseason_upsert([
            'theme_key' => $key, 'name' => $name, 'is_custom' => 1, 'enabled' => 1,
            'priority' => max(1, min(100, (int)($_POST['custom_priority'] ?? 60))),
            'lead_days' => 0, 'trail_days' => 0,
            'custom_start' => $start, 'custom_end' => $end,
            'color1' => trim((string)($_POST['custom_color1'] ?? '')),
            'color2' => trim((string)($_POST['custom_color2'] ?? '')),
            'glyph' => mb_substr(trim((string)($_POST['custom_glyph'] ?? '✦')), 0, 4),
            'banner_text' => trim((string)($_POST['custom_banner'] ?? '')),
            'banner_link' => '',
        ]);
        $messageStack->add_session('Custom theme "' . $name . '" added', 'success');
        zseason_redirect();
    }
    if ($action === 'custom_delete') {
        $key = (string)($_POST['theme_key'] ?? '');
        $db->Execute("DELETE FROM $table WHERE theme_key = '" . zen_db_input($key) . "' AND is_custom = 1");
        $messageStack->add_session('Custom theme deleted', 'success');
        zseason_redirect();
    }
    if ($action === 'settings') {
        $boolKeys = ['ZENX_SEASONAL_ENABLED', 'ZENX_SEASONAL_BANNER',
            'ZENX_SEASONAL_FALLING', 'ZENX_SEASONAL_ON_CHECKOUT'];
        foreach ($boolKeys as $key) {
            if (!isset($_POST[$key])) continue;
            $val = trim((string)$_POST[$key]) === 'true' ? 'true' : 'false';
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='$val', last_modified=NOW() WHERE configuration_key='$key'");
        }
        $density = (string)($_POST['ZENX_SEASONAL_DENSITY'] ?? 'medium');
        if (!in_array($density, ['light', 'medium', 'heavy'], true)) $density = 'medium';
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='$density', last_modified=NOW() WHERE configuration_key='ZENX_SEASONAL_DENSITY'");
        $force = trim((string)($_POST['ZENX_SEASONAL_FORCE_THEME'] ?? ''));
        $themes = ZenxSeasonalThemesManager::themes();
        if ($force !== '' && $force !== 'off' && !isset($themes[$force])) $force = '';
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='"
            . zen_db_input($force) . "', last_modified=NOW() WHERE configuration_key='ZENX_SEASONAL_FORCE_THEME'");
        $tz = trim((string)($_POST['ZENX_SEASONAL_TIMEZONE'] ?? ''));
        if ($tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) $tz = '';
        $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='"
            . zen_db_input($tz) . "', last_modified=NOW() WHERE configuration_key='ZENX_SEASONAL_TIMEZONE'");
        if (!empty($_POST['regen_token'])) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION . " SET configuration_value='"
                . bin2hex(random_bytes(16)) . "', last_modified=NOW() WHERE configuration_key='ZENX_SEASONAL_PREVIEW_TOKEN'");
        }
        $messageStack->add_session('Seasonal Themes settings saved', 'success');
        zseason_redirect();
    }
    zseason_redirect();
}

$today = ZenxSeasonalThemesManager::today();
$active = ZenxSeasonalThemesManager::activeTheme();
$next = ZenxSeasonalThemesManager::nextTheme();
$themes = ZenxSeasonalThemesManager::themes();
$schedule = ZenxSeasonalThemesManager::schedule();
$force = trim(ZenxSeasonalThemesManager::setting('ZENX_SEASONAL_FORCE_THEME', ''));
$previewToken = trim(ZenxSeasonalThemesManager::setting('ZENX_SEASONAL_PREVIEW_TOKEN', ''));
$catalogBase = defined('HTTPS_SERVER') && HTTPS_SERVER !== '' ? HTTPS_SERVER : HTTP_SERVER;
if (defined('DIR_WS_CATALOG')) $catalogBase .= DIR_WS_CATALOG;

function zseason_fmt(?DateTimeImmutable $d): string
{
    return $d ? $d->format('M j, Y') : '—';
}
function zseason_window(array $t): string
{
    $y = (int)date('Y');
    foreach ([$y - 1, $y, $y + 1] as $yy) {
        $w = ZenxSeasonalThemesManager::themeWindow($t, $yy);
        if ($w && $w[1] >= ZenxSeasonalThemesManager::today()) {
            return zseason_fmt($w[0]) . ' – ' . zseason_fmt($w[1]);
        }
    }
    return '—';
}
?>
<!doctype html>
<html <?= HTML_PARAMS ?>>
<head>
<meta charset="<?= CHARSET ?>">
<title><?= TITLE ?> — zenX Seasonal Themes</title>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zseason-wrap{max-width:1200px;margin:0 auto;padding:12px}
.zseason-card{border:1px solid #ccc;border-radius:10px;padding:14px;margin:12px 0;background:#fff}
.zseason-wrap table{width:100%;border-collapse:collapse}
.zseason-wrap th,.zseason-wrap td{border-bottom:1px solid #e3e3e3;padding:8px;text-align:left;vertical-align:middle}
.zseason-wrap input[type=text],.zseason-wrap input[type=date],.zseason-wrap input[type=number],.zseason-wrap select{padding:8px;border:1px solid #aaa;border-radius:6px}
.zseason-wrap input[type=checkbox]{width:22px;height:22px}
button.big{padding:12px 20px;border:0;border-radius:8px;font-weight:700;cursor:pointer;color:#fff;background:#1f6fb2}
button.green{background:#1e7d32} button.red{background:#b3261e}
a.preview{display:inline-block;padding:9px 14px;border:1px solid #1f6fb2;border-radius:8px;font-weight:700;text-decoration:none;color:#1f6fb2;background:#fff}
.small{color:#555;font-size:.88em}
.swatch{display:inline-block;width:16px;height:16px;border-radius:50%;border:1px solid #999;vertical-align:middle}
.badge{display:inline-block;padding:2px 9px;border-radius:10px;background:#1e7d32;color:#fff;font-weight:700;font-size:.85em}
.badge.off{background:#999}
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="zseason-wrap">
<h1>zenX Seasonal Themes</h1>
<p>Decorations only — your layout never changes. Themes turn themselves on and off by date;
moving holidays (Easter, Thanksgiving, Mother's Day…) are worked out for every year automatically.</p>

<div class="zseason-card">
  <h2>Right now (<?= zseason_fmt($today) ?>)</h2>
  <?php if (!ZenxSeasonalThemesManager::enabled()): ?>
    <p><span class="badge off">OFF</span> Seasonal Themes are switched off in Settings below.</p>
  <?php elseif ($force === 'off'): ?>
    <p><span class="badge off">OFF</span> Decorations are forced off. Set Force Theme back to Automatic to resume the schedule.</p>
  <?php elseif ($force !== '' && isset($themes[$force])): ?>
    <p><span class="badge">FORCED ON</span> <strong><?= zseason_e($themes[$force]['glyph'] . ' ' . $themes[$force]['name']) ?></strong>
    is showing for every customer, whatever the date.</p>
  <?php elseif ($active): ?>
    <p><span class="badge">SHOWING</span> <strong><?= zseason_e($active['glyph'] . ' ' . $active['name']) ?></strong>
    until <?= zseason_fmt($active['window_end']) ?>.</p>
  <?php else: ?>
    <p>No theme is showing today.</p>
  <?php endif; ?>
  <?php if ($next): ?>
    <p class="small">Next up: <strong><?= zseason_e($next['name']) ?></strong> starts <?= zseason_fmt($next['window_start']) ?>.</p>
  <?php endif; ?>
</div>

<form method="post" action="<?= zen_href_link(FILENAME_ZENX_SEASONAL_THEMES, 'action=themes') ?>">
<input type="hidden" name="securityToken" value="<?= zseason_e($token) ?>">
<div class="zseason-card">
  <h2>Themes</h2>
  <p class="small">Start earlier = begin that many days before the normal window. End later = keep it that many days after.
  Preview opens your storefront with that theme's decorations — only you see it (private token link).</p>
  <table>
    <tr><th>On</th><th>Theme</th><th>Next window</th><th>Start earlier (days)</th><th>End later (days)</th><th>Banner text</th><th></th></tr>
    <?php foreach ($themes as $key => $t): ?>
    <tr>
      <td><input type="checkbox" name="theme[<?= zseason_e($key) ?>][enabled]" value="1" <?= !empty($t['enabled']) ? 'checked' : '' ?>></td>
      <td><span style="font-size:20px;color:<?= zseason_e($t['color1']) ?>"><?= zseason_e($t['glyph']) ?></span>
        <strong><?= zseason_e($t['name']) ?></strong>
        <span class="swatch" style="background:<?= zseason_e($t['color1']) ?>"></span>
        <span class="swatch" style="background:<?= zseason_e($t['color2']) ?>"></span>
        <?php if (!empty($t['is_custom'])): ?><div class="small">custom</div><?php endif; ?></td>
      <td><?= zseason_e(zseason_window($t)) ?></td>
      <td><input type="number" name="theme[<?= zseason_e($key) ?>][lead_days]" min="-60" max="60" style="width:70px"
        value="<?= (int)$t['lead_days'] ?>" <?= !empty($t['is_custom']) ? 'disabled' : '' ?>></td>
      <td><input type="number" name="theme[<?= zseason_e($key) ?>][trail_days]" min="-60" max="60" style="width:70px"
        value="<?= (int)$t['trail_days'] ?>" <?= !empty($t['is_custom']) ? 'disabled' : '' ?>></td>
      <td><input type="text" name="theme[<?= zseason_e($key) ?>][banner]" style="width:220px"
        value="<?= zseason_e($t['banner']) ?>">
        <div class="small">link (optional): <input type="text" name="theme[<?= zseason_e($key) ?>][banner_link]" style="width:180px"
        value="<?= zseason_e($t['banner_link']) ?>"></div></td>
      <td><?php if ($previewToken !== ''): ?>
        <a class="preview" target="_blank" rel="noopener"
           href="<?= zseason_e($catalogBase . '?zenx_season_preview=' . urlencode($key) . '&zenx_season_token=' . urlencode($previewToken)) ?>">Preview</a>
        <?php endif; ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <p><button class="big green" type="submit">Save themes</button></p>
</div>
</form>

<div class="zseason-card">
  <h2>Add a custom theme</h2>
  <p class="small">For a sale, anniversary or local event — decorations show between the dates you pick, then stop.</p>
  <form method="post" action="<?= zen_href_link(FILENAME_ZENX_SEASONAL_THEMES, 'action=custom_add') ?>">
  <input type="hidden" name="securityToken" value="<?= zseason_e($token) ?>">
  <table>
    <tr><td>Name</td><td><input type="text" name="custom_name" placeholder="e.g. Spring Sale" required></td>
        <td>Symbol</td><td><input type="text" name="custom_glyph" value="✦" style="width:60px"></td></tr>
    <tr><td>Starts</td><td><input type="date" name="custom_start" required></td>
        <td>Ends</td><td><input type="date" name="custom_end" required></td></tr>
    <tr><td>Colour 1</td><td><input type="text" name="custom_color1" value="#1f6fb2" style="width:110px"></td>
        <td>Colour 2</td><td><input type="text" name="custom_color2" value="#ffd54f" style="width:110px"></td></tr>
    <tr><td>Banner text</td><td colspan="3"><input type="text" name="custom_banner" style="width:100%;box-sizing:border-box"></td></tr>
  </table>
  <p><button class="big" type="submit">Add custom theme</button></p>
  </form>
  <?php foreach ($themes as $key => $t): if (empty($t['is_custom'])) continue; ?>
  <form method="post" action="<?= zen_href_link(FILENAME_ZENX_SEASONAL_THEMES, 'action=custom_delete') ?>" style="display:inline">
    <input type="hidden" name="securityToken" value="<?= zseason_e($token) ?>">
    <input type="hidden" name="theme_key" value="<?= zseason_e($key) ?>">
    <button class="big red" type="submit">Delete <?= zseason_e($t['name']) ?></button>
  </form>
  <?php endforeach; ?>
</div>

<form method="post" action="<?= zen_href_link(FILENAME_ZENX_SEASONAL_THEMES, 'action=settings') ?>">
<input type="hidden" name="securityToken" value="<?= zseason_e($token) ?>">
<div class="zseason-card">
  <h2>Settings</h2>
  <table>
    <?php
    $boolSettings = [
        'ZENX_SEASONAL_ENABLED' => 'Seasonal Themes enabled',
        'ZENX_SEASONAL_BANNER' => 'Show greeting banner (off = decorations only)',
        'ZENX_SEASONAL_FALLING' => 'Falling decorations (snow / hearts / leaves)',
        'ZENX_SEASONAL_ON_CHECKOUT' => 'Also decorate checkout pages',
    ];
    foreach ($boolSettings as $key => $label):
        $on = ZenxSeasonalThemesManager::setting($key, $key === 'ZENX_SEASONAL_ENABLED' || $key === 'ZENX_SEASONAL_FALLING' ? 'true' : 'false') === 'true';
    ?>
    <tr><td><?= zseason_e($label) ?></td><td>
      <select name="<?= $key ?>">
        <option value="true" <?= $on ? 'selected' : '' ?>>On</option>
        <option value="false" <?= !$on ? 'selected' : '' ?>>Off</option>
      </select></td></tr>
    <?php endforeach; ?>
    <tr><td>Falling density</td><td>
      <select name="ZENX_SEASONAL_DENSITY">
        <?php foreach (['light', 'medium', 'heavy'] as $d): ?>
        <option value="<?= $d ?>" <?= ZenxSeasonalThemesManager::setting('ZENX_SEASONAL_DENSITY', 'medium') === $d ? 'selected' : '' ?>><?= ucfirst($d) ?></option>
        <?php endforeach; ?>
      </select></td></tr>
    <tr><td>Force theme</td><td>
      <select name="ZENX_SEASONAL_FORCE_THEME">
        <option value="" <?= $force === '' ? 'selected' : '' ?>>Automatic (by date)</option>
        <option value="off" <?= $force === 'off' ? 'selected' : '' ?>>Off — no decorations</option>
        <?php foreach ($themes as $key => $t): ?>
        <option value="<?= zseason_e($key) ?>" <?= $force === $key ? 'selected' : '' ?>>Always <?= zseason_e($t['name']) ?></option>
        <?php endforeach; ?>
      </select></td></tr>
    <tr><td>Store timezone</td><td>
      <input type="text" name="ZENX_SEASONAL_TIMEZONE" placeholder="America/New_York"
        value="<?= zseason_e(ZenxSeasonalThemesManager::setting('ZENX_SEASONAL_TIMEZONE', '')) ?>">
      <span class="small">blank = server timezone</span></td></tr>
    <tr><td>Preview links</td><td>
      <label><input type="checkbox" name="regen_token" value="1"> Generate a new preview token (old preview links stop working)</label></td></tr>
  </table>
  <p><button class="big green" type="submit">Save settings</button></p>
</div>
</form>

<div class="zseason-card">
  <h2>Schedule — next 12 months</h2>
  <table>
    <tr><th>Starts</th><th>Ends</th><th>Theme</th><th>On</th></tr>
    <?php foreach ($schedule as $row): ?>
    <tr>
      <td><?= zseason_fmt($row['window_start']) ?></td>
      <td><?= zseason_fmt($row['window_end']) ?></td>
      <td><span style="color:<?= zseason_e($row['color1']) ?>"><?= zseason_e($row['glyph']) ?></span> <?= zseason_e($row['name']) ?></td>
      <td><?= !empty($row['enabled']) ? 'Yes' : 'No' ?></td>
    </tr>
    <?php endforeach; ?>
  </table>
  <p class="small">When windows overlap (e.g. Fall under Halloween), the holiday wins — seasons are the background.</p>
</div>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
