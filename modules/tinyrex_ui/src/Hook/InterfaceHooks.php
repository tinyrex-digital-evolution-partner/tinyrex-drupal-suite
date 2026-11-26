<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\Display\EntityFormDisplayInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Small administration interface changes.
 */
final class InterfaceHooks {

  use StringTranslationTrait;

  /**
   * Image style of the media previews ("media_preview").
   */
  private const MEDIA_PREVIEW_STYLE = 'tinyrex_media_preview';

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly AccountInterface $currentUser,
    #[Autowire(service: 'router.admin_context')]
    private readonly AdminContext $adminContext,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_entity_form_display_alter().
   *
   * Removes "Promoted to front page" and "Sticky at top of lists" from node
   * forms: they only serve the /node listing, which public sites disable.
   */
  #[Hook('entity_form_display_alter')]
  public function entityFormDisplayAlter(EntityFormDisplayInterface $form_display, array $context): void {
    if ($context['entity_type'] !== 'node' || !$this->isEnabled('node_form_cleanup')) {
      return;
    }
    $form_display->removeComponent('promote');
    $form_display->removeComponent('sticky');
  }

  /**
   * Implements hook_page_top().
   *
   * Shows the environment name in a small badge. The environment comes from
   * $settings['tinyrex_environment'] in settings.php, or "local" on DDEV.
   * With "tools_admin_only", administration pages only.
   */
  #[Hook('page_top')]
  public function pageTop(array &$page_top): void {
    $cacheability = [
      'contexts' => ['user.permissions', 'route'],
      'tags' => ['config:tinyrex_ui.settings'],
    ];
    $page_top['tinyrex_environment'] = ['#cache' => $cacheability];
    if (!$this->isEnabled('environment_indicator') || !$this->currentUser->hasPermission('view tinyrex environment indicator')) {
      return;
    }
    if ($this->isPublicPage()) {
      return;
    }
    $environment = Settings::get('tinyrex_environment') ?? (getenv('IS_DDEV_PROJECT') === 'true' ? 'local' : NULL);
    if (!is_string($environment) || $environment === '') {
      return;
    }
    $labels = [
      'local' => $this->t('Local'),
      'development' => $this->t('Development'),
      'staging' => $this->t('Staging'),
      'production' => $this->t('Production'),
    ];
    $page_top['tinyrex_environment'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $labels[$environment] ?? $environment,
      '#attributes' => [
        'class' => [
          'tinyrex-environment',
          'tinyrex-environment--' . preg_replace('/[^a-z0-9-]/', '-', strtolower($environment)),
        ],
      ],
      '#attached' => ['library' => ['tinyrex_ui/environment_indicator']],
      '#cache' => $cacheability,
    ];
  }

  /**
   * Implements hook_page_attachments_alter().
   *
   * With "tools_admin_only", the ECA inspector library is not loaded on public
   * pages (its markup is removed by EcaInspectorSubscriber).
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$attachments): void {
    $attachments['#cache']['contexts'][] = 'route';
    $attachments['#cache']['tags'][] = 'config:tinyrex_ui.settings';
    if (!$this->isPublicPage() || empty($attachments['#attached']['library'])) {
      return;
    }
    $attachments['#attached']['library'] = array_values(array_diff($attachments['#attached']['library'], ['eca_ui/inspector']));
  }

  /**
   * Implements hook_entity_view_display_alter().
   *
   * With "media_preview", the "Media library" view mode of every media type
   * shows the thumbnail uncropped and at a medium size (image style
   * "tinyrex_media_preview") and without its label. Done at run time, so the
   * stored displays stay as their recipes left them. Clear the caches after
   * switching the feature.
   */
  #[Hook('entity_view_display_alter')]
  public function entityViewDisplayAlter(EntityViewDisplayInterface $display, array $context): void {
    if ($context['entity_type'] !== 'media' || $context['view_mode'] !== 'media_library' || !$this->isEnabled('media_preview')) {
      return;
    }
    $component = $display->getComponent('thumbnail');
    if (!$component || ($component['type'] ?? '') !== 'image' || !$this->entityTypeManager->getStorage('image_style')->load(self::MEDIA_PREVIEW_STYLE)) {
      return;
    }
    $component['label'] = 'hidden';
    $component['settings']['image_style'] = self::MEDIA_PREVIEW_STYLE;
    $display->setComponent('thumbnail', $component);
  }

  /**
   * Implements hook_field_widget_single_element_WIDGET_TYPE_form_alter().
   *
   * With "media_preview", the previews of the media library widget follow
   * the image proportions (css/media-preview.css).
   */
  #[Hook('field_widget_single_element_media_library_widget_form_alter')]
  public function mediaLibraryWidgetFormAlter(array &$element, FormStateInterface $form_state, array $context): void {
    if ($this->isEnabled('media_preview')) {
      $element['#attached']['library'][] = 'tinyrex_ui/media_preview';
    }
  }

  /**
   * Whether "tools_admin_only" is on and the page is not an admin page.
   */
  private function isPublicPage(): bool {
    return $this->isEnabled('tools_admin_only') && !$this->adminContext->isAdminRoute();
  }

  /**
   * Whether a feature of this module is switched on.
   */
  private function isEnabled(string $feature): bool {
    return (bool) $this->configFactory->get('tinyrex_ui.settings')->get('features.' . $feature);
  }

}
