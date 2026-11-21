<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media;

use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueStoreExpirableInterface;

/**
 * Remembers the original name of renamed uploads.
 *
 * - For the current request, keyed by the random name given on upload: the
 *   file presave hook finds the original name of the file being saved.
 * - For a few hours, keyed by the file UUID (the media library moves the file
 *   from temporary:// when the media item is saved, so the URI changes): the
 *   media name is set from it, also in a later request (media add form).
 */
final class UploadedFilenameRegistry {

  /**
   * How long the original name of an upload is kept, in seconds.
   */
  private const TTL = 21600;

  /**
   * Original names keyed by random name, for the current request.
   *
   * @var array<string, string>
   */
  private array $names = [];

  public function __construct(
    private readonly KeyValueExpirableFactoryInterface $keyValueExpirable,
  ) {}

  /**
   * Records the original name of a renamed upload.
   */
  public function remember(string $random_name, string $original_name): void {
    $this->names[$random_name] = $original_name;
  }

  /**
   * Returns and forgets the original name for a stored file name.
   *
   * Core may append "_N" to the random name if the destination exists.
   */
  public function pull(string $stored_name): ?string {
    $candidates = [$stored_name];
    if (preg_match('/^(.+)_\d+(\.[^.]+)?$/', $stored_name, $matches)) {
      $candidates[] = $matches[1] . ($matches[2] ?? '');
    }
    foreach ($candidates as $candidate) {
      if (isset($this->names[$candidate])) {
        $original = $this->names[$candidate];
        unset($this->names[$candidate]);
        return $original;
      }
    }
    return NULL;
  }

  /**
   * Keeps the original name of an upload, keyed by the file UUID.
   */
  public function keep(string $uuid, string $original_name): void {
    $this->store()->setWithExpire($uuid, $original_name, self::TTL);
  }

  /**
   * Returns the original name kept for a file UUID, if any.
   */
  public function originalFor(string $uuid): ?string {
    $name = $this->store()->get($uuid);
    return is_string($name) ? $name : NULL;
  }

  /**
   * The key/value collection of the kept names.
   */
  private function store(): KeyValueStoreExpirableInterface {
    return $this->keyValueExpirable->get('tinyrex_media.upload_names');
  }

}
