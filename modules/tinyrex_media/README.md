# TinyREX Media

Files and images for public websites. Requires `file` and `image`.

## Features

| Switch (`tinyrex_media.settings:features`) | Effect |
|---|---|
| `random_filenames` | Every stored file gets a random name: `Foto Città 2026.JPG` → `a3f9c2e17b0d4e58.jpg`, in the same directory. Only the final extension is kept, lowercased. Images take the random name as file label too: the readable name is the media name. A new image media item whose name was not written by the editor is named after its **alternative text**, or after the original file name when there is no alt text. The media library proposes the original file name in the form. The original name is kept for 6 hours in the `tinyrex_media.upload_names` key/value collection, keyed by file UUID (the media library moves the file from `temporary://` on save). Other files (PDF…) keep the original name as label, because core uses it as the link text of downloads. Uploads (forms, media library, CKEditor, Canvas, REST, JSON:API) are renamed on upload; files created by code (scripts, migrations, `writeData`) when a file or image field references them (see below). |
| `webp_originals` | JPEG and PNG images are converted to WebP with `webp_quality`, the original is not kept; images larger than `max_resolution` are scaled down. Same moments as `random_filenames`. GIF (may be animated), SVG, AVIF and WebP are not converted (WebP is still scaled down). Transparency is kept. The EXIF orientation of JPEG photos is applied before re-encoding (GD ignores it and the new file has no EXIF). A file referenced by a field that does not accept `webp` is renamed and scaled, not converted. |
| `image_field_defaults` | New image fields are created without a field maximum resolution (the module scales images itself, see `max_resolution`), with `webp` among the allowed extensions when they accept JPEG or PNG (and `webp_originals` is on), and, where the alt field is enabled, `alt_field_required` from this module's settings. Only on creation: a value changed by hand later is kept. |
| `focal_position` | Twig filter `focal_position`: the focal point of an image (module `focal_point`) as a CSS `object-position`, see below. Without `focal_point` installed the filter gives nothing. |

Settings:

| Key | Default | Meaning |
|---|---|---|
| `max_resolution` | `2400x2400` | Images larger than this are scaled down by the module, uploaded or created by code, in the same write as the WebP conversion (one compression). **The larger original is not kept.** The image fields have no maximum resolution of their own: with one, core would scale first and save the JPEG at `system.image.gd:jpeg_quality` (75). A different value set on purpose on a field is kept, and core applies it. |
| `webp_quality` | `85` | WebP quality (1–100) of converted originals. Written with `imagewebp()` directly: the core GD toolkit passes its quality (`system.image.gd:jpeg_quality`) to JPEG only. |
| `alt_required` | `true` | Required alternative text, applied only to image fields that have the alt field enabled. |

Change a value or turn a feature off without uninstalling:

```sh
drush config:set tinyrex_media.settings max_resolution 3840x3840
drush config:set tinyrex_media.settings features.random_filenames false --input-format=yaml
drush config:set tinyrex_media.settings webp_quality 80
```

### Files created by code

The module acts when a content entity is saved and one of its file or image fields references a file that does not have a random name yet, or is still JPEG/PNG. The field stores the file ID, so changing the URI is safe. The file is moved, `hook_file_move` is invoked (image style derivatives are flushed), crops (focal point) are moved to the new URI and the image dimensions of every field that references the file are updated.

Left alone, because core or other code finds them by path:

- managed files that no field references (a login background, a logo set in a theme setting, module files);
- files referenced only by the media `thumbnail` field (oEmbed thumbnails). For an image media item the thumbnail is the source file, normalized through the source field;
- files in the media type icons directory (`media.settings:icon_base_uri`), shared by every document, video and audio item.

Code that keeps its own copy of the path after saving the referencing entity must read it again from the file (`$file->getFileUri()`).

### Known limits

- Files are changed on disk during the entity save: if the save is rolled back (exception in a transaction), the database points to the old file while the disk has the new one.
- Image dimensions are updated in the entity being saved. Other entities or old revisions that reference the same file keep the old width and height if the image was scaled down.
- GD drops colour profiles (for example Display P3 from phones): colours may shift slightly. Image style derivatives already had the same behaviour.
- The upload widget no longer shows "images larger than … will be resized", because the fields have no maximum resolution.
- Scaling an animated GIF or WebP keeps only the first frame (as core did with the field maximum resolution).

