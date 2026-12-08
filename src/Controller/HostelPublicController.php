<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Public-facing Hostel Home Page controller.
 */
class HostelPublicController extends ControllerBase {

  /**
   * The file URL generator.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected $fileUrlGenerator;

  /**
   * The module extension list.
   *
   * @var \Drupal\Core\Extension\ModuleExtensionList
   */
  protected $moduleExtensionList;

  /**
   * Constructs a HostelPublicController.
   */
  public function __construct(
    FileUrlGeneratorInterface $file_url_generator,
    ModuleExtensionList $module_extension_list
  ) {
    $this->fileUrlGenerator = $file_url_generator;
    $this->moduleExtensionList = $module_extension_list;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('file_url_generator'),
      $container->get('extension.list.module')
    );
  }

  /**
   * Access check: any published Hostel node is publicly viewable.
   */
  public function access(NodeInterface $node, AccountInterface $account) {
    return AccessResult::allowedIf(
      $node->bundle() === 'hostel' && $node->isPublished()
    )->addCacheableDependency($node);
  }

  /**
   * Dynamic page title callback.
   */
  public function title(NodeInterface $node): string {
    return (string) $node->label();
  }

  /**
   * Renders the public Hostel Home Page with all sections.
   */
  public function view(NodeInterface $node) {
    $module_path = '/' . $this->moduleExtensionList->getPath('hostel_management');
    $banner_url = $module_path . '/images/nestflow-hero-banner.jpg';

    if ($node->hasField('field_hostel_banner_image') && !$node->get('field_hostel_banner_image')->isEmpty()) {
      $file = $node->get('field_hostel_banner_image')->entity;
      if ($file) {
        $banner_url = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
      }
    }

    $subtitle = $node->hasField('field_hostel_subtitle')
      ? (string) $node->get('field_hostel_subtitle')->value
      : '';
    $description = $node->hasField('field_hostel_description')
      ? (string) $node->get('field_hostel_description')->value
      : '';

    // Gallery images (rooms, hostel spaces).
    $gallery = [];
    if ($node->hasField('field_hostel_gallery') && !$node->get('field_hostel_gallery')->isEmpty()) {
      foreach ($node->get('field_hostel_gallery') as $item) {
        $file = $item->entity;
        if ($file) {
          $gallery[] = [
            'url' => $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri()),
            'alt' => $item->alt ?: $node->label(),
            'caption' => $item->title ?: ($item->alt ?: ''),
          ];
        }
      }
    }

    // Facilities with images.
    $facilities = [];
    if ($node->hasField('field_hostel_facility_images') && !$node->get('field_hostel_facility_images')->isEmpty()) {
      foreach ($node->get('field_hostel_facility_images') as $item) {
        $file = $item->entity;
        if ($file) {
          $facilities[] = [
            'url' => $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri()),
            'title' => $item->title ?: ($item->alt ?: 'Facility'),
            'description' => ($item->title && $item->alt) ? $item->alt : '',
          ];
        }
      }
    }

    // Address & Google Map query.
    $address = $node->hasField('field_hostel_address')
      ? (string) $node->get('field_hostel_address')->value
      : '';
    $map_query = $node->hasField('field_hostel_map_query') && !$node->get('field_hostel_map_query')->isEmpty()
      ? (string) $node->get('field_hostel_map_query')->value
      : trim($node->label() . ' ' . $address);

    $encoded_query = rawurlencode($map_query);
    $map_embed_url = $map_query !== ''
      ? 'https://maps.google.com/maps?q=' . $encoded_query . '&t=&z=15&ie=UTF8&iwloc=&output=embed'
      : '';
    $map_link_url = $map_query !== ''
      ? 'https://www.google.com/maps/search/?api=1&query=' . $encoded_query
      : '';

    // Contact & Support details.
    $phone = $node->hasField('field_hostel_phone') ? (string) $node->get('field_hostel_phone')->value : '';
    $email = $node->hasField('field_hostel_email') ? (string) $node->get('field_hostel_email')->value : '';
    $support_phone = $node->hasField('field_hostel_support_phone') ? (string) $node->get('field_hostel_support_phone')->value : '';
    $support_email = $node->hasField('field_hostel_support_email') ? (string) $node->get('field_hostel_support_email')->value : '';
    $support_hours = $node->hasField('field_hostel_support_hours') ? (string) $node->get('field_hostel_support_hours')->value : '';

    $can_edit = $node->access('update', $this->currentUser());
    $edit_url = $can_edit
      ? Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString()
      : '';

    return [
      '#theme' => 'hostel_public_page',
      '#hostel_id' => $node->id(),
      '#title' => $node->label(),
      '#subtitle' => $subtitle,
      '#description' => $description,
      '#banner_url' => $banner_url,
      '#gallery' => $gallery,
      '#facilities' => $facilities,
      '#address' => $address,
      '#map_embed_url' => $map_embed_url,
      '#map_link_url' => $map_link_url,
      '#phone' => $phone,
      '#email' => $email,
      '#support_phone' => $support_phone,
      '#support_email' => $support_email,
      '#support_hours' => $support_hours,
      '#can_edit' => $can_edit,
      '#edit_url' => $edit_url,
      '#attached' => [
        'library' => [
          'hostel_management/hostel_public_page',
        ],
      ],
      '#cache' => [
        'contexts' => ['user.permissions'],
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
