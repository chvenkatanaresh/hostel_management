<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;

/**
 * Controller for the Hostel Owner dashboard.
 */
class OwnerDashboardController extends HostelOwnerBaseController {

  /**
   * Displays the Owner dashboard.
   */
  public function dashboard() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $selected_hostel = (string) $request->query->get('hostel', 'all');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);
    $node_storage = $this->entityTypeManager->getStorage('node');

    $hostel_data = [];
    foreach ($all_hostels as $hostel) {
      $status_raw = $hostel->get('field_hostel_status')->value ?: 'inactive';
      $hostel_data[] = [
        'id' => $hostel->id(),
        'name' => $hostel->label(),
        'phone' => $hostel->get('field_hostel_phone')->value ?: '-',
        'address' => $hostel->get('field_hostel_address')->value ?: '',
        'status' => ucfirst($status_raw),
        'status_class' => 'hostel-status--' . $status_raw,
        'view_url' => $hostel->toUrl()->toString(),
        'public_url' => Url::fromRoute('hostel_management.hostel_public_page', ['node' => $hostel->id()])->toString(),
        'rental_history_url' => Url::fromRoute('hostel_management.tenant_rent_list', [], [
          'query' => ['hostel' => $hostel->id()],
        ])->toString(),
        'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $hostel->id()])->toString(),
      ];
    }

    // Tenant statistics + expected monthly rent.
    $tenant_stats = $this->getEntityStats('tenant', 'field_tenant_hostel', 'field_tenant_status', $hostel_ids);
    $monthly_rent_expected = 0.0;

    if (!empty($hostel_ids)) {
      $active_tenant_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'tenant')
        ->condition('status', 1)
        ->condition('field_tenant_hostel.target_id', $hostel_ids, 'IN')
        ->condition('field_tenant_status', 'active')
        ->execute();

      foreach ($node_storage->loadMultiple($active_tenant_ids) as $tenant) {
        $monthly_rent_expected += (float) $tenant->get('field_tenant_monthly_rent')->value;
      }
    }

    // Staff statistics + monthly payroll.
    $staff_stats = $this->getEntityStats('staff', 'field_staff_hostel', 'field_staff_status', $hostel_ids);
    $monthly_salary_total = 0.0;

    if (!empty($hostel_ids)) {
      $active_staff_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'staff')
        ->condition('status', 1)
        ->condition('field_staff_hostel.target_id', $hostel_ids, 'IN')
        ->condition('field_staff_status', 'active')
        ->execute();

      foreach ($node_storage->loadMultiple($active_staff_ids) as $staff) {
        $monthly_salary_total += (float) $staff->get('field_staff_salary')->value;
      }
    }

    // Total Rent Collected from tenant_rent logs.
    $total_rent_collected = 0.0;
    if (!empty($hostel_ids)) {
      $rent_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'tenant_rent')
        ->condition('status', 1)
        ->condition('field_rent_hostel.target_id', $hostel_ids, 'IN')
        ->condition('field_rent_status', ['paid', 'partial'], 'IN')
        ->execute();

      foreach ($node_storage->loadMultiple($rent_ids) as $rent_node) {
        $total_rent_collected += (float) $rent_node->get('field_rent_amount')->value;
      }
    }

    // Expenses + category breakdown for chart.
    $total_expense_amount = 0.0;
    $expense_by_category = [];

    if (!empty($hostel_ids)) {
      $expense_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'expense')
        ->condition('status', 1)
        ->condition('field_expense_hostel.target_id', $hostel_ids, 'IN')
        ->execute();

      foreach ($node_storage->loadMultiple($expense_ids) as $expense) {
        $amount = (float) $expense->get('field_expense_amount')->value;
        $total_expense_amount += $amount;

        $cat = $expense->get('field_expense_category')->value ?: 'other';
        $cat_label = ucwords(str_replace('_', ' ', $cat));
        $expense_by_category[$cat_label] = ($expense_by_category[$cat_label] ?? 0.0) + $amount;
      }
    }
    arsort($expense_by_category);

    // Inventory summary, value, and alerts.
    $total_inventory_items = 0;
    $available_inventory_items = 0;
    $low_stock_inventory_items = 0;
    $out_of_stock_inventory_items = 0;
    $total_inventory_value = 0.0;
    $inventory_alert_items = [];

    if (!empty($hostel_ids)) {
      $inventory_ids = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'inventory')
        ->condition('status', 1)
        ->condition('field_inventory_hostel.target_id', $hostel_ids, 'IN')
        ->sort('title', 'ASC')
        ->execute();

      foreach ($node_storage->loadMultiple($inventory_ids) as $item) {
        $total_inventory_items++;
        $quantity = (float) $item->get('field_inventory_quantity')->value;
        $price = (float) $item->get('field_inventory_purchase_price')->value;
        $status = $item->get('field_inventory_status')->value ?: 'available';

        $total_inventory_value += $quantity * $price;

        if ($status === 'low_stock') {
          $low_stock_inventory_items++;
        }
        elseif ($status === 'out_of_stock') {
          $out_of_stock_inventory_items++;
        }
        else {
          $available_inventory_items++;
        }

        if (in_array($status, ['low_stock', 'out_of_stock'], TRUE)) {
          $hostel = $item->get('field_inventory_hostel')->entity;
          $inventory_alert_items[] = [
            'id' => $item->id(),
            'name' => $item->label(),
            'hostel' => $hostel ? $hostel->label() : '-',
            'quantity' => $item->get('field_inventory_quantity')->value,
            'unit' => $item->get('field_inventory_unit')->value,
            'minimum_stock' => $item->get('field_inventory_minimum_stock')->value ?: '0',
            'status' => $status,
            'restock_url' => Url::fromRoute('node.add', ['node_type' => 'stock_movement'], [
              'query' => ['inventory' => $item->id()],
            ])->toString(),
          ];
        }
      }
    }

    $chart_data = [
      'expenseCategories' => [
        'labels' => array_keys($expense_by_category),
        'values' => array_values($expense_by_category),
      ],
      'inventoryHealth' => [
        'available' => $available_inventory_items,
        'lowStock' => $low_stock_inventory_items,
        'outOfStock' => $out_of_stock_inventory_items,
      ],
    ];

    return [
      '#theme' => 'hostel_owner_dashboard',
      '#owner_name' => $this->currentUser->getDisplayName(),
      '#total_hostels' => count($all_hostels),
      '#total_staff' => $staff_stats['total'],
      '#active_staff' => $staff_stats['active'],
      '#inactive_staff' => $staff_stats['inactive'],
      '#total_tenants' => $tenant_stats['total'],
      '#active_tenants' => $tenant_stats['active'],
      '#inactive_tenants' => $tenant_stats['inactive'],
      '#total_expenses' => '₹' . number_format($total_expense_amount, 2),
      '#monthly_rent_expected' => '₹' . number_format($monthly_rent_expected, 2),
      '#monthly_salary_total' => '₹' . number_format($monthly_salary_total, 2),
      '#total_rent_collected' => '₹' . number_format($total_rent_collected, 2),
      '#total_inventory_items' => $total_inventory_items,
      '#low_stock_inventory_items' => $low_stock_inventory_items,
      '#out_of_stock_inventory_items' => $out_of_stock_inventory_items,
      '#inventory_alert_items' => $inventory_alert_items,
      '#total_inventory_value' => '₹' . number_format($total_inventory_value, 2),
      '#hostels' => $hostel_data,
      '#filter_hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#chart_data' => $chart_data,
      '#attached' => [
        'library' => [
          'hostel_management/owner_dashboard',
          'hostel_management/dashboard_charts',
        ],
        'drupalSettings' => [
          'hostelDashboard' => $chart_data,
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Gets total, active, and inactive entity counts for an Owner.
   */
  protected function getEntityStats(
    string $bundle,
    string $hostel_field,
    string $status_field,
    array $hostel_ids
  ): array {
    $stats = [
      'total' => 0,
      'active' => 0,
      'inactive' => 0,
    ];

    if (empty($hostel_ids)) {
      return $stats;
    }

    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundle)
      ->condition($hostel_field . '.target_id', $hostel_ids, 'IN')
      ->condition('status', 1);

    $stats['total'] = (int) (clone $query)->count()->execute();
    $stats['active'] = (int) (clone $query)->condition($status_field, 'active')->count()->execute();
    $stats['inactive'] = (int) (clone $query)->condition($status_field, 'inactive')->count()->execute();

    return $stats;
  }

}
