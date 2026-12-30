<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

/**
 * zenX Seasonal Themes installer (v1.0.0).
 * Creates the theme-override/custom-theme table, Configuration >
 * zenX Seasonal Themes settings (with a generated preview token),
 * and the Tools > zenX Seasonal Themes admin page.
 * Uninstall deregisters the page and removes settings; the themes
 * table is retained so custom themes are never destroyed.
 */
class ScriptedInstaller extends ScriptedInstallBase
{

    /** ScriptedInstallHelpers (addConfigurationKey/deleteConfigurationKeys/
     *  addConfigurationGroup) arrived in Zen Cart 2.0.1; on 2.0.0 do the
     *  same work directly. addConfigurationGroup also changed signature:
     *  2.0.1 takes (string $title, array $properties), 2.1+ takes
     *  (array $properties). */
    private function zenxAddConfigurationKey(string $key, array $properties): void
    {
        if (method_exists($this, 'addConfigurationKey')) {
            $this->addConfigurationKey($key, $properties);
            return;
        }
        global $db;
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . $db->prepare_input($key) . "' LIMIT 1");
        if (!$exists->EOF) return;
        $data = ['configuration_key' => $key, 'date_added' => 'now()'];
        foreach (['configuration_title', 'configuration_value', 'configuration_description',
                  'configuration_group_id', 'sort_order', 'use_function', 'set_function',
                  'val_function'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION, $data);
    }

