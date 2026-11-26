# TinyREX UI

Administration interface for public websites. Requires `menu_ui`. Works with Canvas when it is installed (no hard dependency).

## Features

| Switch (`tinyrex_ui.settings:features`) | Effect |
|---|---|
| `menu_scope` | Every menu has a scope: `public` (used by the site) or `system` (default). A **Scope** select in the menu form (permission `administer tinyrex menu scope`); the menu list shows public menus first and system menus in a closed details element; blocks of system menus are removed from the block library of the public (default) theme; a system menu rendered by the public theme loses its items and a warning is logged (safety net, whatever placed it: block, Canvas, Twig). |
| `canvas_allowlist` | Canvas components other than menus are enabled only if they belong to the default theme (`sdc.<theme>.*`) or are listed in `canvas.allowed_components`. Everything else, including components added later by new modules, is disabled. |
| `node_form_cleanup` | "Promoted to front page" and "Sticky at top of lists" are removed from node forms (they only serve the `/node` listing). |
| `environment_indicator` | A small badge with the environment name for users with the permission `view tinyrex environment indicator`. The environment comes from `$settings['tinyrex_environment']` in `settings.php` (`local`, `development`, `staging`, `production` or any name), or is `local` on DDEV. Nothing is shown when no environment is known. |
| `tools_admin_only` | The environment indicator and the ECA inspector (the "ECA events applied on this page" widget of the ECA UI module) are shown on administration pages only, never on the public pages of the site. The inspector markup is removed from the response (`EcaInspectorSubscriber`, right after ECA adds it) and its library is not loaded. Off: both follow their own rules again (the inspector on every page for users who may view ECA models). |
| `login_style` | With Gin Login: the log in, password reset, register and one-time login pages get a full-page background and the form sits in a frosted glass panel (rounded corners, margin all around); Gin Login's wallpaper is hidden. Same layout on every page: compact panel, one title size, same spacing between fields, full-width main buttons of equal height, centred secondary links; Gin colours (accent, focus) are unchanged. Fixed look (see below). CSS: `css/login.css`, library `tinyrex_ui/login`. |
| `media_preview` | Media fields in entity forms (content types, taxonomy terms, menu items…) show their previews at the image proportions and at a medium size, instead of Gin's square, which Claro's minimum height stretches into a blurry portrait. The "Media library" view mode of every media type uses the image style `tinyrex_media_preview` (scale to fit 600×600, WebP, no crop; created by the module, `config/optional`) for its thumbnail, without the label: changed at run time (`hook_entity_view_display_alter`), stored displays are untouched. CSS `css/media-preview.css` (library `tinyrex_ui/media_preview`) on the media library widget only; the media library dialog keeps its square grid. Clear the caches after switching it. |

The scope is stored on each menu as `third_party_settings.tinyrex_ui.scope`. A menu without it is a system menu.

### Login pages

Fixed look, independent of the site theme: these pages belong to the administration. White background with two large soft colour spots, one per corner, that wander a little around their corner and grow and shrink slowly on desktop (CSS animation on `transform` only; still on screens up to 800px and with `prefers-reduced-motion`); the form sits in a frosted glass panel. Without `backdrop-filter` support, or with `prefers-reduced-transparency`, the panel becomes opaque.

Gin colours (accent, focus) are not changed. All values are CSS custom properties on `body.gin-login` at the top of `css/login.css`.

Only the light version exists. Gin also has a dark appearance (*Appearance → Gin*: Light, Dark or Auto, which follows the operating system), applied with the class `gin--dark-mode` on `<html>`, also on the Gin Login pages. A dark version will override the same custom properties under `html.gin--dark-mode body.gin-login`.

### Canvas components

A single service, `Drupal\tinyrex_ui\CanvasComponentStatus`, enables or disables components:

- menu components (`block.system_menu_block.<menu>`), when `menu_scope` is on: enabled for public menus, disabled for system menus;
- other components, when `canvas_allowlist` is on: default theme components and `canvas.allowed_components`.

It runs on install, when a menu is saved, and on cache rebuild after Canvas (Canvas creates the components of new menus on rebuild, disabled). After editing `canvas.allowed_components`, run `drush cr`.

### Configuration

```sh
# Switch a feature off without uninstalling.
drush config:set tinyrex_ui.settings features.menu_scope false
# Set a menu scope without the form.
drush php:eval '\Drupal\system\Entity\Menu::load("footer")->setThirdPartySetting("tinyrex_ui", "scope", "public")->save();'
```

Responses that depend on `menu_scope` carry the `config:tinyrex_ui.settings` cache tag: switching it takes effect without a cache rebuild.

Production, in `settings.php`:

```php
$settings['tinyrex_environment'] = 'production';
```

## Translations

Italian strings ship in `translations/tinyrex_ui.it.po`. When the module is installed with Drush, import them with `drush locale:check && drush locale:update`.

## Install

`main` and `footer` are marked public (when they exist and have no scope yet), so they stay visible. Then the Canvas components are aligned.

## Uninstall

- The scope is removed from every menu; list, form and block library return to core; the safety net stops.
- **Stays**: Canvas components disabled by the module stay disabled (their status lives in Canvas configuration). Enable them again in *Appearance → Components* if needed.
