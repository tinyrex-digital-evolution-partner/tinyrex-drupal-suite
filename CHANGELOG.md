# Changelog

All notable changes to the TinyREX suite are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [0.2.0] - 2026-12-23

### Added
- `tinyrex_media`: switch `focal_position` (on) and Twig filter `focal_position`: the focal point of an image (module `focal_point`) as a CSS `object-position`, for images cropped by CSS (`object-fit: cover`) in frames of any shape. NULL at the center, without `focal_point` or with the switch off. Post update `tinyrex_media_post_update_focal_position`.

### Fixed
- `tinyrex_media` README: the example that turns a feature off needs `--input-format=yaml`, otherwise Drush stores the string `false` and the feature stays on.

## [0.1.0] - 2026-12-15

First release from the dedicated repository (extracted with `git subtree split`, history kept). Installed with Composer as `tinyrex/tinyrex` in `web/modules/contrib/tinyrex`.

### Changed
- `tinyrex_media`, `tinyrex_ui`: the `interface translation server pattern` points to `modules/contrib/tinyrex/...`, the Composer install path.

### Fixed
- `tinyrex_ui`: Canvas components were synced (and saved) on menu insert/update also during a config import, while the components themselves were being imported. Menus being synced are now skipped; the cache rebuild after the import (`drush deploy`) syncs the components. Every status change is logged.
- `tinyrex_ui`: the image style `tinyrex_media_preview` has an enforced dependency on the module, so it is removed with it.
- `tinyrex_media`: the shared media type icon (`media-icons/generic/generic.png`) was converted when a document was saved, through the media `thumbnail` field: core finds it by path, so new documents would get a missing thumbnail. The `thumbnail` field no longer starts the normalization (also protects oEmbed thumbnails) and files in `media.settings:icon_base_uri` are never touched.
- `tinyrex_media`: large JPEG uploads were compressed twice (core scaled them for the field maximum resolution and saved them at JPEG quality 75, then the module converted them). The module now scales images itself in the WebP write; the field maximum resolution it had set is removed (post update `tinyrex_media_post_update_scale_in_module`). GIF images are scaled by the module too.
- `tinyrex_media`: EXIF orientation applied before converting JPEG photos (portrait photos from phones were rotated). Files created by code are also normalized in every translation of the entity; only file and image fields are read. A file referenced by a field that does not accept WebP is not converted. A partial file is removed when writing fails.
- `tinyrex_media`: image fields that accept JPEG or PNG get `webp` among the allowed extensions (new fields, and existing ones with post update `tinyrex_media_post_update_image_fields_webp`), otherwise converted files would fail the entity validation.

### Added
- `tinyrex_ui`: switch `media_preview` (on): media field previews in entity forms at the image proportions and at a medium size (image style `tinyrex_media_preview`, 600×600 uncropped), instead of a 220px square stretched to a blurry portrait by Gin and Claro together; label of the thumbnail hidden (post update `tinyrex_ui_post_update_media_preview`).
- `tinyrex_ui`: switch `tools_admin_only` (on): the environment indicator and the ECA inspector are shown on administration pages only, not on the public pages (post update `tinyrex_ui_post_update_tools_admin_only`).
- `tinyrex_media`: switch `webp_originals` and setting `webp_quality` (85): JPEG and PNG originals converted to WebP, images above `max_resolution` scaled down (post update `tinyrex_media_post_update_webp_originals`).

### Changed
- `tinyrex_media`: random names, scaling and WebP conversion also apply to files created by code, when a file or image field references them (`FileNormalizer`, `hook_entity_presave`). Unreferenced files are not touched.
- `tinyrex_media`: images take the random name as file label; a new image media item without a name written by the editor is named after its alt text, or the original file name (`media_create`/`media_presave`; original name kept by file UUID, because the media library moves files from `temporary://`). Other files keep a readable label (download link text). Post update `tinyrex_media_post_update_image_labels` aligns stored images.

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
