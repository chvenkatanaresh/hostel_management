<?php

/**
 * @file
 * Drush script to seed a realistic demo Hostel with images and sample records.
 *
 * Run via:
 *   ddev drush scr web/modules/custom/hostel_management/scripts/seed-demo-hostel.php
 */

use Drupal\Core\File\FileExists;
use Drupal\file\Entity\File;
use Drupal\node\Entity\Node;
use Drupal\user\Entity\User;

$module_path = \Drupal::service('extension.list.module')->getPath('hostel_management');
$file_system = \Drupal::service('file_system');

/**
 * Helper to copy a local module image into public:// and return a File entity.
 */
$create_image = static function (string $source_rel, string $dest_uri) use ($module_path, $file_system): ?File {
  $source = DRUPAL_ROOT . '/' . $module_path . '/' . $source_rel;
  if (!file_exists($source)) {
    return NULL;
  }

  $dir = $file_system->dirname($dest_uri);
  $file_system->prepareDirectory($dir, $file_system::CREATE_DIRECTORY | $file_system::MODIFY_PERMISSIONS);
  $uri = $file_system->copy($source, $dest_uri, FileExists::Replace);

  $file = File::create([
    'uri' => $uri,
    'status' => 1,
  ]);
  $file->save();
  return $file;
};

// 1. Find an existing Owner user or create demo_owner.
$owner_ids = \Drupal::entityQuery('user')
  ->accessCheck(FALSE)
  ->condition('roles', 'owner')
  ->condition('status', 1)
  ->range(0, 1)
  ->execute();

if (!empty($owner_ids)) {
  $owner = User::load(reset($owner_ids));
  echo "Using existing Owner user: {$owner->getAccountName()} (uid {$owner->id()})\n";
}
else {
  $owner = User::create([
    'name' => 'demo_owner',
    'mail' => 'owner@nestflow.demo',
    'pass' => 'DemoOwner@2026',
    'status' => 1,
    'roles' => ['owner'],
  ]);
  $owner->save();
  echo "Created Owner user: demo_owner / DemoOwner@2026 (uid {$owner->id()})\n";
}

// 2. Check if demo hostel already exists.
$existing = \Drupal::entityQuery('node')
  ->accessCheck(FALSE)
  ->condition('type', 'hostel')
  ->condition('title', 'Aurora Urban Residency & Hostel')
  ->execute();

if (!empty($existing)) {
  $nid = reset($existing);
  echo "Demo hostel already exists (nid {$nid}). Public URL: /hostel/{$nid}\n";
  return;
}

// 3. Upload demo images.
$banner_file = $create_image('images/nestflow-hero-banner.jpg', 'public://hostels/banners/aurora-banner.jpg');

$gallery_items = [];
$gallery_defs = [
  ['images/demo/room-twin.jpg', 'public://hostels/gallery/aurora-twin-room.jpg', '2-Sharing Deluxe AC Twin Room', 'Modern 2-sharing twin room with study desks'],
  ['images/demo/room-pod-dorm.jpg', 'public://hostels/gallery/aurora-pod-dorm.jpg', '4-Bed Oak Capsule Pod Dormitory', '4-bed pod dorm with privacy curtains and lockers'],
  ['images/demo/dining-lounge.jpg', 'public://hostels/gallery/aurora-dining-lounge.jpg', 'Co-Working Lounge & Dining Hall', 'Bright dining hall and community lounge'],
];
foreach ($gallery_defs as [$src, $dest, $title, $alt]) {
  if ($f = $create_image($src, $dest)) {
    $gallery_items[] = ['target_id' => $f->id(), 'title' => $title, 'alt' => $alt];
  }
}

$facility_items = [];
$facility_defs = [
  ['images/demo/facility-study-wifi.jpg', 'public://hostels/facilities/aurora-study-wifi.jpg', 'High-Speed Fiber Wi-Fi & Study Zone', '300 Mbps dual-band Wi-Fi with quiet ergonomic workspaces and power backup.'],
  ['images/demo/facility-laundry.jpg', 'public://hostels/facilities/aurora-laundry.jpg', 'Self-Service Laundry & Housekeeping', 'Commercial front-load washers, dryers, and daily room housekeeping included.'],
  ['images/demo/facility-security.jpg', 'public://hostels/facilities/aurora-security.jpg', '24/7 Keycard Access & CCTV Security', 'Biometric/keycard entry, 24x7 front desk, and full-floor CCTV coverage.'],
];
foreach ($facility_defs as [$src, $dest, $title, $alt]) {
  if ($f = $create_image($src, $dest)) {
    $facility_items[] = ['target_id' => $f->id(), 'title' => $title, 'alt' => $alt];
  }
}