    private function zenxAddConfigurationGroup(array $properties): int
    {
        global $db;
        $title = (string)($properties['configuration_group_title'] ?? '');
        if ($title !== '') {
            $existing = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_title = '" . $db->prepare_input($title) . "'"
                . " ORDER BY configuration_group_id LIMIT 1");
            if (!$existing->EOF) return (int)$existing->fields['configuration_group_id'];
        }
        if (method_exists($this, 'addConfigurationGroup')) {
            $param = (new ReflectionMethod($this, 'addConfigurationGroup'))->getParameters()[0] ?? null;
            $type = $param !== null ? $param->getType() : null;
            if ($type instanceof ReflectionNamedType && $type->getName() === 'string') {
                // Zen Cart 2.0.1 signature. Its implementation runs a
                // broken UPDATE (double WHERE) when sort_order is empty,
                // which is a fatal DB error, so always supply one.
                if (empty($properties['sort_order'])) {
                    $max = $db->Execute("SELECT COALESCE(MAX(configuration_group_id), 0) AS m FROM " . TABLE_CONFIGURATION_GROUP);
                    $properties['sort_order'] = (int)$max->fields['m'] + 1;
                }
                return (int)$this->addConfigurationGroup($title, $properties);
            }
            return (int)$this->addConfigurationGroup($properties);
        }
        $data = [];
        foreach (['configuration_group_title', 'configuration_group_description',
                  'sort_order', 'visible'] as $field) {
            if (isset($properties[$field])) $data[$field] = $properties[$field];
        }
        zen_db_perform(TABLE_CONFIGURATION_GROUP, $data);
        $groupId = (int)$db->insert_ID();
        if (empty($properties['sort_order']) && $groupId > 0) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION_GROUP . " SET sort_order = " . $groupId
                . " WHERE configuration_group_id = " . $groupId);
        }
        return $groupId;
    }
    private function createTables(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $db->Execute("CREATE TABLE IF NOT EXISTS " . $p . "zenx_seasonal_themes (
            theme_id int(11) NOT NULL AUTO_INCREMENT,
            theme_key varchar(64) NOT NULL DEFAULT '',
            name varchar(128) NOT NULL DEFAULT '',
            is_custom tinyint(1) NOT NULL DEFAULT 0,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            priority int(11) NOT NULL DEFAULT 50,
            lead_days int(11) NOT NULL DEFAULT 0,
            trail_days int(11) NOT NULL DEFAULT 0,
            custom_start date DEFAULT NULL,
            custom_end date DEFAULT NULL,
            color1 varchar(16) NOT NULL DEFAULT '',
            color2 varchar(16) NOT NULL DEFAULT '',
            glyph varchar(16) NOT NULL DEFAULT '',
            banner_text varchar(255) NOT NULL DEFAULT '',
            banner_link varchar(255) NOT NULL DEFAULT '',
            date_added datetime DEFAULT NULL,
            last_modified datetime DEFAULT NULL,
            PRIMARY KEY (theme_id),
            UNIQUE KEY idx_theme_key (theme_key)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4");
    }

    private function installSettings(): void
    {
        global $db;
        $groupId = $this->zenxAddConfigurationGroup([
            'configuration_group_title' => 'zenX Seasonal Themes',
            'configuration_group_description' => 'Holiday/season decorations by date',
            'visible' => 1,
        ]);
        $bool = "zen_cfg_select_option(['true', 'false'], ";
        $settings = [
            'ZENX_SEASONAL_ENABLED' => ['Seasonal Themes Enabled', 'true', 'Master switch for all seasonal decorations.', $bool],
            'ZENX_SEASONAL_FORCE_THEME' => ['Force Theme', '', 'Blank = automatic by date. "off" = no decorations. Or a theme key (e.g. christmas) to force it on for every customer.', null],
            'ZENX_SEASONAL_BANNER' => ['Show Greeting Banner', 'false', 'Show the theme greeting banner (e.g. Merry Christmas!) under the header. Off = decorations only.', $bool],
            'ZENX_SEASONAL_FALLING' => ['Falling Decorations', 'true', 'Gently falling symbols (snow, hearts, leaves) in the theme colours. Automatically hidden for visitors who prefer reduced motion.', $bool],
            'ZENX_SEASONAL_DENSITY' => ['Falling Density', 'medium', 'How many falling symbols: light, medium or heavy.', "zen_cfg_select_option(['light', 'medium', 'heavy'], "],
            'ZENX_SEASONAL_ON_CHECKOUT' => ['Decorate Checkout Pages', 'false', 'Also show decorations on checkout pages. Off keeps checkout clean.', $bool],
            'ZENX_SEASONAL_TIMEZONE' => ['Store Timezone', '', 'Timezone for theme start/end dates, e.g. America/New_York. Blank = server timezone.', null],
            'ZENX_SEASONAL_PREVIEW_TOKEN' => ['Preview Token', '', 'Secret token for private preview links from Tools > zenX Seasonal Themes. Generated on install; change it to invalidate old preview links.', null],
        ];
        $sort = 1;
        foreach ($settings as $key => [$title, $default, $description, $setFunction]) {
            $properties = [
                'configuration_title' => $title,
                'configuration_value' => $default,
                'configuration_description' => $description,
                'configuration_group_id' => $groupId,
                'sort_order' => $sort++,
            ];
            if ($setFunction !== null) $properties['set_function'] = $setFunction;
            $this->zenxAddConfigurationKey($key, $properties);
        }
        // Generate a preview token if none exists yet.
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $rs = $db->Execute("SELECT configuration_value FROM " . $configTable
            . " WHERE configuration_key = 'ZENX_SEASONAL_PREVIEW_TOKEN'");
        if (!$rs->EOF && trim((string)$rs->fields['configuration_value']) === '') {
            $token = bin2hex(random_bytes(16));
            $db->Execute("UPDATE " . $configTable . " SET configuration_value = '" . $token
                . "' WHERE configuration_key = 'ZENX_SEASONAL_PREVIEW_TOKEN'");
        }
    }

    private function registerAdminPage(): void
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_register_admin_page') && function_exists('zen_page_key_exists')) {
            if (!zen_page_key_exists('zenxSeasonalThemes')) {
                zen_register_admin_page('zenxSeasonalThemes', 'BOX_ZENX_SEASONAL_THEMES',
                    'FILENAME_ZENX_SEASONAL_THEMES', '', 'tools', 'Y', 37);
            }
        } else {
            $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages"
                . " (page_key, language_key, main_page, page_params, menu_key, display_on_menu, sort_order)"
                . " VALUES ('zenxSeasonalThemes','BOX_ZENX_SEASONAL_THEMES','FILENAME_ZENX_SEASONAL_THEMES','','tools','Y',37)");
        }
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (1, 'zenxSeasonalThemes')");
        $db->Execute("INSERT IGNORE INTO " . $p . "admin_pages_to_profiles (profile_id, page_key) VALUES (2, 'zenxSeasonalThemes')");
    }

    protected function executeInstall()
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeInstall();
    }
    protected function executeUpgrade($oldVersion = null)
    {
        $this->createTables();
        $this->installSettings();
        $this->registerAdminPage();
        parent::executeUpgrade($oldVersion);
    }
    protected function executeUninstall()
    {
        global $db;
        $p = defined('DB_PREFIX') ? DB_PREFIX : '';
        if (function_exists('zen_deregister_admin_pages')) {
            zen_deregister_admin_pages(['zenxSeasonalThemes']);
        } else {
            $db->Execute("DELETE FROM " . $p . "admin_pages WHERE page_key = 'zenxSeasonalThemes'");
        }
        $db->Execute("DELETE FROM " . $p . "admin_pages_to_profiles WHERE page_key = 'zenxSeasonalThemes'");
        $configTable = defined('TABLE_CONFIGURATION') ? TABLE_CONFIGURATION : $p . 'configuration';
        $groupTable = defined('TABLE_CONFIGURATION_GROUP') ? TABLE_CONFIGURATION_GROUP : $p . 'configuration_group';
        $db->Execute("DELETE FROM " . $configTable . " WHERE configuration_key LIKE 'ZENX_SEASONAL_%'");
        $db->Execute("DELETE FROM " . $groupTable . " WHERE configuration_group_title = 'zenX Seasonal Themes'");
        // Themes table retained intentionally; see README purge SQL.
        parent::executeUninstall();
    }
}
