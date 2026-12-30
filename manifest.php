<?php
return [
    'pluginVersion' => 'v1.0.2',
    'pluginName' => 'zenX Seasonal Themes',
    'pluginDescription' => 'Holiday and season decorations that switch themselves on and off by date: Christmas, Easter, Halloween, Thanksgiving, Valentine\'s, St. Patrick\'s, Mother\'s/Father\'s Day, Memorial/Labor/Independence Day, New Year, back to school and the four seasons. Decorations only — garland strip, corner ornaments, optional falling symbols and greeting banner; your layout and colours never change. Moving holidays (Easter, Thanksgiving) are computed for any year. Enable/disable each theme, shift its window, edit its banner, force a theme on, add custom dated themes, and preview privately with a token link. Encapsulated, no core edits.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v200', 'v201', 'v210', 'v221', 'v222', 'v223'],
    'changelog' => 'v1.0.2 2026-12-30: direct-access guards on plugin PHP files (typing a plugin file URL now shows Illegal Access instead of a server error). v1.0.1 2026-12-23: compatibility widened to Zen Cart 2.0.0-2.2.3 (manifest zcVersions now v200/v201/v210/v221/v222/v223; installer configuration key/group writes now fall back on 2.0.0 and use the 2.0.1 string-title group signature; decorations render at NOTIFY_FOOTER_END when NOTIFY_PAGE_BODY_BEGIN is absent (pre-2.2), so the optional banner appears at the page foot on older cores instead of the top; no settings or data changes). v1.0.0 2026-12-20: initial release.',
    'github_repo' => '',
    'pluginGroups' => [],
    'removesOldVersions' => true,
];
