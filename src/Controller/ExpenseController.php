<?php

namespace Drupal\hostel_management\Controller;

use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for Owner Expense Management.
 */
class ExpenseController extends HostelOwnerBaseController {

  /**
   * Displays expenses belonging to the current Owner.
   */
  public function listing() {
    $uid = $this->currentUser->id();
    $request = $this->requestStack->getCurrentRequest();
    $search = trim((string) $request->query->get('search', ''));
    $category_filter = (string) $request->query->get('category', '');
    $payment_filter = (string) $request->query->get('payment_mode', '');
    $selected_hostel = (string) $request->query->get('hostel', 'all');

    $all_hostels = $this->getOwnerHostels();
    $hostel_ids = $this->resolveSelectedHostelIds($all_hostels, $selected_hostel);

    $expenses = [];
    $total_expenses = 0;
    $total_amount = 0.0;

    if (!empty($hostel_ids)) {
      $node_storage = $this->entityTypeManager->getStorage('node');

      $query = $node_storage->getQuery()
        ->accessCheck(TRUE)
        ->condition('type', 'expense')
        ->condition('field_expense_hostel.target_id', $hostel_ids, 'IN')
        ->condition('status', 1);

      if ($search !== '') {
        $query->condition('title', $search, 'CONTAINS');
      }
      if ($category_filter !== '') {
        $query->condition('field_expense_category', $category_filter);
      }
      if ($payment_filter !== '') {
        $query->condition('field_expense_payment_mode', $payment_filter);
      }

      $total_expenses = (int) (clone $query)->count()->execute();

      $all_ids = (clone $query)->execute();
      foreach ($node_storage->loadMultiple($all_ids) as $expense) {
        $total_amount += (float) $expense->get('field_expense_amount')->value;
      }

      $pager = $this->pagerManager->createPager($total_expenses, 10);
      $offset = $pager->getCurrentPage() * 10;

      $expense_ids = $query
        ->sort('field_expense_date', 'DESC')
        ->range($offset, 10)
        ->execute();

      foreach ($node_storage->loadMultiple($expense_ids) as $expense) {
        $hostel = $expense->get('field_expense_hostel')->entity;
        $amount = (float) $expense->get('field_expense_amount')->value;
        $date = $expense->get('field_expense_date')->value;
        $category = (string) $expense->get('field_expense_category')->value;
        $payment_mode = (string) $expense->get('field_expense_payment_mode')->value;

        $expenses[] = [
          'title' => $expense->label(),
          'hostel' => $hostel ? $hostel->label() : '-',
          'category' => ucwords(str_replace('_', ' ', $category)),
          'amount' => '₹' . number_format($amount, 2),
          'date' => $date ? date('d M Y', strtotime($date)) : '-',
          'payment_mode' => ucwords(str_replace('_', ' ', $payment_mode)),
          'view_url' => Url::fromRoute('hostel_management.expense_view', ['node' => $expense->id()])->toString(),
          'edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $expense->id()])->toString(),
          'delete_url' => Url::fromRoute('entity.node.delete_form', ['node' => $expense->id()])->toString(),
        ];
      }
    }

    return [
      '#theme' => 'hostel_expense_list',
      '#expenses' => $expenses,
      '#grouped_expenses' => $this->groupRowsByHostel($expenses),
      '#total_expenses' => $total_expenses,
      '#total_amount' => '₹' . number_format($total_amount, 2),
      '#hostels' => $this->buildHostelFilterOptions($all_hostels),
      '#selected_hostel' => $selected_hostel,
      '#search' => $search,
      '#category_filter' => $category_filter,
      '#payment_filter' => $payment_filter,
      '#add_expense_url' => Url::fromRoute('node.add', ['node_type' => 'expense'])->toString(),
      '#pager' => ['#type' => 'pager'],
      '#attached' => [
        'library' => [
          'hostel_management/expense_management',
        ],
      ],
      '#cache' => [
        'contexts' => ['user', 'url.query_args'],
        'tags' => ['node_list', 'user:' . $uid],
      ],
    ];
  }

  /**
   * Renders a card-style Expense summary for modal view.
   */
  public function viewModal(NodeInterface $node) {
    if ($node->bundle() !== 'expense') {
      throw new NotFoundHttpException();
    }

    $hostel = $node->get('field_expense_hostel')->entity;
    $amount = (float) $node->get('field_expense_amount')->value;
    $date = $node->get('field_expense_date')->value;
    $category = (string) $node->get('field_expense_category')->value;
    $payment_mode = (string) $node->get('field_expense_payment_mode')->value;

    $receipt_url = '';
    $receipt_name = '';
    if (!$node->get('field_expense_receipt')->isEmpty()) {
      $file = $node->get('field_expense_receipt')->entity;
      if ($file) {
        $receipt_url = \Drupal::service('file_url_generator')->generateAbsoluteString($file->getFileUri());
        $receipt_name = $file->getFilename();
      }
    }

    return [
      '#theme' => 'hostel_expense_card',
      '#title' => $node->label(),
      '#hostel' => $hostel ? $hostel->label() : '-',
      '#category' => ucwords(str_replace('_', ' ', $category)),
      '#amount' => '₹' . number_format($amount, 2),
      '#date' => $date ? date('d M Y', strtotime($date)) : '-',
      '#payment_mode' => ucwords(str_replace('_', ' ', $payment_mode)),
      '#description' => (string) $node->get('field_expense_description')->value,
      '#receipt_url' => $receipt_url,
      '#receipt_name' => $receipt_name,
      '#edit_url' => Url::fromRoute('entity.node.edit_form', ['node' => $node->id()])->toString(),
      '#attached' => [
        'library' => [
          'hostel_management/tenant_rent',
          'hostel_management/expense_management',
        ],
      ],
      '#cache' => [
        'tags' => ['node:' . $node->id()],
      ],
    ];
  }

}
