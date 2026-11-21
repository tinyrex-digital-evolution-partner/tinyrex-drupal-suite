<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Image\ImageFactory;
use Drupal\Core\Image\ImageInterface;
use Drupal\Core\StreamWrapper\StreamWrapperInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\file\FileInterface;
use Drupal\system\Plugin\ImageToolkit\GDToolkit;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gives every stored file the same treatment, whoever created it.
 *
 * - Random name: 16 hexadecimal characters, in the same directory. Images
 *   get it as label too; other files keep a readable label.
 * - Images larger than the maximum resolution are scaled down.
 * - JPEG and PNG images are converted to WebP with the configured quality,
 *   after applying the EXIF orientation.
 *
 * Each step has its own switch in tinyrex_media.settings:features.
 */
final class FileNormalizer {

  /**
   * A random name as written by this module, with the "_N" core may append.
   */
  private const RANDOM_NAME = '/^[0-9a-f]{16}(_\d+)?(\.[a-z0-9]+)?$/';

  /**
   * Image types converted to WebP. GIF is left alone: it may be animated.
   */
  private const CONVERTIBLE = ['image/jpeg', 'image/png'];

  /**
   * Image types that can be scaled down.
   *
   * An animated GIF or WebP keeps only its first frame, as with the core field
   * maximum resolution.
   */
  private const RASTER = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly ImageFactory $imageFactory,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly StreamWrapperManagerInterface $streamWrapperManager,
    #[Autowire(service: 'logger.channel.file')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Whether the file still needs the treatment.
   *
   * Cheap check on the name and MIME type: run before every save of an entity
   * that references the file.
   */
  public function needsNormalizing(FileInterface $file, bool $allow_webp = TRUE): bool {
    if ($this->isProtected($file->getFileUri())) {
      return FALSE;
    }
    $features = (array) $this->configFactory->get('tinyrex_media.settings')->get('features');
    if (!empty($features['random_filenames']) && !preg_match(self::RANDOM_NAME, basename($file->getFileUri()))) {
      return TRUE;
    }
    return $allow_webp && !empty($features['webp_originals']) && in_array($file->getMimeType(), self::CONVERTIBLE, TRUE);
  }

  /**
   * Renames, scales down and converts the file.
   *
   * @param \Drupal\file\FileInterface $file
   *   The file. Its URI, MIME type, size and label are updated.
   * @param bool $save
   *   Whether to save the file entity. FALSE when called from its presave.
   * @param bool $allow_webp
   *   FALSE when a field that references the file does not accept WebP: the
   *   image is then renamed and scaled, not converted.
   *
   * @return array{width: int, height: int}|null
   *   The image dimensions when the file is an image and something changed,
   *   NULL otherwise.
   */
  public function normalize(FileInterface $file, bool $save = TRUE, bool $allow_webp = TRUE): ?array {
    $source = $file->getFileUri();
    if (!$this->isLocal($source) || $this->isProtected($source) || !file_exists($source)) {
      return NULL;
    }
    $settings = $this->configFactory->get('tinyrex_media.settings');
    $features = (array) $settings->get('features');
    $mime = (string) $file->getMimeType();

    $image = NULL;
    $convert = FALSE;
    $scale = NULL;
    $rotated = FALSE;
    if (in_array($mime, self::RASTER, TRUE)) {
      $image = $this->imageFactory->get($source);
      if (!$image->isValid()) {
        $image = NULL;
      }
      else {
        $convert = $allow_webp && !empty($features['webp_originals']) && in_array($image->getMimeType(), self::CONVERTIBLE, TRUE);
        // Re-encoding drops the EXIF data: apply the orientation first, or
        // portrait photos from phones end up rotated.
        $rotated = ($convert || $image->getMimeType() === 'image/jpeg') && $this->applyExifOrientation($image, $source);
        $scale = $this->scaleTarget($image->getWidth(), $image->getHeight(), (string) $settings->get('max_resolution'));
      }
    }

    $name = basename($source);
    $rename = !empty($features['random_filenames']) && !preg_match(self::RANDOM_NAME, $name);
    if (!$rename && !$convert && !$rotated && $scale === NULL) {
      return NULL;
    }

    $extension = $convert ? 'webp' : mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $stem = $rename ? bin2hex(random_bytes(8)) : pathinfo($name, PATHINFO_FILENAME);
    $directory = $this->fileSystem->dirname($source);
    $destination = $this->fileSystem->getDestinationFilename(
      $directory . '/' . $stem . ($extension === '' ? '' : '.' . $extension),
      FileExists::Rename,
    );
    if ($destination === FALSE) {
      return NULL;
    }

    if ($image !== NULL && ($convert || $rotated || $scale !== NULL)) {
      if ($scale !== NULL) {
        $image->scale($scale[0], $scale[1]);
      }
      if (!$this->writeImage($image, $destination, $convert)) {
        $this->logger->error('TinyREX Media could not write %destination from %source.', [
          '%destination' => $destination,
          '%source' => $source,
        ]);
        if ($destination !== $source && file_exists($destination)) {
          $this->fileSystem->delete($destination);
        }
        return NULL;
      }
      if ($destination !== $source) {
        $this->fileSystem->delete($source);
      }
    }
    elseif ($destination !== $source) {
      $this->fileSystem->move($source, $destination);
    }

    $original = $file->isNew() ? NULL : clone $file;
    $file->setFileUri($destination);
    if ($convert) {
      $file->setMimeType('image/webp');
    }
    $this->applyLabel($file);
    clearstatcache(TRUE, $destination);
    $file->setSize((int) filesize($destination));

    if ($save) {
      $file->save();
    }
    if ($original !== NULL) {
      $original->setFileUri($source);
      $this->moduleHandler->invokeAll('file_move', [$file, $original]);
      $this->moveCrops($source, $destination);
    }

    if ($image === NULL) {
      return NULL;
    }
    return ['width' => $image->getWidth(), 'height' => $image->getHeight()];
  }

