<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Tenant Rental Payment Logs.
 */
class TenantRentController extends HostelOwnerBaseController {

  /**
   * Displays tenant rental payment logs belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $search = trim((string) $request->query->get('search', ''));
    $selected_hostel = (string) $request->query->get('hostel', 'all');
    $selected_tenant = (string) $request->query->get('tenant', 'all');
    $payment_filter = (string) $request->query->get('payment_type', '');
    $status_filter = (string) $request->query->get('status', '');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);
    $node_storage = $this->entityTypeManager->getStorage('node');

    // Auto-select & lock hostel when ?tenant=<id> is passed in URL.
    $lock_tenant_filter = FALSE;
    $active_tenant_info = [];
    if ($selected_tenant !== 'all' && is_numeric($selected_tenant)) {
      $tenant_entity = $node_storage->load((int) $selected_tenant);
      if ($tenant_entity && $tenant_entity->bundle() === 'tenant') {
        $tenant_hostel_id = (int) $tenant_entity->get('field_tenant_hostel')->target_id;
        if (isset($all_hostels[$tenant_hostel_id])) {
          $selected_hostel = (string) $tenant_hostel_id;
          $hostel_ids = [$tenant_hostel_id];
          $lock_tenant_filter = TRUE;
          $active_tenant_info = [
            'name' => $tenant_entity->label(),
            'hostel' => $all_hostels[$tenant_hostel_id]->label(),
            'room' => $tenant_entity->get('field_tenant_room')->value ?: '-',
          ];
        }
      }
    }

    // Load Owner's tenants for filter dropdown.
    $tenant_options = [];
    if (!empty($hostel_ids)) {
      $all_tenant_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'tenant')
        ->condition('status', 1)
        ->condition('field_tenant_hostel.target_id', $hostel_ids, 'IN')
        ->sort('title', 'ASC')
        ->execute();
      foreach ($node_storage->loadMultiple($all_tenant_ids) as $t) {
        $tenant_options[] = [
          'id' => (string) $t->id(),
          'label' => $t->label(),
        ];
      }
    }

    $rent_logs = [];
    $total_logs = 0;
    $total_collected = 0.0;
    $paid_count = 0;
    $pending_count = 0;

    if (!empty($hostel_ids)) {
      $query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'tenant_rent')
        ->condition('field_rent_hostel.target_id', $hostel_ids, 'IN')
        ->condition('status', 1);

      if ($selected_tenant !== 'all' && is_numeric($selected_tenant)) {
        $query->condition('field_rent_tenant.target_id', (int) $selected_tenant);
      }
      if ($payment_filter !== '') {
        $query->condition('field_rent_payment_type', $payment_filter);
      }
      if (in_array($status_filter, ['paid', 'partial', 'pending'], TRUE)) {
        $query->condition('field_rent_status', $status_filter);
      }
      if ($search !== '') {
        $or = $query->orConditionGroup()
          ->condition('title', $search, 'CONTAINS')
          ->condition('field_rent_reference', $search, 'CONTAINS');
        $query->condition($or);
      }

      $total_logs = (int) (clone $query)->count()->execute();

      foreach ($node_storage->loadMultiple((clone $query)->execute()) as $log) {
        $amount = (float) $log->get('field_rent_amount')->value;
        $status = (string) ($log->get('field_rent_status')->value ?: 'paid');
        if ($status === 'paid' || $status === 'partial') {
          $total_collected += $amount;
        }
        if ($status === 'paid') {
          $paid_count++;
        }
        else {
          $pending_count++;
        }
      }

      $pager = $this->pagerManager->createPager($total_logs, 10);
      $offset = $pager->getCurrentPage() * 10;

      $log_ids = $query
        ->sort('field_rent_received_on', 'DESC')
        ->sort('created', 'DESC')
        ->sort('nid', 'DESC')
        ->range($offset, 10)
        ->execute();

      foreach ($node_storage->loadMultiple($log_ids) as $log) {
        $hostel = $log->get('field_rent_hostel')->entity;
        $tenant = $log->get('field_rent_tenant')->entity;
        $amount = (float) $log->get('field_rent_amount')->value;
        $start = $log->get('field_rent_period_start')->value;
        $end = $log->get('field_rent_period_end')->value;
        $received = $log->get('field_rent_received_on')->value;
        $payment_type = (string) $log->get('field_rent_payment_type')->value;
        $status = (string) ($log->get('field_rent_status')->value ?: 'paid');

        $period = ($start ? date('d M Y', strtotime($start)) : '-')
          . ' – '
          . ($end ? date('d M Y', strtotime($end)) : '-');

        $rent_logs[] = [
          'title' => $log->label(),
          'tenant' => $tenant ? $tenant->label() : '-',
          'hostel' => $hostel ? $hostel->label() : '-',
          'period' => $period,
          'amount' => '₹' . number_format($amount, 2),
          'payment_type' => ucwords(str_replace('_', ' ', $payment_type)),
          'received_on' => $received ? date('d M Y', strtotime($received)) : '-',
          'reference' => $log->get('field_rent_reference')->value ?: '-',
          'status' => ucfirst($status),
          'status_class' => 'rent-status--' . $status,
          'view_url' => Url::fromRoute('hostel_management.tenant_rent_view', ['node' => $log->id()])->toString(),
          'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $log->id()])->toString(),
          'delete_url' => Url::fromRoute('entity.node.delete_form', ['node' => $log->id()])->toString(),
        ];
      }
    }

    return [
      '#theme' => 'hostel_tenant_rent_list',
      '#rent_logs' => $rent_logs,
      '#grouped_rent_logs' => $this->groupRowsByHostel($rent_logs),
      '#total_logs' => $total_logs,
      '#total_collected' => '₹' . number_format($total_collected, 2),
      '#paid_count' => $paid_count,
      '#pending_count' => $pending_count,
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#tenants' => $tenant_options,
      '#selected_hostel' => $selected_hostel,
      '#selected_tenant' => $selected_tenant,
      '#lock_tenant_filter' => $lock_tenant_filter,
      '#active_tenant_info' => $active_tenant_info,
      '#payment_filter' => $payment_filter,
      '#status_filter' => $status_filter,
      '#search' => $search,
      '#add_rent_url' => Url::fromRoute(
        'node.add',
        ['node_type' => 'tenant_rent'],
        is_numeric($selected_tenant) ? ['query' => ['tenant' => (int) $selected_tenant]] : []
      )->toString(),
      '#pager' => ['#type' => 'pager'],
      '#attached' => [
        'library' => [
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
   * Renders a card-style Rent Payment receipt for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'tenant_rent') {
      throw new NotFoundHttpException();
    }

    $hostel = $node->get('field_rent_hostel')->entity;
    $tenant = $node->get('field_rent_tenant')->entity;
    $amount = (float) $node->get('field_rent_amount')->value;
    $start = $node->get('field_rent_period_start')->value;
    $end = $node->get('field_rent_period_end')->value;
    $received = $node->get('field_rent_received_on')->value;
    $payment_type = (string) $node->get('field_rent_payment_type')->value;
    $status = (string) ($node->get('field_rent_status')->value ?: 'paid');

    $period = ($start ? date('d M Y', strtotime($start)) : '-')
      . ' – '
      . ($end ? date('d M Y', strtotime($end)) : '-');

    return [
      '#theme' => 'hostel_tenant_rent_card',
      '#title' => $node->label(),
      '#tenant' => $tenant ? $tenant->label() : '-',
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#period' => $period,
      '#amount' => '₹' . number_format($amount, 2),
      '#payment_type' => ucwords(str_replace('_', ' ', $payment_type)),
      '#received_on' => $received ? date('d M Y', strtotime($received)) : '-',
      '#reference' => $node->get('field_rent_reference')->value ?: '-',
      '#notes' => (string) $node->get('field_rent_notes')->value,
      '#status' => ucfirst($status),
      '#status_class' => 'rent-status--' . $status,
      '#edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
