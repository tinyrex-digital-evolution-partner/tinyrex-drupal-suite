<?php

declare(strict_types=1);

namespace Drupal\tinyrex_ui;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\menu_ui\MenuListBuilder;
use Drupal\system\MenuInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists public menus first and system menus in a closed details element.
 *
 * Rows and operations are the ones of core. With the menu_scope feature
 * switched off, the core list is rendered unchanged.
 */
class ScopedMenuListBuilder extends MenuListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected readonly MenuScope $menuScope,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type) {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get(MenuScope::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function render() {
    if (!$this->menuScope->isEnabled()) {
      $build = parent::render();
      $build['#cache']['tags'][] = 'config:tinyrex_ui.settings';
      return $build;
    }

    $build = [];
    $rows = [MenuScope::PUBLIC => [], MenuScope::SYSTEM => []];
    foreach ($this->load() as $entity) {
      assert($entity instanceof MenuInterface);
      if ($row = $this->buildRow($entity)) {
        $rows[$this->menuScope->getMenuScope($entity)][$entity->id()] = $row;
      }
    }

    $build['public_title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h2',
      '#value' => $this->t('Public menus'),
    ];
    $build['public'] = $this->buildTable($rows[MenuScope::PUBLIC], $this->t('There are no public menus yet.'));
    $build['system'] = [
      '#type' => 'details',
      '#title' => $this->t('System menus'),
      '#open' => FALSE,
      'table' => $this->buildTable($rows[MenuScope::SYSTEM], $this->t('There are no system menus.')),
    ];
    $build['#attached']['library'][] = 'menu_ui/drupal.menu_ui.adminforms';
    $build['#cache'] = [
      'contexts' => $this->entityType->getListCacheContexts(),
      'tags' => array_merge($this->entityType->getListCacheTags(), ['config:tinyrex_ui.settings']),
    ];
    return $build;
  }

  /**
   * Builds one menu table with the core header.
   *
   * @param array<string, array> $rows
   *   Rows keyed by menu ID.
   * @param \Stringable|string $empty
   *   Message for an empty table.
   */
  protected function buildTable(array $rows, \Stringable|string $empty): array {
    return [
      '#type' => 'table',
      '#header' => $this->buildHeader(),
      '#rows' => $rows,
      '#empty' => $empty,
    ];
  }

}
