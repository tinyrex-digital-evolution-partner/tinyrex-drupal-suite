# TinyREX UI

Administration interface for public websites. Requires `menu_ui`. Works with Canvas when it is installed (no hard dependency).

## Features

| Switch (`tinyrex_ui.settings:features`) | Effect |
|---|---|
| `menu_scope` | Every menu has a scope: `public` (used by the site) or `system` (default). A **Scope** select in the menu form (permission `administer tinyrex menu scope`); the menu list shows public menus first and system menus in a closed details element; blocks of system menus are removed from the block library of the public (default) theme; a system menu rendered by the public theme loses its items and a warning is logged (safety net, whatever placed it: block, Canvas, Twig). |
| `canvas_allowlist` | Canvas components other than menus are enabled only if they belong to the default theme (`sdc.<theme>.*`) or are listed in `canvas.allowed_components`. Everything else, including components added later by new modules, is disabled. |
| `node_form_cleanup` | "Promoted to front page" and "Sticky at top of lists" are removed from node forms (they only serve the `/node` listing). |
| `environment_indicator` | A small badge with the environment name for users with the permission `view tinyrex environment indicator`. The environment comes from `$settings['tinyrex_environment']` in `settings.php` (`local`, `development`, `staging`, `production` or any name), or is `local` on DDEV. Nothing is shown when no environment is known. |

The scope is stored on each menu as `third_party_settings.tinyrex_ui.scope`. A menu without it is a system menu.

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
