<?php

namespace Drupal\product\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\Core\Menu\MenuTreeParameters;

class MobileMenuController extends ControllerBase {

  public function getMenu() {

    $menu_name = 'main';

    $menu_tree = \Drupal::menuTree();

    $parameters = new MenuTreeParameters();
    $parameters->setMaxDepth(2);

    $tree = $menu_tree->load($menu_name, $parameters);

    $manipulators = [
      ['callable' => 'menu.default_tree_manipulators:checkAccess'],
      ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
    ];

    $tree = $menu_tree->transform($tree, $manipulators);

    $links = [];

    foreach ($tree as $item) {

  $title = $item->link->getTitle();

  // Skip Home menu.
  if ($title === 'Home') {
    continue;
  }

  $links[] = [
    'title' => $title,
    'url' => $item->link->getUrlObject()->toString(),
  ];

}

    return new JsonResponse($links);

  }

}