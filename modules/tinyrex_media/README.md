# TinyREX Media

Files and images for public websites. Requires `file` and `image`.

## Features

| Switch (`tinyrex_media.settings:features`) | Effect |
|---|---|
| `random_filenames` | Every file uploaded through the core upload handler (forms, media library, Canvas, REST, JSON:API) is stored with a random name: `Foto Città 2026.JPG` → `a3f9c2e17b0d4e58.jpg`. Only the final extension is kept, lowercased. The original name (as cleaned by core) stays as the file label, so media names remain readable. Files created by code (migrations, `file_save_data`) are not renamed. |
| `image_field_defaults` | New image fields are created with `max_resolution` and, where the alt field is enabled, `alt_field_required` from this module's settings. Only on creation: a value changed by hand later is kept. |

Settings:

| Key | Default | Meaning |
|---|---|---|
| `max_resolution` | `2400x2400` | Uploaded images larger than this are scaled down on upload. **The larger original is not kept.** |
| `alt_required` | `true` | Required alternative text, applied only to image fields that have the alt field enabled. |

Change a value or turn a feature off without uninstalling:

```sh
drush config:set tinyrex_media.settings max_resolution 3840x3840
drush config:set tinyrex_media.settings features.random_filenames false
```

### Notes

- Security: the random name is set before the core security check, which then sees only the random name. `test.php.jpg` is stored as `<random>.jpg` (nothing executable left in the name); `test.php` is still rejected when `php` is not an allowed extension.
- Downloads: public files are served by the web server, so visitors download them with the random name (for example a PDF).
- SVG fields: the toolkit does not resize SVG files, so `max_resolution` has no effect on them.

## Install

`hook_install` aligns the existing image fields: `max_resolution` on all of them, `alt_field_required` where the alt field is enabled. Images already uploaded are not resized.

## Uninstall

- New uploads keep their original name again.
- **Stays**: files already uploaded keep their random names (URLs keep working); images already scaled down stay scaled down; `max_resolution` and `alt_field_required` written on image fields stay, because they are core field settings. Remove them by hand in each field's settings if needed.