// 4. Create the Demo Hostel node.
$hostel = Node::create([
  'type' => 'hostel',
  'title' => 'Aurora Urban Residency & Hostel',
  'status' => 1,
  'uid' => $owner->id(),
  'field_hostel_owner' => ['target_id' => $owner->id()],
  'field_hostel_subtitle' => 'Boutique Co-Living & Student Residency in Indiranagar, Bengaluru',
  'field_hostel_description' => "Designed for students, interns, and young professionals, Aurora Urban Residency blends private comfort with vibrant community spaces.\n\nEnjoy sunlit twin rooms and capsule pod dorms, home-style nutritious meals, high-speed fiber Wi-Fi, and 24/7 security just 400m from Indiranagar Metro Station.",
  'field_hostel_address' => "42, 100 Feet Road, HAL 2nd Stage\nIndiranagar, Bengaluru, Karnataka 560038",
  'field_hostel_map_query' => '100 Feet Road, Indiranagar, Bengaluru',
  'field_hostel_phone' => '+91 80 4123 7890',
  'field_hostel_email' => 'stay@auroraresidency.in',
  'field_hostel_support_phone' => '+91 98450 22110',
  'field_hostel_support_email' => 'support@auroraresidency.in',
  'field_hostel_support_hours' => 'Mon - Sun, 7:00 AM - 10:30 PM',
  'field_hostel_status' => 'active',
  'field_hostel_banner_image' => $banner_file ? ['target_id' => $banner_file->id(), 'alt' => 'Aurora Urban Residency & Hostel'] : [],
  'field_hostel_gallery' => $gallery_items,
  'field_hostel_facility_images' => $facility_items,
]);
$hostel->save();
$hid = $hostel->id();

// 5. Seed Staff.
$staff_list = [
  ['Rajesh Kulkarni', '+91 98450 11223', 'rajesh@auroraresidency.in', 'Senior Hostel Warden', '2024-03-01', 28000, 'active'],
  ['Lakshmi Narayanan', '+91 98450 33445', 'lakshmi@auroraresidency.in', 'Head Chef', '2024-05-15', 24000, 'active'],
  ['Suresh Gowda', '+91 98450 55667', '', 'Housekeeping Supervisor', '2025-01-10', 18000, 'active'],
  ['Manoj Kumar', '+91 98450 77889', '', 'Night Security Officer', '2025-02-01', 16500, 'inactive'],
];
foreach ($staff_list as [$name, $phone, $email, $desig, $date, $sal, $status]) {
  Node::create([
    'type' => 'staff',
    'title' => $name,
    'status' => 1,
    'uid' => $owner->id(),
    'field_staff_hostel' => ['target_id' => $hid],
    'field_staff_phone' => $phone,
    'field_staff_email' => $email,
    'field_staff_designation' => $desig,
    'field_staff_joining_date' => $date,
    'field_staff_salary' => $sal,
    'field_staff_status' => $status,
  ])->save();
}

// 6. Seed Tenants.
$tenant_list = [
  ['Aarav Sharma', '201-A', '+91 99001 10001', 'aarav.sharma@example.com', '2025-06-01', 13500, 25000, 'active'],
  ['Priya Nair', '201-B', '+91 99001 10002', 'priya.nair@example.com', '2025-07-01', 13500, 25000, 'active'],
  ['Rohan Deshmukh', '104-P1', '+91 99001 10003', 'rohan.d@example.com', '2025-08-15', 9500, 15000, 'active'],
  ['Sneha Iyer', '104-P2', '+91 99001 10004', 'sneha.iyer@example.com', '2025-09-01', 9500, 15000, 'active'],
  ['Karthik Reddy', '302-A', '+91 99001 10005', 'karthik.r@example.com', '2025-10-01', 14000, 25000, 'active'],
  ['Vikram Mehta', '102-P4', '+91 99001 10006', 'vikram.m@example.com', '2024-11-01', 9000, 15000, 'inactive'],
];
$tenant_nids = [];
foreach ($tenant_list as [$name, $room, $phone, $email, $date, $rent, $dep, $status]) {
  $t = Node::create([
    'type' => 'tenant',
    'title' => $name,
    'status' => 1,
    'uid' => $owner->id(),
    'field_tenant_hostel' => ['target_id' => $hid],
    'field_tenant_room' => $room,
    'field_tenant_phone' => $phone,
    'field_tenant_email' => $email,
    'field_tenant_joining_date' => $date,
    'field_tenant_monthly_rent' => $rent,
    'field_tenant_security_deposit' => $dep,
    'field_tenant_status' => $status,
  ]);
  $t->save();
  $tenant_nids[$name] = $t->id();
}