### Notes

- Security: the random name is set before the core security check, which then sees only the random name. `test.php.jpg` is stored as `<random>.jpg` (nothing executable left in the name); `test.php` is still rejected when `php` is not an allowed extension.
- Downloads: public files are served by the web server, so visitors download them with the random name (for example a PDF).
- SVG fields: the toolkit does not resize SVG files, so `max_resolution` has no effect on them.

### Focal point in CSS: `focal_position`

Image styles with a focal point crop cut the file to one fixed proportion. A component that shows the whole image resized (for example the `srcset` of Canvas) and cropped by CSS (`object-fit: cover`) to a frame whose shape changes with the screen cannot use them: CSS crops around the center. The filter gives the focal point set on the media as `x% y%`, so the CSS crop keeps it in view.

```twig
{% set focal = src|focal_position(width, height) %}
<img src="{{ src }}" class="object-cover"{% if focal %} style="object-position: {{ focal }}"{% endif %}>
```

- `src`: a stream wrapper URI or the URL of a public file, also of an image style derivative (query string allowed). `width` and `height`: size of the original image.
- Gives NULL when the image has no focal point or it is at the center, when `focal_point` is not installed or the switch is off: the markup stays as without the filter.
- Cache: the element gets the tags of the crop, `crop_list` (focal point set for the first time) and `config:tinyrex_media.settings`. Moving the focal point updates the cached pages.
- The file sent is the whole image: the filter chooses what stays in view, it does not crop or zoom.

## By media type

| Media type | Random name | Scaled / WebP | File label | Media name (new item, no name written) |
|---|---|---|---|---|
| Image (JPEG, PNG, GIF, WebP) | yes | yes (GIF and WebP scaled, not converted) | random name | alt text, else original file name |
| SVG | yes | no | random name | alt text, else original file name |
| Document, video file, audio | yes | no | original name (link text of downloads) | original file name |
| Remote video (oEmbed) | no file of its own; thumbnail not touched | no | — | core (video title) |

## Constraint: file extensions of referenced media

`TinyrexMediaFileExtension` limits a media reference field to media whose source file has one of the given extensions, e.g. a "Document" media type that accepts many formats, used on one field for PDF only. Media without a source file (remote videos) pass. Add it to a field in code:

```php
#[Hook('entity_bundle_field_info_alter')]
public function entityBundleFieldInfoAlter(array &$fields, EntityTypeInterface $entity_type, string $bundle): void {
  if ($entity_type->id() === 'node' && $bundle === 'article' && isset($fields['field_files'])) {
    $fields['field_files']->addConstraint('TinyrexMediaFileExtension', ['extensions' => 'pdf']);
  }
}
```

The check runs when the entity is saved: the media library still lets the editor upload any format of the media type.

## Updates

- `tinyrex_media_post_update_webp_originals`: adds `features.webp_originals` and `webp_quality`.
- `tinyrex_media_post_update_image_labels`: sets the label of stored images with a random name to that name.
- `tinyrex_media_post_update_image_fields_webp`: adds `webp` to the allowed extensions of existing image fields that accept JPEG or PNG.
- `tinyrex_media_post_update_scale_in_module`: removes the field maximum resolution this module had set (`2400x2400`).
- `tinyrex_media_post_update_focal_position`: adds `features.focal_position`.

## Install

`hook_install` aligns the existing image fields: no module maximum resolution, `webp` where JPEG or PNG are accepted, `alt_field_required` where the alt field is enabled. Images already uploaded are not scaled or converted.

## Uninstall

- New files keep their original name and format again.
- The `focal_position` filter no longer exists: templates that use it must be changed before uninstalling, or Twig fails with an unknown filter.
- **Stays**: files already uploaded keep their random names (URLs keep working); images already scaled down or converted to WebP stay so; `webp` and `alt_field_required` written on image fields stay, because they are core field settings. Remove them by hand in each field's settings if needed.
