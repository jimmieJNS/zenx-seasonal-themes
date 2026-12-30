# zenX Seasonal Themes

Holiday and season decorations for Zen Cart that switch themselves on
and off by date — Christmas, Easter, Halloween, Thanksgiving,
Valentine's Day, St. Patrick's Day, Mother's/Father's Day, Memorial,
Labor and Independence Day, New Year, back to school, and the four
seasons.

**Decorations only.** Your layout, colours and content never change:
a garland strip across the top of the page, corner ornaments, gently
falling symbols in the theme colours (snow, hearts, leaves — hidden
automatically for visitors who prefer reduced motion), and an
optional greeting banner.

Moving holidays are computed for any year (Easter by computus,
Thanksgiving/Mother's Day/etc. by weekday rules), so the schedule
never needs updating. When windows overlap, the holiday wins over the
background season.

## Admin

Tools > zenX Seasonal Themes:

- **Right now** — what is showing today and what is next.
- **Themes** — turn each theme on/off, start it earlier / end it
  later, edit its banner text and link, and **Preview** it privately
  on your storefront with a token link (customers never see previews).
- **Custom themes** — add your own dated decorations (sale,
  anniversary, local event) with your own colours and symbol.
- **Settings** — master switch, greeting banner on/off, falling
  decorations and density, decorate checkout or keep it clean,
  force a theme on (or everything off), store timezone, and
  regenerate the preview token.
- **Schedule** — the next 12 months at a glance.

Settings also live under Configuration > zenX Seasonal Themes.

## Install

Zen Cart 2.0.0-2.2.3, encapsulated. Upload the `ZenxSeasonalThemes`
folder into `zc_plugins/`, then Admin > Modules > Plugin Manager >
Install. No core edits. Requires a template that fires the standard
`NOTIFY_HTML_HEAD_END` and `NOTIFY_PAGE_BODY_BEGIN` notifiers (stock
Zen Cart templates do).

## Uninstall

Plugin Manager > Uninstall removes the admin page and settings. The
`zenx_seasonal_themes` table (your custom themes and per-theme
choices) is retained; drop it manually if you want it gone:

```sql
DROP TABLE zenx_seasonal_themes;
```

## License

GPL-2.0 — see LICENSE.

## v1.0.1 (2026-12-23)

Compatibility widened to Zen Cart 2.0.0-2.2.3 (PHP 8.0+). Installer configuration key/group writes now fall back on 2.0.0 and use the 2.0.1 string-title group signature; decorations render at NOTIFY_FOOTER_END when NOTIFY_PAGE_BODY_BEGIN is absent (pre-2.2), so the optional banner appears at the page foot on older cores instead of the top. No settings or data changes; upgrade via Plugin Manager as usual and delete the old version folder afterwards.


## v1.0.2 (2026-12-30)

- Direct-access guards: opening a plugin PHP file by its web address now shows "Illegal Access" instead of a server error.
