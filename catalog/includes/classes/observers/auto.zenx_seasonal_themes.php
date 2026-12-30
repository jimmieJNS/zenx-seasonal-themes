<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
/** @license GNU General Public License v2.0 (GPL-2.0) — see LICENSE */
class zcObserverZenxSeasonalThemes extends base
{
    private bool $bodyRendered = false;

    public function __construct()
    {
        // NOTIFY_PAGE_BODY_BEGIN arrived after Zen Cart 2.0/2.1; on those
        // cores it never fires, so NOTIFY_FOOTER_END (present since long
        // before 2.0) is the fallback render point. The flag prevents a
        // double render where both notifiers exist.
        $this->attach($this, ['NOTIFY_HTML_HEAD_END', 'NOTIFY_PAGE_BODY_BEGIN', 'NOTIFY_FOOTER_END']);
    }
    public function updateNotifyHtmlHeadEnd(&$class, $eventID, $paramsArray)
    {
        require_once dirname(__DIR__) . '/ZenxSeasonalThemesManager.php';
        echo ZenxSeasonalThemesManager::renderHead();
    }
    public function updateNotifyPageBodyBegin(&$class, $eventID, $paramsArray)
    {
        $this->bodyRendered = true;
        require_once dirname(__DIR__) . '/ZenxSeasonalThemesManager.php';
        echo ZenxSeasonalThemesManager::renderBody();
    }
    public function updateNotifyFooterEnd(&$class, $eventID, $paramsArray)
    {
        if ($this->bodyRendered) return;
        $this->bodyRendered = true;
        require_once dirname(__DIR__) . '/ZenxSeasonalThemesManager.php';
        echo ZenxSeasonalThemesManager::renderBody();
    }
}
