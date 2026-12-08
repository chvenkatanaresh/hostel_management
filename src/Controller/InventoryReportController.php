<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provides hostel-wise inventory reports.
 */
class InventoryReportController extends HostelOwnerBaseController {

  /**
   * Displays inventory report for the current owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $data = $this->buildReportData();

    $export_query = array_filter([
      'hostel' => $data['selected_hostel'] !== 'all' ? $data['selected_hostel'] : NULL,
      'date_from' => $data['date_from'] !== '' ? $data['date_from'] : NULL,
      'date_to' => $data['date_to'] !== '' ? $data['date_to'] : NULL,
    ]);

    return [
      '#theme' => 'hostel_inventory_report',
      '#reports' => $data['reports'],
      '#overall_items' => $data['overall_items'],
      '#overall_low_stock' => $data['overall_low_stock'],
      '#overall_out_of_stock' => $data['overall_out_of_stock'],
      '#overall_value' => '₹' . number_format($data['overall_value'], 2),
      '#hostels' => $this->buildHostelFilterOptions($data['hostels']),
      '#selected_hostel' => $data['selected_hostel'],
      '#date_from' => $data['date_from'],
      '#date_to' => $data['date_to'],
      '#export_url' => Url::fromRoute('hostel_management.inventory_report_export', [], [
        'query' => $export_query,
      ])->toString(),
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
      '#attached' => [
        'library' => [
          'hostel_management/owner_dashboard',
        ],
      ],
    ];
  }

  /**
   * Exports the filtered hostel-wise inventory report as CSV.
   */
  public function exportCsv(): Response {
    $data = $this->buildReportData();

    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, [
      'Hostel Name',
      'Total Items',
      'Low Stock',
      'Out of Stock',
      'Inventory Value (INR)',
    ]);

    foreach ($data['reports'] as $report) {
      fputcsv($handle, [
        $report['hostel'],
        $report['total_items'],
        $report['low_stock'],
        $report['out_of_stock'],
        number_format($report['raw_value'], 2, '.', ''),
      ]);
    }

    fputcsv($handle, [
      'Total',
      $data['overall_items'],
      $data['overall_low_stock'],
      $data['overall_out_of_stock'],
      number_format($data['overall_value'], 2, '.', ''),
    ]);

    rewind($handle);
    $csv = stream_get_contents($handle);
    fclose($handle);

    $response = new Response($csv);
    $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
    $response->headers->set('Content-Disposition', 'attachment; filename="inventory-report.csv"');
    return $response;
  }

  /**
   * Builds filtered hostel-wise inventory report metrics.
   */
  protected function buildReportData(): array {
    $hostels = $this->getOwnerHostels();
    $node_storage = $this->entityTypeManager->getStorage('node');

    $request = $this->requestStack->getCurrentRequest();
    $selected_hostel = (string) $request->query->get('hostel', 'all');
    $date_from = (string) $request->query->get('date_from', '');
    $date_to = (string) $request->query->get('date_to', '');

    $reports = [];
    $overall_items = 0;
    $overall_low_stock = 0;
    $overall_out_of_stock = 0;
    $overall_value = 0.0;

    foreach ($hostels as $hostel) {
      if ($selected_hostel !== 'all' && (string) $hostel->id() !== $selected_hostel) {
        continue;
      }

      $inventory_query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'inventory')
        ->condition('status', 1)
        ->condition('field_inventory_hostel.target_id', $hostel->id());

      if ($date_from !== '') {
        $inventory_query->condition('field_inventory_purchase_date.value', $date_from, '>=');
      }
      if ($date_to !== '') {
        $inventory_query->condition('field_inventory_purchase_date.value', $date_to, '<=');
      }

      $inventory_ids = $inventory_query->execute();
      $inventory_items = $node_storage->loadMultiple($inventory_ids);

      $total_items = count($inventory_items);
      $low_stock = 0;
      $out_of_stock = 0;
      $inventory_value = 0.0;

      foreach ($inventory_items as $item) {
        $status = $item->get('field_inventory_status')->value;
        if ($status === 'low_stock') {
          $low_stock++;
        }
        elseif ($status === 'out_of_stock') {
          $out_of_stock++;
        }

        $quantity = (float) $item->get('field_inventory_quantity')->value;
        $price = (float) $item->get('field_inventory_purchase_price')->value;
        $inventory_value += $quantity * $price;
      }

      $reports[] = [
        'hostel' => $hostel->label(),
        'total_items' => $total_items,
        'low_stock' => $low_stock,
        'out_of_stock' => $out_of_stock,
        'raw_value' => $inventory_value,
        'inventory_value' => '₹' . number_format($inventory_value, 2),
        'low_stock_url' => Url::fromRoute('hostel_management.inventory_list', [], [
          'query' => ['hostel' => $hostel->id(), 'status' => 'low_stock'],
        ])->toString(),
        'out_of_stock_url' => Url::fromRoute('hostel_management.inventory_list', [], [
          'query' => ['hostel' => $hostel->id(), 'status' => 'out_of_stock'],
        ])->toString(),
        'view_url' => Url::fromRoute('hostel_management.inventory_list', [], [
          'query' => ['hostel' => $hostel->id()],
        ])->toString(),
      ];

      $overall_items += $total_items;
      $overall_low_stock += $low_stock;
      $overall_out_of_stock += $out_of_stock;
      $overall_value += $inventory_value;
    }

    return [
      'reports' => $reports,
      'overall_items' => $overall_items,
      'overall_low_stock' => $overall_low_stock,
      'overall_out_of_stock' => $overall_out_of_stock,
      'overall_value' => $overall_value,
      'hostels' => $hostels,
      'selected_hostel' => $selected_hostel,
      'date_from' => $date_from,
      'date_to' => $date_to,
    ];
  }

}
