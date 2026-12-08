# Hostel Management

A multi-hostel operations suite for Drupal 10 and 11 that provides a dedicated
owner portal for managing hostels, staff, tenants, rent collection, expenses,
inventory, and stock movements.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/hostel_management).

Submit bug reports and feature suggestions, or track changes in the
[issue queue](https://www.drupal.org/project/issues/hostel_management).

## Features

- **Owner Dashboard (`/owner/dashboard`):** Real-time summary cards and charts
  for hostels, active tenants, staff, rent collection, expenses, and low-stock
  alerts.
- **Hostel & Public Landing Pages:** Manage multiple hostels per owner with
  dedicated public showcase pages (`/hostel/{node}`).
- **Tenant & Staff Management (`/owner/tenants`, `/owner/staff`):** Track rooms,
  joining/exit dates, monthly rent/salary, photos, and private address proof
  documents.
- **Tenant Rental History (`/owner/tenant-rents`):** Record and filter rent
  payments with current-month Paid/Pending indicators and quick rent collection.
- **Expenses (`/owner/expenses`):** Track hostel-wise expenses with categories,
  payment modes, and receipt uploads.
- **Inventory & Stock Movements (`/owner/inventory`, `/owner/stock-movements`,
  `/owner/inventory-report`):** Track stock quantities, minimum thresholds,
  automated stock updates, movement history, and CSV report export.
- **Hostel User Profile Submodule (`hostel_user_profile`):** Optional submodule
  adding First Name, Last Name, Phone, Address, City, State, PIN Code, and Bio
  fields with a modern user profile template and modal edit form.

## Requirements

This module requires the following modules:

- Core modules: `node`, `user`, `field`, `datetime`, `telephone`, `file`, `image`
- Contributed module: [Paragraphs](https://www.drupal.org/project/paragraphs)

## Installation

Install as you would normally install a contributed Drupal module. Visit
[Installing Modules](https://www.drupal.org/node/1897420) for further
information.

```bash
composer require drupal/hostel_management
drush en hostel_management -y
```

## Configuration

1. Assign the **Owner** role (or grant `access hostel owner dashboard`) to
   hostel owner accounts.
2. Create one or more **Hostel** nodes and assign the **Hostel Owner** field.
3. Configure Drupal's private file system (`$settings['file_private_path']`) in
   `settings.php` to store Tenant and Staff photos and Address Proofs privately.
4. Access the owner portal at `/owner/dashboard`.

## Maintainers

- Current maintainers:
  - Venkata Naresh (`venkatanaresh-stack`)
