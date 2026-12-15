<div align="center">

[![Continuous integration](https://github.com/lorentzjohan/pimpmyglpi/actions/workflows/continuous-integration.yml/badge.svg)](https://github.com/lorentzjohan/pimpmyglpi/actions/workflows/continuous-integration.yml)
[![Latest release](https://img.shields.io/github/v/release/lorentzjohan/pimpmyglpi?sort=semver&label=release)](https://github.com/lorentzjohan/pimpmyglpi/releases/latest)
[![License: GPL v3+](https://img.shields.io/github/license/lorentzjohan/pimpmyglpi)](LICENSE)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=lorentzjohan_pimpmyglpi&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=lorentzjohan_pimpmyglpi)
[![Maintainability Rating](https://sonarcloud.io/api/project_badges/measure?project=lorentzjohan_pimpmyglpi&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=lorentzjohan_pimpmyglpi)
[![Security Rating](https://sonarcloud.io/api/project_badges/measure?project=lorentzjohan_pimpmyglpi&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=lorentzjohan_pimpmyglpi)

[![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11.x%20%7C%2012.x-blue)](https://glpi-project.org)
[![PHP 8.2 to 8.5](https://img.shields.io/badge/PHP-8.2%20to%208.5-777BB4?logo=php&logoColor=white)](https://www.php.net/supported-versions.php)

</div>

# PimpMyGLPI — GLPI 11 / 12 plugin

Give GLPI your own look, per entity if you like: application name, favicon, logos (also per palette), colors, font, login page, helpdesk home page, footer, custom CSS and resizable list columns.

<p align="center"><img src="docs/screenshots/login-page.png" alt="GLPI login page customized with PimpMyGLPI: background image, logo and frosted glass login box" width="900"></p>

- Version: 1.2.0
- Author: [lorentzjohan (LORENTZ Johan)](https://github.com/lorentzjohan)
- License: GPL-3.0-or-later
- Compatibility: GLPI 11.x and 12.x (tested on 11.0.14 and 12.0.3), PHP 8.2 to 8.5 (8.3 minimum with GLPI 12), News plugin
- Languages: English, French (follows the language of the GLPI user)

## Features

| Area | Settings |
|------|----------|
| Visual identity profiles | Everything users see once logged in, grouped in profiles. Each entity chooses its profile, or inherits the one of its parent entity; the root entity uses the "Default" profile |
| Identity | Application name (browser tab title, two-factor authentication app label), favicon |
| Logos | Main menu and collapsed menu, each with a variant for dark and for light backgrounds, picked automatically |
| Logos by palette | Replace the logos for a single palette (they take priority over the other logos) |
| Colors | Main color, secondary color, links, main menu background and text, header bar; for light palettes only or for all palettes; 12 ready-made color sets |
| Style | Square or rounded corners; font: operating system, Arial, Georgia, or your own font file loaded from your server |
| Footer | A text at the bottom of every page once logged in |
| Helpdesk home page | Hide the illustrations, background image and color of the banner, title color, text and colors of the search bar |
| Custom CSS | Added after all the GLPI styles; ready-made Christmas, Halloween and Easter themes |
| Login page | Logo (light and dark background variants, size, per palette), background image (fit) and color, login box in nine positions or a full-height side panel, three widths, color, opacity and frosted glass, title and text colors, title, message and footer text |
| Access screens | The same look on the password forgotten, session expired, login error and maintenance pages; fits without scrolling on medium screens and phones |
| Palette | Force a palette for every user and for the login page |
| List columns | Resize the columns of every GLPI list (drag the border, double-click to fit the content); saved for each user and each list |
| Upload | Drag and drop with an immediate preview and checks, or classic file selection |
| Tools | Apply the example images in one click, restore the GLPI appearance in one click |

## How it works

- **No GLPI file is modified.** Logos are replaced through the CSS variables GLPI already uses (`--glpi-logo`, `--glpi-logo-reduced`, `--glpi-logo-dark-login`, `--glpi-logo-light-login`), the same in GLPI 11 and 12. A GLPI update never undoes the customization.
- **Images stay outside the web root**, in the GLPI data directory (`GLPI_PLUGIN_DOC_DIR/pimpmyglpi/images/`), and are served by the plugin with long, versioned caching. Stylesheets and images are served without the PHP session: they never wait behind a slow page of the same user, with file or Redis sessions.
- **No database query on page load.** When the settings are saved (and on the first page after an install, an update or a change in the entity tree), they are compiled into small files in `GLPI_PLUGIN_DOC_DIR/pimpmyglpi/`: one stylesheet per profile (`theme-<id>.css`) and `runtime.json`, which holds the profile of every entity. Every page only reads `runtime.json`; the list pages make one small request to read the column widths of the user, and only when the feature is on.
- **E-mails are never changed.** The plugin only works on the pages of GLPI: your notification templates, and the "Automatically generated by GLPI" footer, stay as they are (unless you turn on the option that puts the application name in this footer).
- **Compatible with the News plugin.** Its alerts keep their place on the login page (under the form when the box is narrow or in a side panel) and on the helpdesk home page.

## Installation

1. Copy the `pimpmyglpi` folder into the GLPI `plugins/` directory. The web server only needs to **read** it: keep it owned by `root` (directories `0755`, files `0644`), like the rest of the GLPI code.
2. In **Setup > Plugins**, install then enable "PimpMyGLPI".

From the command line:

```bash
sudo -u www-data php bin/console plugin:install pimpmyglpi -u glpi
sudo -u www-data php bin/console plugin:activate pimpmyglpi
```

The plugin never writes in its own folder nor in the GLPI code. Settings are stored in the database, images and compiled files in `GLPI_PLUGIN_DOC_DIR/pimpmyglpi/` (`files/_plugins/pimpmyglpi/` by default, `/var/lib/glpi/_plugins/pimpmyglpi/` when `GLPI_VAR_DIR` is `/var/lib/glpi`). Only this data directory must be writable by the web server, as it already is for GLPI. The files are created with private permissions (`0640`, directories `0750`): as recommended by GLPI, run the console commands as the web server user (for example `sudo -u www-data php bin/console ...`). The theme is compiled on the first page after an install or an update.

## Update

1. Replace the `plugins/pimpmyglpi` folder.
2. In **Setup > Plugins**, click **Update**: the settings and the images are kept.
3. Clear the cache: `sudo -u www-data php bin/console cache:clear`.

From 1.1.x to 1.2.0, nothing changes on screen: the previous settings become the "Default" profile, used by every entity, and the login page settings become global settings. The images are moved to their new place on the first page after the update. One behavior changes on purpose: the application name no longer replaces "GLPI" in the footer of the notification e-mails, unless you turn on **Application name in the notifications**.

From 1.1.0 or older, apply the private permissions to the files already stored (adapt the path to your `GLPI_PLUGIN_DOC_DIR`):

```bash
find /var/lib/glpi/_plugins/pimpmyglpi -type f -exec chmod 0640 {} +
find /var/lib/glpi/_plugins/pimpmyglpi -type d -exec chmod 0750 {} +
```

## Configuration

<p align="center"><img src="docs/screenshots/configuration.png" alt="PimpMyGLPI configuration page: a visual identity profile with its Identity and Colors sections expanded" width="800"></p>

Open **Setup > Plugins > PimpMyGLPI > Configure** (URL: `/plugins/pimpmyglpi/config`). The pages require the update right on the general setup. On GLPI 12, they also require a recent re-authentication, like the other setup pages. They have two tabs:

- **Login page and features**: what is the same for everyone. The login page and the other access screens are shown before any entity is known. This tab also holds the forced palette, the resizable list columns, the application name in the notifications and the tools.
- **Visual identity profiles**: the list of the profiles. **Add** creates a profile from another one (or from the GLPI appearance); a profile can be duplicated and deleted, except the "Default" one.

The settings are grouped in sections, collapsed by default to keep the pages short: click the title of a section to expand it, or use **Expand all** / **Collapse all**. A required field left empty opens its section when saving.

<p align="center"><img src="docs/screenshots/profiles.png" alt="List of the visual identity profiles, with their preview and the entities that chose them" width="800"></p>

### Profiles and entities

In **Administration > Entities**, the **UI customization** tab of each entity ends with a **Visual identity (PimpMyGLPI)** section: choose the profile of the entity, or let it inherit the profile of its parent entity (the section shows which profile is in use). The root entity uses the "Default" profile unless you choose another one; its profile is also the one of the login page (favicon, tab title, colors, font).

Logged-in users see the profile of their active entity: switching entity switches the look. Deleting a profile sends its entities back to the inheritance.

<p align="center"><img src="docs/screenshots/helpdesk-home.png" alt="Helpdesk home page of an entity using a profile: custom menu colors, banner background image, illustrations hidden, white title and custom search bar text" width="800"></p>

### Login page

| Setting | Values |
|---------|--------|
| Logo | Light and dark background variants, size in pixels (empty: GLPI size), a logo for a single palette |
| Background | Image (cover, whole image, original size, tiled, stretched) and color |
| Login box | Nine positions, or a side panel on the full height of the page (left or right); GLPI, small, medium or large width; color, opacity and frosted glass; title and text colors |
| Texts | Title of the box (replaces "Login to your account"), a short message under it, a footer text shown above the GLPI copyright notice |

<p align="center"><img src="docs/screenshots/login-panel.png" alt="GLPI login page with the login box in a side panel, a custom title, message and footer, and an alert of the News plugin under the form" width="800"></p>

The same look applies to the password forgotten, session expired, login error and maintenance pages. On medium screens and phones, spacing is reduced so that the login form fits without scrolling.

### Resizable list columns

When the feature is on (default), every GLPI list has a button in its bar. It turns the adjustment on for the user: drag the border of a column to resize it, double-click it to fit the content. The reset button next to it restores the GLPI widths of the list. Widths are saved for each user and each list, and kept between sessions; sorting the list, changing page or filters keeps them. A list wider than the page scrolls horizontally.

<p align="center"><img src="docs/screenshots/list-columns.png" alt="List of computers with the column adjustment on: the borders of the columns can be dragged" width="800"></p>

### Images

Drop an image on its zone, or click the zone to browse. The preview, the type and the size are checked at once; the server checks everything again when the page is saved.

The recommended sizes are the ones of the GLPI logos. Larger images (2× or 3×) stay sharp on high-density screens, and any size is fitted in GLPI's boxes without being distorted.

| Image | Variants | GLPI format | Accepted files | Max size |
|-------|----------|-------------|----------------|----------|
| Favicon | — | 32 × 32 px or more, square | ICO, PNG, SVG | 512 KB |
| Main menu logo | Dark menu (light logo), light menu (dark logo) | 100 × 55 px | PNG, WebP, SVG, JPG | 2 MB |
| Collapsed menu logo | Dark menu, light menu | 53 × 53 px, square | PNG, WebP, SVG, JPG | 2 MB |
| Login page logo | Light background (dark logo), dark background (light logo) | 250 × 138 px | PNG, WebP, SVG, JPG | 2 MB |
| Login page background | — | 1920 × 1080 px | JPG, PNG, WebP | 8 MB |
| Helpdesk home page background | — | 1920 × 500 px | JPG, PNG, WebP | 8 MB |
| Font file | — | — | WOFF2, WOFF, TTF, OTF | 2 MB |

### Which variant is used

- **Menus:** every GLPI palette has a dark main menu, so the "dark menu" logos are used. When the main menu color set in the plugin is light, the "light menu" logos are used instead (GLPI's dark logos if none is set, and the page warns you).
- **Login page:** with a background image, its brightness (measured at upload) picks the logo; with a background color, its brightness does. With GLPI's own background, light palettes use the "light background" logo and dark palettes the "dark background" one. In a side panel, the logo is on the panel: the panel color decides.
- A missing variant falls back to the other one. Logos set for a single palette always take priority.

Images larger than 4096 px per side (10000 px for the background) are refused. The server upload limit (`upload_max_filesize`) also applies.

### Ready-made CSS

Under the **CSS rules** field, the **Ready-made CSS** buttons replace the content of the custom CSS with a complete theme:

| Theme | Light animation on the sides of every page | Next to the logos |
|-------|-------------------------|-------------------|
| Christmas | Glowing snowflakes swaying as they fall | Santa Claus |
| Halloween | A few bats and embers rising | A pumpkin in a witch hat |
| Easter | A few pastel eggs | A bunny with a painted egg |

The themes have no text and use no external file: the images are drawn in the CSS itself. They do not block any click, stay out of printed pages, and stop moving when the operating system asks for reduced motion. The decorations stay on the sides of the screen, leaving the middle free for work. A button only fills the field (its previous content is replaced): click **Save** to apply the theme, and empty the field to remove it.

### Example images

The plugin ships example images in the GLPI formats, in `public/examples/`, with their SVG sources in `public/examples/sources/`:

| File | Size | Use |
|------|------|-----|
| `logo-PimpMyGLPI-250-{black,grey,white}.png` | 250 × 138 | Login page, sharp main menu (white: dark backgrounds, black: light backgrounds) |
| `logo-PimpMyGLPI-100-{black,grey,white}.png` | 100 × 55 | Main menu |
| `logo-P-100-{black,grey,white}.png` | 53 × 53 | Collapsed menu |
| `favicon.ico` (16, 32, 48 px), `favicon.svg`, `apple-touch-icon.png` (180 px) | — | Favicon |
| `login-background.jpg` | 1920 × 1080 | Login page background |

The configuration page shows them, lets you download them, and applies them in one click.

## Security

- The configuration page requires the `config` update right, plus a re-authentication on GLPI 12. CSRF protection is handled by GLPI (form token on GLPI 11, request headers on GLPI 12).
- Stored images and compiled files are only readable by the web server user and its group (files `0640`, directories `0750`).
- Uploads are checked by their content, never by their name: real file type, size and dimensions. Everything is validated before anything is written.
- SVG files containing scripts, event handlers, external links, `javascript:` URLs, DTD or entities are refused. Images are also served with `X-Content-Type-Options: nosniff` and a sandboxing `Content-Security-Policy`, so an image opened on its own can never run code.
- Only the images registered by the plugin can be served: file names are built from a fixed list of slots, never from the request.
- The custom CSS is served as a stylesheet, never inlined in HTML. Texts shown by the page script (login title and message, footers, search bar text) are written by GLPI in escaped `<meta>` tags and inserted as text, never as HTML.
- Font files are checked by their content (WOFF2, WOFF, TrueType, OpenType signatures).
- Column widths: only the logged-in user can read and save their own widths; the values are bounded and checked on the server.
- The choice of a profile in an entity requires the general setup update right and access to the entity, like the GLPI "UI customization" tab.
- The plugin does not hide the GLPI copyright notice.

## Good to know

- The application name also changes the label of new two-factor authentication enrollments. Existing enrollments in authenticator apps keep their label.
- The application name is applied to the pages only: requests that may generate notifications (forms, AJAX calls, automatic actions, console) keep "GLPI", so the e-mails are not changed. **Application name in the notifications** uses the name of the "Default" profile in the e-mail footer instead.
- The title of the helpdesk home page and its illustrations stay chosen in GLPI (**Administration > Entities > Helpdesk home**); the profile changes the banner around them.
- When a palette is forced, the palette chosen in personal preferences is kept in the database but ignored.

## Uninstallation

**Setup > Plugins > Uninstall** deletes the settings, the profiles, the column widths, the images and the compiled files. Reinstalling without uninstalling first keeps everything.

## Structure

```
setup.php                              Declaration, prerequisites, init and hooks
hook.php                               Install / uninstall
logo.png                               Logo shown in Setup > Plugins and in the GLPI plugins catalog
src/Settings.php                       Global settings (login page, features) in the glpi_configs table, and validation
src/Profile.php                        A visual identity profile and its settings
src/ProfileRepository.php              Profiles, profile chosen by each entity, inheritance along the entity tree
src/Install.php                        Tables, update from 1.1 (previous settings become the "Default" profile)
src/ColorPresets.php                   Ready-made color sets
src/ColumnWidths.php                   Column widths of the lists, for each user
src/EntityTab.php                      Section of the entity "UI customization" tab, entity hooks
src/ImageSlots.php                     Replaceable images (and font) by scope, and their constraints
src/ImageStore.php                     Upload checks (type, size, safe SVG, fonts) and storage
src/ThemeCompiler.php                  Compiles the stylesheet of each profile and runtime.json
src/Runtime.php                        Applies the customization on every request
src/GlpiCompat.php                     GLPI 11 / 12 differences (CSRF, re-authentication)
src/Filesystem.php                     File operations (atomic writes, private permissions)
src/Scalar.php                         Typed reading of settings and runtime data
src/CssPresets.php                     Ready-made CSS of the configuration page
src/Controller/ConfigController.php    Login page and features, tools
src/Controller/ProfileController.php   Profiles: list, add, duplicate, edit, delete
src/Controller/EntityController.php    Saves the profile chosen by an entity
src/Controller/ColumnController.php    Reads and saves the column widths of the user
src/Controller/AssetController.php     Serves the stylesheets, the images and the fonts
templates/                             Configuration pages, entity section and shared macros
public/js/favicon.js                   Keeps the custom favicon only
public/js/ui.js                        Login texts, footer, helpdesk search text, resizable columns
public/js/config.js                    Drag and drop, ready-made colors and CSS on the configuration pages
public/css/config.css                  Configuration pages styles
public/css/ui.css                      Footer and resizable columns styles
public/examples/                       Example images and their SVG sources
resources/css-presets/                 Ready-made CSS themes
locales/                               Translations (en_GB, fr_FR) and pimpmyglpi.pot template
tests/Units/                           Unit tests (PHPUnit)
tests/Integration/                     Integration tests inside GLPI, on its test database (PHPUnit)
.github/workflows/                     Continuous integration on GLPI 11 and 12
docs/screenshots/                      Screenshots of this README
```

## Support the project

[![Buy me a beer](https://img.buymeacoffee.com/button-api/?text=Buy%20me%20a%20beer&emoji=%F0%9F%8D%BA&slug=lorentzjohan&button_colour=5F7FFF&font_colour=ffffff&font_family=Bree&outline_colour=000000&coffee_colour=FFDD00)](https://www.buymeacoffee.com/lorentzjohan)