// 6b. Seed Tenant Rent Payment Logs.
$rent_logs = [
  ['Aarav Sharma', 13500, '2026-12-01', '2026-12-31', 'upi', '2026-12-02', 'paid', 'UPI-94820112'],
  ['Priya Nair', 13500, '2026-12-01', '2026-12-31', 'bank_transfer', '2026-12-01', 'paid', 'NEFT-77120455'],
  ['Rohan Deshmukh', 5000, '2026-12-01', '2026-12-31', 'cash', '2026-12-02', 'partial', 'CASH-REC-041'],
  ['Sneha Iyer', 9500, '2026-12-01', '2026-12-31', 'upi', '2026-12-03', 'pending', ''],
];
foreach ($rent_logs as [$tname, $amt, $start, $end, $ptype, $rec, $rstatus, $ref]) {
  if (!isset($tenant_nids[$tname])) {
    continue;
  }
  Node::create([
    'type' => 'tenant_rent',
    'title' => "Rental for {$tname}",
    'status' => 1,
    'uid' => $owner->id(),
    'field_rent_hostel' => ['target_id' => $hid],
    'field_rent_tenant' => ['target_id' => $tenant_nids[$tname]],
    'field_rent_amount' => $amt,
    'field_rent_period_start' => $start,
    'field_rent_period_end' => $end,
    'field_rent_payment_type' => $ptype,
    'field_rent_received_on' => $rec,
    'field_rent_status' => $rstatus,
    'field_rent_reference' => $ref,
  ])->save();
}

// 7. Seed Expenses.
$expense_list = [
  ['BESCOM Monthly Electricity Bill', 'electricity', 34500, '2026-11-28', 'bank_transfer', 'Main meter + common area AC usage'],
  ['Fresh Groceries & Dairy Supply', 'food', 48200, '2026-11-25', 'upi', 'Weekly kitchen vegetables, rice, and dairy'],
  ['ACT Fibernet Commercial 300 Mbps', 'internet', 4999, '2026-11-20', 'card', 'Dual-router fiber internet subscription'],
  ['Solar Water Heater Servicing', 'maintenance', 6500, '2026-11-18', 'cash', 'Quarterly rooftop solar maintenance'],
  ['EcoClean Housekeeping Supplies', 'cleaning', 5400, '2026-11-12', 'upi', 'Floor disinfectants and sanitizers'],
  ['BWSSB Water Tanker Top-Up', 'water', 3200, '2026-11-08', 'cash', 'Supplementary tanker delivery'],
];
foreach ($expense_list as [$title, $cat, $amt, $date, $mode, $desc]) {
  Node::create([
    'type' => 'expense',
    'title' => $title,
    'status' => 1,
    'uid' => $owner->id(),
    'field_expense_hostel' => ['target_id' => $hid],
    'field_expense_category' => $cat,
    'field_expense_amount' => $amt,
    'field_expense_date' => $date,
    'field_expense_payment_mode' => $mode,
    'field_expense_description' => $desc,
  ])->save();
}

// 8. Seed Inventory + Stock Movements.
$inventory_defs = [
  ['King Koil Orthopedic Mattresses', 'bedding', 24, 5, 'pieces', 6500, '2025-05-10', 'SleepWell Distributors', '+91 98451 10011', 'available'],
  ['12W Philips LED Bulbs', 'electrical', 40, 10, 'pieces', 180, '2026-08-14', 'Metro Electricals', '+91 98451 20022', 'available'],
  ['Commercial LPG Cylinders (19kg)', 'kitchen', 3, 4, 'units', 1950, '2026-11-15', 'Indane Commercial Agency', '+91 98451 30033', 'low_stock'],
  ['Liquid Floor Disinfectant (5L)', 'cleaning', 0, 3, 'litres', 420, '2026-10-05', 'EcoClean Supplies', '+91 98451 40044', 'out_of_stock'],
  ['Cotton Bed Sheet & Pillow Sets', 'bedding', 32, 8, 'sets', 850, '2026-06-22', 'LinenCraft India', '+91 98451 50055', 'available'],
];

$lpg_nid = NULL;
foreach ($inventory_defs as [$name, $cat, $qty, $min, $unit, $price, $date, $sup, $sphone, $status]) {
  $inv = Node::create([
    'type' => 'inventory',
    'title' => $name,
    'status' => 1,
    'uid' => $owner->id(),
    'field_inventory_hostel' => ['target_id' => $hid],
    'field_inventory_category' => $cat,
    'field_inventory_quantity' => $qty,
    'field_inventory_minimum_stock' => $min,
    'field_inventory_unit' => $unit,
    'field_inventory_purchase_price' => $price,
    'field_inventory_purchase_date' => $date,
    'field_inventory_supplier' => $sup,
    'field_inventory_supplier_phone' => $sphone,
    'field_inventory_status' => $status,
  ]);
  $inv->save();
  if ($name === 'Commercial LPG Cylinders (19kg)') {
    $lpg_nid = $inv->id();
  }
}

if ($lpg_nid) {
  Node::create([
    'type' => 'stock_movement',
    'title' => 'Kitchen Refill Delivery',
    'status' => 1,
    'uid' => $owner->id(),
    'field_movement_inventory' => ['target_id' => $lpg_nid],
    'field_movement_type' => 'stock_in',
    'field_movement_quantity' => 2,
    'field_movement_date' => '2026-11-15',
    'field_movement_reason' => 'Weekly commercial kitchen gas cylinder delivery',
  ])->save();
}

echo "Seeded demo hostel '{$hostel->label()}' (nid {$hid})!\n";
echo "Public Hostel Home Page: /hostel/{$hid}\n";
echo "Owner Dashboard: /owner/dashboard\n";
