# TinyREX suite

Reusable Drupal 11 modules and recipes that adapt Drupal to public websites built by TinyREX.

The suite is incubated inside a site repository and will move to its own repository at tag `1.0.0`
or when a second site uses it, whichever comes first (`git subtree split`). After the extraction it
is installed with Composer as `tinyrex/tinyrex` and never edited in place.

## Modules

| Module | Purpose |
|---|---|
| `tinyrex_core` | Base of the suite. Public site clean-up: 404 on taxonomy term feeds and `/filter/tips`; `/login` short-cut to the login form. Term pages are left to Rabbit Hole. |
| `tinyrex_locale` | Multilingual: front page redirect to the default language, untranslated pages redirect to the language front page. |
| `tinyrex_media` | Files and images: random file names, scaling and WebP conversion of originals (uploads and files created by code), image field defaults (max resolution, required alt). |
| `tinyrex_ui` | Administration interface: menu scope (public/system), Canvas component allowlist, node form clean-up, environment indicator, look of the login pages. |

Each module documents its features, configuration and uninstall behaviour in its own README.

## Recipes

| Recipe | Purpose |
|---|---|
| `recipes/tinyrex_base` | Installs `tinyrex_core`, `tinyrex_media`, `tinyrex_ui` and Rabbit Hole (nodes and taxonomy terms), and marks the `main` and `footer` menus as public. |

Apply with `drush recipe <path-to>/recipes/tinyrex_base`. Recipes in this folder can only include
sibling recipes or core recipes.

## Conventions

- Generic code only: no site names, no site values in code. Site values live in configuration or recipes.
- Every feature has a switch in `<module>.settings:features.<feature>` (default `TRUE`). A switch stops
  the feature; it does not undo what the feature already wrote.
- Responses that depend on a switch carry the `config:<module>.settings` cache tag.
- Strings in code are English; Italian translations ship in `translations/<module>.it.po`.
- See the changelog in `CHANGELOG.md`.
