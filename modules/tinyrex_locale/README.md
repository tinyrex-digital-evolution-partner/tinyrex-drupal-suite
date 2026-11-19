# TinyREX Locale

Multilingual behaviour for public websites. Requires `language`.

## Features

| Switch (`tinyrex_locale.settings:features`) | Effect |
|---|---|
| `front_page_redirect` | `/` answers 301 to the front page of the default language (for example `/it`), keeping the query string. GET/HEAD only. Does nothing when the default language has no URL prefix. |
| `untranslated_redirect` | A node or Canvas page opened in a language it is not translated into answers 302 to the front page of that language (for example `/en/node/5` → `/en`). Only `entity.node.canonical` and `entity.canvas_page.canonical`; never the front page itself; language-neutral entities are left alone. An existing but unpublished translation keeps the 403 of core. |

Turn a feature off without uninstalling:

```sh
drush config:set tinyrex_locale.settings features.untranslated_redirect false
```

Redirects carry the `config:tinyrex_locale.settings` cache tag, and the untranslated redirect also carries the entity cache tag, so a switch or a new translation takes effect without a cache rebuild.

## Uninstall

Everything returns to Drupal defaults: the module only acts on requests and does not change content, translations or menus. Browsers that already saw the 301 from `/` may keep following it for a while; the target page still exists.
