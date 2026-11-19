<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media;

/**
 * Remembers, for the current request, the original name of renamed uploads.
 *
 * The random name becomes the file URI, while the original name is restored
 * as the file label so that editors still recognise their files.
 */
final class UploadedFilenameRegistry {

  /**
   * Original names keyed by random name.
   *
   * @var array<string, string>
   */
  private array $names = [];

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

}
