<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Stock Movement History.
 */
class StockMovementController extends HostelOwnerBaseController {

  /**
   * Displays stock movements belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $selected_hostel = (string) $request->query->get('hostel', 'all');
    $type_filter = (string) $request->query->get('type', '');
    $inventory_filter = (string) $request->query->get('inventory', '');
    $search = trim((string) $request->query->get('search', ''));

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);

    $movements = [];
    $total_movements = 0;

    if (!empty($hostel_ids)) {
      $node_storage = $this->entityTypeManager->getStorage('node');

      $inventory_query = $node_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('type', 'inventory')
        ->condition('status', 1)
        ->condition('field_inventory_hostel.target_id', $hostel_ids, 'IN');

      if ($inventory_filter !== '' && is_numeric($inventory_filter)) {
        $inventory_query->condition('nid', (int) $inventory_filter);
      }

      $inventory_ids = $inventory_query->execute();

      if (!empty($inventory_ids)) {
        $query = $node_storage->getQuery()
          ->accessCheck(TRUE)
          ->condition('type', 'stock_movement')
          ->condition('status', 1)
          ->condition('field_movement_inventory.target_id', $inventory_ids, 'IN');

        if (in_array($type_filter, ['stock_in', 'stock_out', 'adjustment'], TRUE)) {
          $query->condition('field_movement_type', $type_filter);
        }

        if ($search !== '') {
          $or = $query->orConditionGroup()
            ->condition('title', $search, 'CONTAINS')
            ->condition('field_movement_reason', $search, 'CONTAINS');
          $query->condition($or);
        }

        $total_movements = (int) (clone $query)->count()->execute();
        $pager = $this->pagerManager->createPager($total_movements, 10);
        $offset = $pager->getCurrentPage() * 10;

        $movement_ids = $query
          ->sort('field_movement_date', 'DESC')
          ->sort('created', 'DESC')
          ->sort('nid', 'DESC')
          ->range($offset, 10)
          ->execute();

        foreach ($node_storage->loadMultiple($movement_ids) as $movement) {
          $inventory = $movement->get('field_movement_inventory')->entity;
          $hostel = ($inventory && !$inventory->get('field_inventory_hostel')->isEmpty())
            ? $inventory->get('field_inventory_hostel')->entity
            : NULL;

          $type = (string) $movement->get('field_movement_type')->value;
          $quantity = $movement->get('field_movement_quantity')->value;
          $date = $movement->get('field_movement_date')->value;

          $movements[] = [
            'title' => $movement->label(),
            'inventory' => $inventory ? $inventory->label() : '-',
            'hostel' => $hostel ? $hostel->label() : '-',
            'type' => ucwords(str_replace('_', ' ', $type)),
            'type_class' => 'movement-type--' . $type,
            'quantity' => $quantity,
            'date' => $date ? date('d M Y', strtotime($date)) : '-',
            'reason' => $movement->get('field_movement_reason')->value ?: '-',
            'view_url' => Url::fromRoute('hostel_management.stock_movement_view', ['node' => $movement->id()])->toString(),
          ];
        }
      }
    }

    return [
      '#theme' => 'hostel_stock_movement_list',
      '#movements' => $movements,
      '#grouped_movements' => $this->groupRowsByHostel($movements),
      '#total_movements' => $total_movements,
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#type_filter' => $type_filter,
      '#search' => $search,
      '#add_movement_url' => Url::fromRoute('node.add', ['node_type' => 'stock_movement'])->toString(),
      '#pager' => ['#type' => 'pager'],
      '#attached' => [
        'library' => [
          'hostel_management/stock_movement',
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Renders a card-style Stock Movement detail for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'stock_movement') {
      throw new NotFoundHttpException();
    }

    $inventory = $node->get('field_movement_inventory')->entity;
    $hostel = ($inventory && !$inventory->get('field_inventory_hostel')->isEmpty())
      ? $inventory->get('field_inventory_hostel')->entity
      : NULL;
    $unit = ($inventory && !$inventory->get('field_inventory_unit')->isEmpty())
      ? ucfirst((string) $inventory->get('field_inventory_unit')->value)
      : '';
    $type = (string) $node->get('field_movement_type')->value;
    $date = $node->get('field_movement_date')->value;
    $owner = $node->getOwner();

    return [
      '#theme' => 'hostel_stock_movement_card',
      '#title' => $node->label(),
      '#inventory' => $inventory ? $inventory->label() : '-',
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#type' => ucwords(str_replace('_', ' ', $type)),
      '#type_class' => 'movement-type--' . $type,
      '#quantity' => (string) (int) round((float) $node->get('field_movement_quantity')->value),
      '#unit' => $unit,
      '#date' => $date ? date('d M Y', strtotime($date)) : '-',
      '#recorded_by' => $owner ? $owner->getDisplayName() : '-',
      '#reason' => $node->get('field_movement_reason')->value ?: '',
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
          'hostel_management/stock_movement',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
