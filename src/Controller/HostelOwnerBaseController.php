<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Shared base controller for Hostel Owner pages.
 */
abstract class HostelOwnerBaseController extends ControllerBase {

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The pager manager.
   *
   * @var \Drupal\Core\Pager\PagerManagerInterface
   */
  protected $pagerManager;

  /**
   * Constructs a HostelOwnerBaseController.
   */
  public function __construct(
    AccountProxyInterface $current_user,
    EntityTypeManagerInterface $entity_type_manager,
    RequestStack $request_stack,
    PagerManagerInterface $pager_manager
  ) {
    $this->currentUser = $current_user;
    $this->entityTypeManager = $entity_type_manager;
    $this->requestStack = $request_stack;
    $this->pagerManager = $pager_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('current_user'),
      $container->get('entity_type.manager'),
      $container->get('request_stack'),
      $container->get('pager.manager')
    );
  }

  /**
   * Loads published Hostels owned by the current user.
   *
   * @return \Drupal\node\NodeInterface[]
   *   Hostel nodes keyed by nid.
   */
  protected function getOwnerHostels(): array {
    $uid = $this->currentUser->id();
    $storage = $this->entityTypeManager->getStorage('node');

    $hostel_ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'hostel')
      ->condition('status', 1)
      ->condition('field_hostel_owner.target_id', $uid)
      ->sort('title', 'ASC')
      ->execute();

    return !empty($hostel_ids) ? $storage->loadMultiple($hostel_ids) : [];
  }

  /**
   * Filters owner hostel IDs by the selected ?hostel= query parameter.
   */
  protected function resolveSelectedHostelIds(array $hostels, string $selected_hostel): array {
    $all_ids = array_keys($hostels);
    if ($selected_hostel !== 'all' && $selected_hostel !== '' && isset($hostels[(int) $selected_hostel])) {
      return [(int) $selected_hostel];
    }
    return $all_ids;
  }

  /**
   * Builds simple hostel option arrays for Twig filter selects.
   */
  protected function buildHostelFilterOptions(array $hostels): array {
    $options = [];
    foreach ($hostels as $hostel) {
      $options[] = [
        'id' => (string) $hostel->id(),
        'label' => $hostel->label(),
      ];
    }
    return $options;
  }

  /**
   * Groups an array of table rows by their 'hostel' label.
   */
  protected function groupRowsByHostel(array $rows): array {
    $grouped = [];
    foreach ($rows as $row) {
      $hostel_name = (string) ($row['hostel'] ?? 'Unassigned Hostel');
      if (!isset($grouped[$hostel_name])) {
        $grouped[$hostel_name] = [
          'hostel_name' => $hostel_name,
          'items' => [],
        ];
      }
      $grouped[$hostel_name]['items'][] = $row;
    }
    return array_values($grouped);
  }

  /**
   * Extracts shared profile extras (exit date, address, photo, proofs).
   */
  protected function extractPersonProfileExtras(NodeInterface $node, string $prefix): array {
    $exit_field = $prefix . 'exit_date';
    $address_field = $prefix . 'address';
    $photo_field = $prefix . 'photo';
    $proofs_field = $prefix . 'address_proofs';

    $exit_date = '-';
    if ($node->hasField($exit_field) && !$node->get($exit_field)->isEmpty()) {
      $raw_exit = $node->get($exit_field)->value;
      if ($raw_exit) {
        $exit_date = date('d M Y', strtotime($raw_exit));
      }
    }

    $address = '';
    if ($node->hasField($address_field) && !$node->get($address_field)->isEmpty()) {
      $address = (string) $node->get($address_field)->value;
    }

    $photo_url = '';
    if ($node->hasField($photo_field) && !$node->get($photo_field)->isEmpty()) {
      $photo_file = $node->get($photo_field)->entity;
      if ($photo_file) {
        $photo_url = $photo_file->createFileUrl(FALSE);
      }
    }

    $address_proofs = [];
    if ($node->hasField($proofs_field) && !$node->get($proofs_field)->isEmpty()) {
      foreach ($node->get($proofs_field)->referencedEntities() as $paragraph) {
        $proof_title = $paragraph->hasField('field_proof_title') ? (string) $paragraph->get('field_proof_title')->value : '';
        $proof_file = ($paragraph->hasField('field_proof_file') && !$paragraph->get('field_proof_file')->isEmpty())
          ? $paragraph->get('field_proof_file')->entity
          : NULL;
        if ($proof_title !== '' || $proof_file) {
          $address_proofs[] = [
            'title' => $proof_title !== '' ? $proof_title : ($proof_file ? $proof_file->getFilename() : 'Proof'),
            'url' => $proof_file ? $proof_file->createFileUrl(FALSE) : '',
            'filename' => $proof_file ? $proof_file->getFilename() : '',
          ];
        }
      }
    }

    $parts = preg_split('/\s+/', trim($node->label()));
    $initials = '';
    foreach (array_slice($parts ?: [], 0, 2) as $part) {
      $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
    if ($initials === '') {
      $initials = 'P';
    }

    return [
      'initials' => $initials,
      'exit_date' => $exit_date,
      'address' => $address,
      'photo_url' => $photo_url,
      'address_proofs' => $address_proofs,
    ];
  }

  /**
   * Title callback for modal profile views.
   */
  public function viewTitle(NodeInterface $node): string {
    return (string) $node->label();
  }

}
