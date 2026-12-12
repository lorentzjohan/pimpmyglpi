# Changelog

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
