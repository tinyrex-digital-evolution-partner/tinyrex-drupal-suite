# Changelog

All notable changes to the TinyREX suite are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- `tinyrex_ui`: switch `login_style`, full-page background and frosted glass panel on the Gin Login pages (post update `tinyrex_ui_post_update_login_style`). Fixed light look (white background, large soft colour spots), independent of the site theme; a dark version for Gin's dark appearance is planned. Uniform form layout on every page: compact panel (440px, 540px on desktop), one title size, same spacing between fields, full-width main buttons of equal height, centred secondary links. Slowly moving background spots on desktop (off on mobile and with reduced motion). Gin colours unchanged.

### Fixed
- `tinyrex_ui`: the administration sidebar (core Navigation) lost its menu items on public pages. Its `navigation_menu` theme hook has `menu` as base hook, so the system-menu safety net in `preprocess_menu` emptied it. Navigation renders are now skipped.

### Changed
- `tinyrex_core`: term pages are no longer handled by the module; they are left to Rabbit Hole (`rh_taxonomy`), configured per vocabulary. The switch `taxonomy_term_404` is replaced by `taxonomy_term_feed_404`: 404 on the RSS feed of taxonomy terms. The vocabulary setting `public_pages` is removed (post update `tinyrex_core_post_update_term_feed_404`).
- Recipe `tinyrex_base`: installs Rabbit Hole (`rabbit_hole`, `rh_node`, `rh_taxonomy`) and enables it for nodes and taxonomy terms. `drupal/rabbit_hole` added to `composer.json`.

### Added
- `tinyrex_core`: 404 on the deprecated `/filter/tips` routes.
- `tinyrex_core`: `/login` redirects (302) to the user login form in the current language, switch `login_redirect` (post update `tinyrex_core_post_update_login_redirect`).
- `tinyrex_locale`: 301 from `/` to the default language front page (moved from a site module); 302 from untranslated nodes and Canvas pages to the front page of the current language.
- `tinyrex_media`: random file names on upload with a readable file label; default maximum resolution and required alt text for image fields.
- `tinyrex_ui`: public/system scope for menus (form select, split menu list, block library filter, render safety net); single Canvas component status service with an allowlist; promote/sticky removed from node forms; environment indicator.
- Recipe `tinyrex_base`.
- Feature switches in `<module>.settings:features` for every feature.