  /**
   * Sets the label of an image to its stored (random) name.
   *
   * The readable name lives in the media name. Other files keep a readable
   * label: core shows it as the link text of file downloads.
   */
  public function applyLabel(FileInterface $file): void {
    if (str_starts_with((string) $file->getMimeType(), 'image/')) {
      $file->setFilename(basename($file->getFileUri()));
    }
  }

  /**
   * Rotates and flips a JPEG as its EXIF orientation says.
   *
   * GD ignores the orientation tag. Only with the GD toolkit and the exif
   * extension; otherwise the image is left as it is.
   *
   * @return bool
   *   TRUE if the image was changed.
   */
  private function applyExifOrientation(ImageInterface $image, string $source): bool {
    $toolkit = $image->getToolkit();
    if (!$toolkit instanceof GDToolkit || $image->getMimeType() !== 'image/jpeg' || !function_exists('exif_read_data')) {
      return FALSE;
    }
    $path = $this->fileSystem->realpath($source);
    $exif = $path !== FALSE ? @exif_read_data($path) : FALSE;
    $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    if ($orientation < 2 || $orientation > 8) {
      return FALSE;
    }
    $resource = $toolkit->getImage();
    if (in_array($orientation, [2, 7], TRUE)) {
      imageflip($resource, IMG_FLIP_HORIZONTAL);
    }
    if (in_array($orientation, [4, 5], TRUE)) {
      imageflip($resource, IMG_FLIP_VERTICAL);
    }
    // imagerotate() turns counterclockwise.
    $angle = match ($orientation) {
      3 => 180,
      5, 6, 7 => -90,
      8 => 90,
      default => 0,
    };
    if ($angle !== 0) {
      $rotated = imagerotate($resource, $angle, 0);
      if ($rotated === FALSE) {
        return FALSE;
      }
      $toolkit->setImage($rotated);
    }
    return TRUE;
  }

  /**
   * Returns the scaled size when the image is larger than the maximum.
   *
   * @return array{0: int, 1: int}|null
   *   Width and height, or NULL when the image already fits.
   */
  private function scaleTarget(int $width, int $height, string $max_resolution): ?array {
    if (!preg_match('/^(\d+)x(\d+)$/', $max_resolution, $matches)) {
      return NULL;
    }
    [$max_width, $max_height] = [(int) $matches[1], (int) $matches[2]];
    if ($width <= $max_width && $height <= $max_height) {
      return NULL;
    }
    $ratio = min($max_width / $width, $max_height / $height);
    return [max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio))];
  }

  /**
   * Writes the image, as WebP with the configured quality when converting.
   *
   * The core GD toolkit passes a quality only to JPEG: WebP is written with
   * imagewebp() directly so that webp_quality applies.
   */
  private function writeImage(ImageInterface $image, string $destination, bool $convert): bool {
    if (!$convert) {
      return $image->save($destination);
    }
    $toolkit = $image->getToolkit();
    if ($toolkit instanceof GDToolkit && function_exists('imagewebp')) {
      $quality = (int) $this->configFactory->get('tinyrex_media.settings')->get('webp_quality');
      $resource = $toolkit->getImage();
      imagepalettetotruecolor($resource);
      imagealphablending($resource, FALSE);
      imagesavealpha($resource, TRUE);
      $path = $this->fileSystem->realpath($destination);
      return $path !== FALSE && imagewebp($resource, $path, $quality);
    }
    return $image->convert('webp') && $image->save($destination);
  }

  /**
   * Points the crops (focal point) of the old URI to the new one.
   */
  private function moveCrops(string $source, string $destination): void {
    if (!$this->entityTypeManager->hasDefinition('crop')) {
      return;
    }
    $storage = $this->entityTypeManager->getStorage('crop');
    foreach ($storage->loadByProperties(['uri' => $source]) as $crop) {
      $crop->set('uri', $destination)->save();
    }
  }

  /**
   * Whether the file lives where core finds it by path: never touched.
   *
   * The media type icons (media.settings:icon_base_uri) are shared by every
   * media item without a thumbnail of its own.
   */
  private function isProtected(string $uri): bool {
    $icons = (string) $this->configFactory->get('media.settings')->get('icon_base_uri');
    return $icons !== '' && str_starts_with($uri, rtrim($icons, '/') . '/');
  }

  /**
   * Whether the URI is on a local, writable stream (public, private).
   */
  private function isLocal(string $uri): bool {
    $scheme = StreamWrapperManager::getScheme($uri);
    if ($scheme === FALSE || $scheme === 'temporary') {
      return FALSE;
    }
    $local = $this->streamWrapperManager->getWrappers(StreamWrapperInterface::LOCAL_NORMAL);
    return isset($local[$scheme]);
  }

}
