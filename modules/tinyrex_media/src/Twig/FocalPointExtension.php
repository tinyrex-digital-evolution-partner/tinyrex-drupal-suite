<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\Twig;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StreamWrapper\PublicStream;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Twig filter focal_position: CSS object-position from the focal point.
 *
 * The photos of the components are the whole image resized (Canvas srcset)
 * and cropped by CSS (object-fit: cover) to the shape of their frame, which
 * changes with the component and the screen. Without a position CSS crops
 * around the center: this filter gives the focal point set on the media
 * (focal_point module) as "x% y%", so the crop keeps it in view.
 *
 * @code
 * style="object-position: {{ src|focal_position(width, height) }}"
 * @endcode
 *
 * NULL when the image has no focal point or it is at the center (the crop of
 * CSS without a position), when the focal_point module is not installed or
 * when the switch features.focal_position is off: the markup then stays as
 * before. The crops bubble their cache tags, with crop_list for a focal point
 * set for the first time, and the settings their config tag.
 */
final class FocalPointExtension extends AbstractExtension {

  /**
   * Position by URI in this request.
   *
   * @var array<string, string|null>
   */
  private array $positions = [];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFilters(): array {
    return [
      new TwigFilter('focal_position', $this->position(...)),
    ];
  }

  /**
   * The object-position of an image from its focal point, or NULL.
   *
   * @param mixed $src
   *   The src of the image: a stream wrapper URI or a URL of a public file
   *   (query string allowed).
   * @param mixed $width
   *   Width of the original image.
   * @param mixed $height
   *   Height of the original image.
   */
  public function position(mixed $src, mixed $width = NULL, mixed $height = NULL): ?string {
    $width = (int) $width;
    $height = (int) $height;
    $uri = is_string($src) ? $this->uri($src) : NULL;
    if (!$uri || $width <= 0 || $height <= 0 || !$this->moduleHandler->moduleExists('focal_point')) {
      return NULL;
    }

    $settings = $this->configFactory->get('tinyrex_media.settings');
    $cache = (new CacheableMetadata())->addCacheableDependency($settings);
    if (!$settings->get('features.focal_position')) {
      $this->bubble($cache);
      return NULL;
    }

    $cache->addCacheTags(['crop_list']);
    $key = $uri . ':' . $width . 'x' . $height;
    if (!array_key_exists($key, $this->positions)) {
      $this->positions[$key] = NULL;
      $crops = $this->entityTypeManager->getStorage('crop')->loadByProperties(['uri' => $uri, 'type' => 'focal_point']);
      /** @var \Drupal\crop\CropInterface|false $crop */
      $crop = reset($crops);
      if ($crop) {
        $cache->addCacheableDependency($crop);
        $point = $crop->position();
        $x = (int) round($point['x'] / $width * 100);
        $y = (int) round($point['y'] / $height * 100);
        if ($x !== 50 || $y !== 50) {
          $this->positions[$key] = sprintf('%d%% %d%%', max(0, min(100, $x)), max(0, min(100, $y)));
        }
      }
    }

    $this->bubble($cache);
    return $this->positions[$key];
  }

  /**
   * Bubbles cache metadata to the element being rendered.
   */
  private function bubble(CacheableMetadata $cache): void {
    if ($this->renderer->hasRenderContext()) {
      $build = [];
      $cache->applyTo($build);
      $this->renderer->render($build);
    }
  }

  /**
   * The public:// URI of a src, or NULL for an image that is not a file.
   */
  private function uri(string $src): ?string {
    $src = strtok($src, '?#') ?: '';
    if (str_contains($src, '://') && !preg_match('#^https?://#', $src)) {
      return $src;
    }
    $path = (string) parse_url($src, PHP_URL_PATH);
    $base = '/' . trim(PublicStream::basePath(), '/') . '/';
    $start = strpos($path, $base);
    if ($start === FALSE) {
      return NULL;
    }
    // Image style derivatives: styles/<style>/public/<path>, with the format
    // of the derivative appended (x.webp.avif).
    $relative = substr($path, $start + strlen($base));
    if (preg_match('#^styles/[^/]+/public/(.+)$#', $relative, $matches)) {
      $relative = preg_replace('#(\.\w+)\.(?:avif|webp)$#', '$1', $matches[1]);
    }
    return 'public://' . rawurldecode($relative);
  }

}
