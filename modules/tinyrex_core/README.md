# TinyREX Core

Base module of the TinyREX suite. It removes default Drupal pages that a public website does not need.

## Features

| Switch (`tinyrex_core.settings:features`) | Effect |
|---|---|
| `taxonomy_term_feed_404` | The RSS feed of taxonomy terms (`/taxonomy/term/N/feed`, core view `taxonomy_term`, display `feed_1`) returns 404. |
| `filter_tips_404` | `/filter/tips` and `/filter/tips/{format}` return 404. These routes are deprecated in Drupal 11.4 and removed in Drupal 12; this feature can be dropped then. |

Taxonomy term pages (`/taxonomy/term/N`) are **not** handled here: use Rabbit Hole (`rh_taxonomy`), configured
per vocabulary. The `tinyrex_base` recipe installs it. Every new vocabulary must be configured in Rabbit Hole,
otherwise its term pages stay public.

Turn a feature off without uninstalling:

```sh
drush php:eval '\Drupal::configFactory()->getEditable("tinyrex_core.settings")->set("features.taxonomy_term_feed_404", FALSE)->save();'
```

Do not use `drush config:set ... false`: it stores the string `"false"`, which is truthy.

The 404 responses carry the `config:tinyrex_core.settings` cache tag, so a switch takes effect without a cache rebuild.

## Uninstall

Everything returns to Drupal defaults: the module only acts on requests.
