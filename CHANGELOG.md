# Changelog

## [1.2.0] - 2026-12-15

### Added
- Visual identity profiles: tab title, favicon, logos, colors, font, footer, helpdesk home page and custom CSS grouped in profiles. Each entity chooses its profile in **Administration > Entities > UI customization**; an entity without a choice inherits the profile of its parent entity, and the root entity uses the "Default" profile. Profiles can be added from another one, duplicated, renamed and deleted.
- Colors: secondary color, links color, main menu text color and header bar background, and 12 ready-made color sets that fill the color fields.
- Font loaded from your server: upload a WOFF2, WOFF, TTF or OTF file (checked by its content), no external font service.
- Footer at the bottom of every page once logged in, with your text.
- Helpdesk home page: hide the illustrations, background image and color of the banner, title color, text and colors of the search bar.
- Login page: logo size, background image fit (cover, whole image, original size, tiled, stretched), login box in nine positions or in a full-height side panel (left or right), three widths, box color, opacity and frosted glass blur, title and text colors, title and message of the box, footer text above the GLPI copyright notice.
- The same look on the other access screens: password forgotten, session expired, login error and maintenance page (the plugin inlines its stylesheet there, as GLPI answers every other request with the maintenance page).
- Medium screens and phones: the login page fits without scrolling.
- Resizable list columns: a button in the bar of every GLPI list turns the adjustment on, drag the border of a column or double-click it to fit the content; the widths are saved for each user and each list (can be turned off in the settings).
- News plugin: in a narrow login box or in the side panel, its alerts go under the login form.
- Image and stylesheet URLs of 1.1 keep working.

### Changed
- The configuration has two tabs: **Login page and features** (for everyone) and **Visual identity profiles**. Their settings are grouped in sections collapsed by default, with **Expand all** / **Collapse all**.
- The application name no longer changes the footer of the notification e-mails by default: it is applied to the pages only, and existing e-mail templates are never touched. A setting restores the previous behavior.
- The "Frosted glass" login box style is now a pair of settings (opacity and blur), with a "Frosted glass look" button.

### Fixed
- Uploads: a file that is not an image is refused without a PHP notice from the image library (short or truncated files).
- Stylesheets and images of the plugin are served without the PHP session. They no longer wait for the session lock held by a slow request of the same user, which made them fail with Redis sessions ("Failed to acquire session lock", error 500, on the Marketplace for instance). Browsers can now also keep them in their cache.

### Update
- From 1.1.x: nothing changes on screen. The previous settings become the "Default" profile, the login page settings become global settings, and the images are moved on the first page after the update.

## [1.1.4] - 2026-12-12

### Added
- VS Code development tasks: compile and validate gettext catalogs, run local GLPI CI checks in disposable Docker containers, and dispatch the existing GitHub Actions workflow.
- Plugin logo (`logo.png`), shown in **Setup > Plugins** and referenced by the `<logo>` entry of the XML manifest for the GLPI plugins catalog.

### Fixed
- Continuous integration: the configuration page script is no longer loaded by a `<script>` tag of the template (new GLPI TwigCS rule requiring the Content Security Policy nonce). It is now registered through the GLPI plugin hook, which adds the nonce itself.

### Changed
- The plugin declares itself compatible with the GLPI Content Security Policy (`csp_compliant`), so that GLPI keeps its CSP enabled when the plugin is active.

## [1.1.3] - 2026-11-05

### Added
- Ready-made CSS under the "CSS rules" field: Christmas, Halloween and Easter themes (a light animation on the sides of every page and a mascot next to the logos, no text). A button replaces the content of the CSS rules with the theme; nothing is applied until the settings are saved.

### Changed
- Continuous integration: explicit read-only permissions for the GitHub token.
- Configuration page script: simpler parsing of the accepted formats, previews built without `innerHTML`.

## [1.1.2] - 2026-10-30

### Changed
- Continuous integration: the GLPI reusable workflows are pinned to a full commit SHA (supply chain security), and Dependabot proposes their updates.
- Release archives built with `git archive` no longer contain the development files (`.gitattributes` export-ignore).
- SonarCloud analysis configuration (`.sonarcloud.properties`): sources and tests are told apart.

### Documentation
- Screenshots of a customized login page and of the configuration page.

## [1.1.1] - 2026-10-30

### Security
- Stored images and compiled files are now only readable by the web server user and its group (files `0640`, directories `0750`). They are served by the plugin, never directly by the web server.

### Fixed
- Accessibility: the color switches of the configuration page have an accessible label.

### Changed
- File operations grouped in one class, with atomic writes and errors reported as exceptions.
- The configuration page uses a stylesheet and a script file instead of inline style and inline JavaScript (compatible with a strict Content Security Policy).
- Image hashes use SHA-256.
- The theme is compiled on the first page after an install or an update, by the web server user, instead of during the install (which may run in the console as another user).
- Stricter typing of settings, runtime data and image information.
- Continuous integration on GLPI 11 and 12 (`.github/workflows/continuous-integration.yml`): PHP-CS-Fixer, PHPStan (max level), Psalm (with taint analysis), Rector, TwigCS, licence headers, install and clean uninstall.
- Integration tests running inside GLPI: upload checks (real and malicious files), file permissions, image tone, compiled theme and runtime data, login logo variants, settings update and uninstall.
- Line endings normalized to LF in the repository (`.gitattributes`).
- Plugin information points to the GitHub repository (homepage, downloads, issues, README), and the README documents the update.

## [1.1.0] - 2026-10-29

### Added
- Drag and drop of the images on the configuration page, with an immediate preview, type and size checks, and a cancel button.
- Logos for light menus (main menu and collapsed menu), used when the main menu color is light.
- Information on the configuration page about the login page logo in use, and a warning when the main menu is light without logos for light menus.

### Changed
- The login page logos are now "light background" and "dark background" logos. When the plugin sets the login page background, its brightness (measured at upload for images) picks the logo instead of the palette. Without a custom background, the palette still decides, as before.
- A missing logo variant falls back to the other one; GLPI's own login logo also follows a custom background.
- Images are grouped by place on the configuration page, with the GLPI image shown when nothing is customized.

## [1.0.0] - 2026-10-29

First release.

### Added
- Application name: browser tab title, two-factor authentication app label, notification footer.
- Favicon (ICO, PNG or SVG).
- Logos: main menu, collapsed menu, login page, login page with a dark palette.
- Logos for a single palette, taking priority over the global logos.
- Main color and main menu background, with automatic text contrast, for light palettes or all palettes.
- Corner style (square or rounded) and font (operating system, Arial, Georgia).
- Login page: background image, background color and frosted glass login box.
- Palette forced for every user and for the login page.
- Custom CSS added after the GLPI styles.
- Example images in the GLPI formats (logos in black, grey and white, favicon, login background) with their SVG sources.
- One-click "Apply the example images" and "Restore the GLPI appearance" actions.
- GLPI 11.x and 12.x compatibility (tested on 11.0.12 and 12.0.1), PHP 8.2 minimum.
- English and French translations.
