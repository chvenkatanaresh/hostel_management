<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Controller for the NestFlow commercial Home page.
 */
class HomeController extends ControllerBase {

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * The module extension list service.
   *
   * @var \Drupal\Core\Extension\ModuleExtensionList
   */
  protected $moduleExtensionList;

  /**
   * Constructs a HomeController.
   */
  public function __construct(
    AccountProxyInterface $current_user,
    ModuleExtensionList $module_extension_list
  ) {
    $this->currentUser = $current_user;
    $this->moduleExtensionList = $module_extension_list;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('current_user'),
      $container->get('extension.list.module')
    );
  }

  /**
   * Renders the NestFlow Home page with banner, product info, and footer.
   */
  public function index() {
    $module_path = '/' . $this->moduleExtensionList->getPath('hostel_management');

    return [
      '#theme' => 'hostel_home',
      '#banner_url' => $module_path . '/images/nestflow-hero-banner.jpg',
      '#is_authenticated' => $this->currentUser->isAuthenticated(),
      '#can_access_dashboard' => $this->currentUser->hasPermission('access hostel owner dashboard'),
      '#dashboard_url' => Url::fromRoute('hostel_management.owner_dashboard')->toString(),
      '#login_url' => Url::fromRoute('user.login')->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/home_page',
        ],
      ],
      '#cache' => [
        'contexts' => ['user.roles', 'user.permissions'],
      ],
    ];
  }

}
