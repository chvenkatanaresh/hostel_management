<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Inventory Management.
 */
class InventoryController extends HostelOwnerBaseController {

  /**
   * Displays inventory belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $search = trim((string) $request->query->get('search', ''));
    $category_filter = (string) $request->query->get('category', '');
    $status_filter = (string) $request->query->get('status', '');
    $selected_hostel = (string) $request->query->get('hostel', 'all');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);

    $inventory_items = [];
    $grouped_inventory = [];
    $total_items = 0;
    $low_stock_items = 0;
    $out_of_stock_items = 0;
    $total_inventory_value = 0.0;

    if (!empty($hostel_ids)) {
      $node_storage = $this->entityTypeManager->getStorage('node');

      $base_query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'inventory')
        ->condition('field_inventory_hostel.target_id', $hostel_ids, 'IN')
        ->condition('status', 1);

      foreach ($node_storage->loadMultiple((clone $base_query)->execute()) as $item) {
        $total_items++;
        $quantity = (float) $item->get('field_inventory_quantity')->value;
        $price = (float) $item->get('field_inventory_purchase_price')->value;
        $status = $item->get('field_inventory_status')->value;

        $total_inventory_value += $quantity * $price;
        if ($status === 'low_stock') {
          $low_stock_items++;
        }
        elseif ($status === 'out_of_stock') {
          $out_of_stock_items++;
        }
      }

      $query = clone $base_query;
      if ($search !== '') {
        $query->condition('title', $search, 'CONTAINS');
      }
      if ($category_filter !== '') {
        $query->condition('field_inventory_category', $category_filter);
      }
      if (in_array($status_filter, ['available', 'low_stock', 'out_of_stock'], TRUE)) {
        $query->condition('field_inventory_status', $status_filter);
      }

      $total_results = (int) (clone $query)->count()->execute();
      $pager = $this->pagerManager->createPager($total_results, 10);
      $offset = $pager->getCurrentPage() * 10;

      $inventory_ids = $query
        ->sort('title', 'ASC')
        ->range($offset, 10)
        ->execute();

      foreach ($node_storage->loadMultiple($inventory_ids) as $item) {
        $hostel = $item->get('field_inventory_hostel')->entity;
        $category = (string) $item->get('field_inventory_category')->value;
        $status = (string) $item->get('field_inventory_status')->value;
        $unit = (string) $item->get('field_inventory_unit')->value;
        $date = $item->get('field_inventory_purchase_date')->value;

        $row = [
          'id' => $item->id(),
          'name' => $item->label(),
          'hostel' => $hostel ? $hostel->label() : '-',
          'category' => ucwords(str_replace('_', ' ', $category)),
          'quantity' => (string) (int) round((float) $item->get('field_inventory_quantity')->value),
          'minimum_stock' => (string) (int) round((float) ($item->get('field_inventory_minimum_stock')->value ?: 0)),
          'unit' => ucfirst($unit),
          'purchase_price' => '₹' . number_format((float) $item->get('field_inventory_purchase_price')->value, 2),
          'purchase_date' => $date ? date('d M Y', strtotime($date)) : '-',
          'status' => ucwords(str_replace('_', ' ', $status)),
          'status_class' => 'inventory-status--' . $status,
          'restock_url' => Url::fromRoute('node.add', ['node_type' => 'stock_movement'], [
            'query' => ['inventory' => $item->id()],
          ])->toString(),
          'view_url' => Url::fromRoute('hostel_management.inventory_view', ['node' => $item->id()])->toString(),
          'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $item->id()])->toString(),
          'delete_url' => Url::fromRoute('entity.node.delete_form', ['node' => $item->id()])->toString(),
        ];

        $inventory_items[] = $row;
        $hostel_key = $hostel ? (string) $hostel->id() : '0';
        if (!isset($grouped_inventory[$hostel_key])) {
          $grouped_inventory[$hostel_key] = [
            'hostel_name' => $hostel ? $hostel->label() : 'Unassigned Hostel',
            'items' => [],
          ];
        }
        $grouped_inventory[$hostel_key]['items'][] = $row;
      }
    }

    return [
      '#theme' => 'hostel_inventory_list',
      '#inventory_items' => $inventory_items,
      '#grouped_inventory' => array_values($grouped_inventory),
      '#total_items' => $total_items,
      '#low_stock_items' => $low_stock_items,
      '#out_of_stock_items' => $out_of_stock_items,
      '#total_inventory_value' => '₹' . number_format($total_inventory_value, 2),
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#search' => $search,
      '#category_filter' => $category_filter,
      '#status_filter' => $status_filter,
      '#add_inventory_url' => Url::fromRoute('node.add', ['node_type' => 'inventory'])->toString(),
      '#pager' => ['#type' => 'pager'],
      '#attached' => [
        'library' => [
          'hostel_management/inventory_management',
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Renders a card-style Inventory item detail for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'inventory') {
      throw new NotFoundHttpException();
    }

    $hostel = $node->get('field_inventory_hostel')->entity;
    $category = (string) $node->get('field_inventory_category')->value;
    $status = (string) ($node->get('field_inventory_status')->value ?: 'available');
    $unit = (string) $node->get('field_inventory_unit')->value;
    $date = $node->get('field_inventory_purchase_date')->value;

    return [
      '#theme' => 'hostel_inventory_card',
      '#name' => $node->label(),
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#category' => ucwords(str_replace('_', ' ', $category)),
      '#quantity' => $node->get('field_inventory_quantity')->value ?: '0',
      '#minimum_stock' => $node->get('field_inventory_minimum_stock')->value ?: '0',
      '#unit' => ucfirst($unit),
      '#purchase_price' => '₹' . number_format((float) $node->get('field_inventory_purchase_price')->value, 2),
      '#purchase_date' => $date ? date('d M Y', strtotime($date)) : '-',
      '#supplier' => $node->get('field_inventory_supplier')->value ?: '-',
      '#supplier_phone' => $node->get('field_inventory_supplier_phone')->value ?: '-',
      '#description' => (string) $node->get('field_inventory_description')->value,
      '#status' => ucwords(str_replace('_', ' ', $status)),
      '#status_class' => 'inventory-status--' . $status,
      '#restock_url' => Url::fromRoute('node.add', ['node_type' => 'stock_movement'], [
        'query' => ['inventory' => $node->id()],
      ])->toString(),
      '#edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
          'hostel_management/inventory_management',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
