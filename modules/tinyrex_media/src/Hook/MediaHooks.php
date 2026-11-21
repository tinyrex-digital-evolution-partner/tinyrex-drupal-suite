<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\TranslatableInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\field\FieldConfigInterface;
use Drupal\media\MediaInterface;
use Drupal\media\Plugin\media\Source\File;
use Drupal\file\FileInterface;
use Drupal\tinyrex_media\FileNormalizer;
use Drupal\tinyrex_media\ImageFieldDefaults;
use Drupal\tinyrex_media\UploadedFilenameRegistry;

/**
 * Hook implementations for TinyREX Media.
 */
final class MediaHooks {

  /**
   * Entity types never scanned for file references.
   */
  private const SKIPPED_ENTITY_TYPES = ['file', 'crop'];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ImageFieldDefaults $imageFieldDefaults,
    private readonly UploadedFilenameRegistry $registry,
    private readonly FileNormalizer $normalizer,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_presave() for field_config.
   *
   * Only on creation: a later save must keep a value changed by hand.
   */
  #[Hook('field_config_presave')]
  public function fieldConfigPresave(FieldConfigInterface $field): void {
    if (!$field->isNew() || $field->isSyncing()) {
      return;
    }
    if (!$this->configFactory->get('tinyrex_media.settings')->get('features.image_field_defaults')) {
      return;
    }
    $this->imageFieldDefaults->apply($field);
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for file.
   *
   * Uploads: scales and converts the image, renamed on upload. The uploader
   * works with the returned file object, so changing its URI here is safe.
   * Images take the random name as label, other files the original name. The
   * original name is kept for the media name.
   */
  #[Hook('file_presave')]
  public function filePresave(FileInterface $file): void {
    if (!$file->isNew()) {
      return;
    }
    $original = $this->registry->pull(basename($file->getFileUri()));
    if ($original === NULL) {
      return;
    }
    $file->setFilename($original);
    $this->normalizer->normalize($file, FALSE);
    $this->normalizer->applyLabel($file);
    $this->registry->keep($file->uuid(), $original);
  }

  /**
   * Implements hook_ENTITY_TYPE_create() for media.
   *
   * The media library proposes the file label as name, which for images is
   * the random name: the original name of the upload is proposed instead.
   */
  #[Hook('media_create')]
  public function mediaCreate(MediaInterface $media): void {
    $file = $this->sourceFile($media);
    if ($file === NULL || !$this->hasAutomaticName($media, $file)) {
      return;
    }
    $original = $this->registry->originalFor($file->uuid());
    if ($original !== NULL) {
      $media->setName($original);
    }
  }

  /**
   * Implements hook_ENTITY_TYPE_presave() for media.
   *
   * A new media item whose name was not written by the editor (empty, the
   * file label or the original name of the upload) is named after the
   * alternative text of its image, so it can be found in the media library.
   * Without alternative text, the original name of the upload is used.
   */
  #[Hook('media_presave')]
  public function mediaPresave(MediaInterface $media): void {
    if (!$media->isNew()) {
      return;
    }
    $file = $this->sourceFile($media);
    if ($file === NULL || !$this->hasAutomaticName($media, $file)) {
      return;
    }
    $source_field = $media->getSource()->getConfiguration()['source_field'];
    $alt = trim((string) ($media->get($source_field)->alt ?? ''));
    $name = $alt !== '' ? $alt : $this->registry->originalFor($file->uuid());
    if ($name !== NULL && $name !== '') {
      $media->setName(mb_substr($name, 0, 255));
    }
  }

  /**
   * Returns the file of a media item with a file-based source.
   */
  private function sourceFile(MediaInterface $media): ?FileInterface {
    $source = $media->getSource();
    if (!$source instanceof File) {
      return NULL;
    }
    $file = $media->get($source->getConfiguration()['source_field'])->entity;
    return $file instanceof FileInterface ? $file : NULL;
  }

  /**
   * Whether the media name was set automatically, not by the editor.
   */
  private function hasAutomaticName(MediaInterface $media, FileInterface $file): bool {
    $name = trim((string) $media->get('name')->value);
    return $name === ''
      || $name === $file->getFilename()
      || $name === basename($file->getFileUri())
      || $name === $this->registry->originalFor($file->uuid())
      || (bool) preg_match('/^[0-9a-f]{16}(_\d+)?(\.[a-z0-9]+)?$/', $name);
  }

  /**
   * Implements hook_entity_presave().
   *
   * Files created by code (scripts, migrations): normalized when a file or
   * image field references them. The field stores the file ID, not the path,
   * so the new URI is safe. Files nothing references (logos, module files)
   * and files referenced only as media thumbnail are left alone, because
   * other code points to them by path.
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    if (!$entity instanceof ContentEntityInterface || in_array($entity->getEntityTypeId(), self::SKIPPED_ENTITY_TYPES, TRUE)) {
      return;
    }
    $field_names = [];
    foreach ($entity->getFieldDefinitions() as $name => $definition) {
      if (in_array($definition->getType(), ['file', 'image'], TRUE)) {
        $field_names[] = $name;
      }
    }
    if ($field_names === []) {
      return;
    }
    // Every translation, since translatable fields reference their own files.
    $translations = [$entity];
    if ($entity instanceof TranslatableInterface) {
      $translations = [];
      foreach (array_keys($entity->getTranslationLanguages()) as $langcode) {
        $translations[] = $entity->getTranslation($langcode);
      }
    }
    // Several fields may reference the same file (a media item's source field
    // and its thumbnail): normalize each file once, then update every image
    // item that references it.
    //
    // The media thumbnail never starts it: core finds thumbnails by path (the
    // shared media type icons, the oEmbed thumbnails). For an image media item
    // the thumbnail is the source file, normalized through the source field.
    $items_by_file = [];
    $wanted = [];
    $is_media = $entity->getEntityTypeId() === 'media';
    foreach ($translations as $translation) {
      foreach ($field_names as $name) {
        foreach ($translation->get($name) as $item) {
          if ($item->entity instanceof FileInterface) {
            $fid = $item->entity->id();
            $items_by_file[$fid][] = $item;
            if (!$is_media || $name !== 'thumbnail') {
              $wanted[$fid] = TRUE;
            }
          }
        }
      }
    }
    foreach (array_intersect_key($items_by_file, $wanted) as $items) {
      $file = $items[0]->entity;
      // Convert only if every field that references the file accepts WebP,
      // or the entity would no longer validate.
      $allow_webp = TRUE;
      foreach ($items as $item) {
        $extensions = (string) $item->getFieldDefinition()->getSetting('file_extensions');
        if ($extensions !== '' && !in_array('webp', explode(' ', strtolower($extensions)), TRUE)) {
          $allow_webp = FALSE;
        }
      }
      if (!$this->normalizer->needsNormalizing($file, $allow_webp)) {
        continue;
      }
      $size = $this->normalizer->normalize($file, TRUE, $allow_webp);
      if ($size === NULL) {
        continue;
      }
      foreach ($items as $item) {
        if ($item->getFieldDefinition()->getType() === 'image') {
          $item->set('width', $size['width']);
          $item->set('height', $size['height']);
        }
      }
    }
  }

}
