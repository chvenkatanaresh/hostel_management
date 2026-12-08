<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Tenant Management.
 */
class TenantController extends HostelOwnerBaseController {

  /**
   * Displays tenants belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $search = trim((string) $request->query->get('search', ''));
    $status_filter = (string) $request->query->get('status', '');
    $selected_hostel = (string) $request->query->get('hostel', 'all');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);

    $tenant_members = [];
    $total_tenants = 0;
    $active_tenants = 0;
    $inactive_tenants = 0;

    if (!empty($hostel_ids)) {
      $node_storage = $this->entityTypeManager->getStorage('node');

      $tenant_query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'tenant')
        ->condition('field_tenant_hostel.target_id', $hostel_ids, 'IN')
        ->condition('status', 1);

      if ($search !== '') {
        $tenant_query->condition('title', $search, 'CONTAINS');
      }

      if (in_array($status_filter, ['active', 'inactive'], TRUE)) {
        $tenant_query->condition('field_tenant_status', $status_filter);
      }

      $total_tenants = (int) (clone $tenant_query)->count()->execute();
      $active_tenants = (int) (clone $tenant_query)->condition('field_tenant_status', 'active')->count()->execute();
      $inactive_tenants = (int) (clone $tenant_query)->condition('field_tenant_status', 'inactive')->count()->execute();

      $pager = $this->pagerManager->createPager($total_tenants, 10);
      $offset = $pager->getCurrentPage() * 10;

      $tenant_ids = $tenant_query
        ->sort('title', 'ASC')
        ->range($offset, 10)
        ->execute();

      // Determine which displayed tenants have a Paid rent log covering the current month.
      $paid_tenant_ids = [];
      if (!empty($tenant_ids)) {
        $month_start = date('Y-m-01');
        $month_end = date('Y-m-t');
        $paid_rent_ids = $node_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('type', 'tenant_rent')
          ->condition('status', 1)
          ->condition('field_rent_tenant.target_id', $tenant_ids, 'IN')
          ->condition('field_rent_status', 'paid')
          ->condition('field_rent_period_start.value', $month_end, '<=')
          ->condition('field_rent_period_end.value', $month_start, '>=')
          ->execute();

        foreach ($node_storage->loadMultiple($paid_rent_ids) as $rent_log) {
          $tid = (int) $rent_log->get('field_rent_tenant')->target_id;
          if ($tid > 0) {
            $paid_tenant_ids[$tid] = TRUE;
          }
        }
      }

      foreach ($node_storage->loadMultiple($tenant_ids) as $tenant) {
        $hostel = $tenant->get('field_tenant_hostel')->entity;
        if (!$hostel) {
          continue;
        }

        $status = $tenant->get('field_tenant_status')->value ?: 'inactive';
        $is_paid = isset($paid_tenant_ids[(int) $tenant->id()]);
        $tenant_members[] = [
          'name' => $tenant->label(),
          'hostel' => $hostel->label(),
          'room' => $tenant->get('field_tenant_room')->value ?: '-',
          'phone' => $tenant->get('field_tenant_phone')->value ?: '-',
          'rent' => '₹' . number_format((float) $tenant->get('field_tenant_monthly_rent')->value),
          'status' => ucfirst($status),
          'status_class' => 'tenant-status--' . $status,
          'rent_status' => $status === 'active' ? ($is_paid ? 'Paid' : 'Pending') : '-',
          'rent_status_class' => $status === 'active' ? ($is_paid ? 'rent-status--paid' : 'rent-status--pending') : '',
          'collect_rent_url' => Url::fromRoute('node.add', ['node_type' => 'tenant_rent'], [
            'query' => ['tenant' => $tenant->id()],
          ])->toString(),
          'rental_history_url' => Url::fromRoute('hostel_management.tenant_rent_list', [], [
            'query' => ['tenant' => $tenant->id()],
          ])->toString(),
          'view_url' => Url::fromRoute('hostel_management.tenant_view', ['node' => $tenant->id()])->toString(),
          'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $tenant->id()])->toString(),
          'delete_url' => Url::fromRoute('entity.node.delete_form', ['node' => $tenant->id()])->toString(),
        ];
      }
    }

    return [
      '#theme' => 'hostel_tenant_list',
      '#tenant_members' => $tenant_members,
      '#grouped_tenants' => $this->groupRowsByHostel($tenant_members),
      '#total_tenants' => $total_tenants,
      '#active_tenants' => $active_tenants,
      '#inactive_tenants' => $inactive_tenants,
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#search' => $search,
      '#status_filter' => $status_filter,
      '#add_tenant_url' => Url::fromRoute('node.add', ['node_type' => 'tenant'])->toString(),
      '#pager' => ['#type' => 'pager'],
      '#attached' => [
        'library' => [
          'hostel_management/tenant_management',
          'hostel_management/tenant_rent',
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Renders a card-style Tenant profile for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'tenant') {
      throw new NotFoundHttpException();
    }

    $hostel = $node->get('field_tenant_hostel')->entity;
    $status = (string) ($node->get('field_tenant_status')->value ?: 'inactive');
    $joining = $node->get('field_tenant_joining_date')->value;
    $rent = (float) $node->get('field_tenant_monthly_rent')->value;
    $deposit = (float) $node->get('field_tenant_security_deposit')->value;
    $extras = $this->extractPersonProfileExtras($node, 'field_tenant_');

    return [
      '#theme' => 'hostel_tenant_card',
      '#name' => $node->label(),
      '#initials' => $extras['initials'],
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#room' => $node->get('field_tenant_room')->value ?: '-',
      '#phone' => $node->get('field_tenant_phone')->value ?: '-',
      '#email' => $node->get('field_tenant_email')->value ?: '-',
      '#joining_date' => $joining ? date('d M Y', strtotime($joining)) : '-',
      '#exit_date' => $extras['exit_date'],
      '#address' => $extras['address'],
      '#photo_url' => $extras['photo_url'],
      '#address_proofs' => $extras['address_proofs'],
      '#monthly_rent' => '₹' . number_format($rent, 2),
      '#security_deposit' => '₹' . number_format($deposit, 2),
      '#status' => ucfirst($status),
      '#status_class' => 'tenant-status--' . $status,
      '#collect_rent_url' => Url::fromRoute('node.add', ['node_type' => 'tenant_rent'], [
        'query' => ['tenant' => $node->id()],
      ])->toString(),
      '#rental_history_url' => Url::fromRoute('hostel_management.tenant_rent_list', [], [
        'query' => ['tenant' => $node->id()],
      ])->toString(),
      '#edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
          'hostel_management/tenant_management',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
