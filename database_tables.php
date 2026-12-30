<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_SEASONAL_THEMES')) define('FILENAME_ZENX_SEASONAL_THEMES', 'zenx_seasonal_themes');
if (!defined('TABLE_ZENX_SEASONAL_THEMES')) define('TABLE_ZENX_SEASONAL_THEMES', DB_PREFIX . 'zenx_seasonal_themes');
