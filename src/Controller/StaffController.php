<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Staff Management.
 */
class StaffController extends HostelOwnerBaseController {

  /**
   * Displays staff belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $search = trim((string) $request->query->get('search', ''));
    $status_filter = (string) $request->query->get('status', '');
    $selected_hostel = (string) $request->query->get('hostel', 'all');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);

    $staff_members = [];
    $total_staff = 0;
    $active_staff = 0;
    $inactive_staff = 0;

    if (!empty($hostel_ids)) {
      $node_storage = $this->entityTypeManager->getStorage('node');
      $query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'staff')
        ->condition('field_staff_hostel.target_id', $hostel_ids, 'IN')
        ->condition('status', 1);

      if ($search !== '') {
        $query->condition('title', $search, 'CONTAINS');
      }

      if (in_array($status_filter, ['active', 'inactive'], TRUE)) {
        $query->condition('field_staff_status', $status_filter);
      }

      $staff_ids = $query->sort('title', 'ASC')->execute();
      $staff_nodes = $node_storage->loadMultiple($staff_ids);

      foreach ($staff_nodes as $staff) {
        $hostel = $staff->get('field_staff_hostel')->entity;
        if (!$hostel) {
          continue;
        }

        $status = $staff->get('field_staff_status')->value ?: 'inactive';
        $total_staff++;
        if ($status === 'active') {
          $active_staff++;
        }
        else {
          $inactive_staff++;
        }

        $staff_members[] = [
          'name' => $staff->label(),
          'hostel' => $hostel->label(),
          'designation' => $staff->get('field_staff_designation')->value ?: '-',
          'phone' => $staff->get('field_staff_phone')->value ?: '-',
          'salary' => '₹' . number_format((float) $staff->get('field_staff_salary')->value),
          'status' => ucfirst($status),
          'status_class' => 'staff-status--' . $status,
          'view_url' => Url::fromRoute('hostel_management.staff_view', ['node' => $staff->id()])->toString(),
          'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $staff->id()])->toString(),
          'delete_url' => Url::fromRoute('entity.node.delete_form', ['node' => $staff->id()])->toString(),
        ];
      }
    }

    return [
      '#theme' => 'hostel_staff_list',
      '#staff_members' => $staff_members,
      '#grouped_staff' => $this->groupRowsByHostel($staff_members),
      '#total_staff' => $total_staff,
      '#active_staff' => $active_staff,
      '#inactive_staff' => $inactive_staff,
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#search' => $search,
      '#status_filter' => $status_filter,
      '#add_staff_url' => Url::fromRoute('node.add', ['node_type' => 'staff'])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/staff_management',
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Renders a card-style Staff profile for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'staff') {
      throw new NotFoundHttpException();
    }

    $hostel = $node->get('field_staff_hostel')->entity;
    $status = (string) ($node->get('field_staff_status')->value ?: 'inactive');
    $joining = $node->get('field_staff_joining_date')->value;
    $salary = (float) $node->get('field_staff_salary')->value;
    $extras = $this->extractPersonProfileExtras($node, 'field_staff_');

    return [
      '#theme' => 'hostel_staff_card',
      '#name' => $node->label(),
      '#initials' => $extras['initials'],
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#designation' => $node->get('field_staff_designation')->value ?: '-',
      '#phone' => $node->get('field_staff_phone')->value ?: '-',
      '#email' => $node->get('field_staff_email')->value ?: '-',
      '#joining_date' => $joining ? date('d M Y', strtotime($joining)) : '-',
      '#exit_date' => $extras['exit_date'],
      '#address' => $extras['address'],
      '#photo_url' => $extras['photo_url'],
      '#address_proofs' => $extras['address_proofs'],
      '#salary' => '₹' . number_format($salary, 2),
      '#status' => ucfirst($status),
      '#status_class' => 'staff-status--' . $status,
      '#edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
          'hostel_management/staff_management',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
