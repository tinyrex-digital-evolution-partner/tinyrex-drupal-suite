<?php

declare(strict_types=1);

namespace Drupal\tinyrex_media\EventSubscriber;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\Event\FileUploadSanitizeNameEvent;
use Drupal\tinyrex_media\UploadedFilenameRegistry;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Replaces the name of every uploaded file with a random one.
 *
 * "Foto Città 2026.JPG" is stored as "a3f9c2e17b0d4e58.jpg". Only the final
 * extension is kept, lowercased. Runs after the core name clean-up (priority
 * 0) and before the core security check (PHP_INT_MIN), which still validates
 * the final extension: "test.php" is rejected when "php" is not allowed.
 */
final class RandomFilenameSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly UploadedFilenameRegistry $registry,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [FileUploadSanitizeNameEvent::class => ['randomizeName', -100]];
  }

  /**
   * Replaces the file name with 16 random hexadecimal characters.
   */
  public function randomizeName(FileUploadSanitizeNameEvent $event): void {
    if (!$this->configFactory->get('tinyrex_media.settings')->get('features.random_filenames')) {
      return;
    }
    $original = $event->getFilename();
    $extension = mb_strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $random = bin2hex(random_bytes(8));
    $name = $extension === '' ? $random : $random . '.' . $extension;

    $this->registry->remember($name, $original);
    $event->setFilename($name);
  }

}
