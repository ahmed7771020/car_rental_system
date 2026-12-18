<?php
session_start();
require_once __DIR__ . '/config/db.php';

$colStmt = $pdo->prepare("
    SELECT TABLE_NAME, COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('cars', 'payments', 'customers', 'reservations')
");
$colStmt->execute();

$colsByTable = [
    'cars' => [],
    'payments' => [],
    'customers' => [],
    'reservations' => [],
];
foreach ($colStmt->fetchAll() as $colRow) {
    $colsByTable[$colRow['TABLE_NAME']][] = $colRow['COLUMN_NAME'];
}

$carCols  = $colsByTable['cars'];
$payCols  = $colsByTable['payments'];
$custCols = $colsByTable['customers'];
$resCols  = $colsByTable['reservations'];

$hasBrand  = in_array('brand', $carCols, true);
$hasMake   = in_array('make', $carCols, true);
$hasModel  = in_array('model', $carCols, true);
$hasName   = in_array('car_name', $carCols, true);
$hasPlate  = in_array('plate_number', $carCols, true);
$hasStatus = in_array('status', $carCols, true);
$hasOffice = in_array('office_id', $carCols, true);
$yearCol   = in_array('model_year', $carCols, true) ? 'model_year' : (in_array('year', $carCols, true) ? 'year' : null);

if ($hasBrand && $hasModel) {
    $carModelExpr = "TRIM(CONCAT(COALESCE(car.brand, ''), ' ', COALESCE(car.model, '')))";
} elseif ($hasMake && $hasModel) {
    $carModelExpr = "TRIM(CONCAT(COALESCE(car.make, ''), ' ', COALESCE(car.model, '')))";
} elseif ($hasName) {
    $carModelExpr = "COALESCE(car.car_name, CONCAT('Vehicle #', car.car_id))";
} elseif ($hasModel) {
    $carModelExpr = "COALESCE(car.model, CONCAT('Vehicle #', car.car_id))";
} else {
    $carModelExpr = "CONCAT('Vehicle #', car.car_id)";
}

$carPlateExpr  = $hasPlate ? "COALESCE(car.plate_number, '—')" : "'—'";
$carStatusExpr = $hasStatus ? "COALESCE(car.status, 'Available')" : "'Available'";
$carYearExpr   = $yearCol !== null ? "car.{$yearCol}" : "NULL";

$phoneCol = null;
foreach (['phone', 'phone_number', 'mobile', 'tel'] as $candPhone) {
    if (in_array($candPhone, $custCols, true)) {
        $phoneCol = $candPhone;
        break;
    }
}
$emailCol = null;
foreach (['email', 'email_address', 'mail'] as $candEmail) {
    if (in_array($candEmail, $custCols, true)) {
        $emailCol = $candEmail;
        break;
    }
}

$custPhoneExpr = $phoneCol !== null ? "COALESCE(c.{$phoneCol}, '—')" : "'—'";
$custEmailExpr = $emailCol !== null ? "COALESCE(c.{$emailCol}, '—')" : "'—'";

$payDateCol = null;
foreach (['paid_at', 'payment_date', 'created_at', 'updated_at'] as $candDate) {
    if (in_array($candDate, $payCols, true)) {
        $payDateCol = $candDate;
        break;
    }
}
$payAmountExpr = in_array('amount', $payCols, true) ? 'p.amount' : 'r.total_amount';
$payStatusCond = in_array('status', $payCols, true) ? "WHERE COALESCE(p.status, 'Paid') != 'Failed'" : "";

$today = date('Y-m-d');
$defaultFrom = date('Y-m-01');
$defaultTo = date('Y-m-t');

$periodFrom = $_GET['period_from'] ?? $defaultFrom;
$periodTo   = $_GET['period_to'] ?? $defaultTo;
$statusDay  = $_GET['status_day'] ?? $today;
$customerId = (int) ($_GET['customer_id'] ?? 0);
$payFrom    = $_GET['pay_from'] ?? $defaultFrom;
$payTo      = $_GET['pay_to'] ?? $defaultTo;

$customers = $pdo->query("SELECT customer_id, full_name FROM customers ORDER BY full_name")->fetchAll();
if ($customerId === 0 && !empty($customers)) {
    $customerId = (int) $customers[0]['customer_id'];
}

// 1) All reservations within a specified period (including car and customer info)
$periodStmt = $pdo->prepare("
    SELECT
        r.reservation_id,
        r.pickup_date,
        r.expected_return_date,
        r.actual_return_date,
        r.total_amount,
        r.status,
        c.full_name,
        {$custPhoneExpr} AS phone,
        {$custEmailExpr} AS email,
        car.car_id,
        {$carModelExpr} AS car_model,
        {$carYearExpr} AS model_year,
        {$carPlateExpr} AS plate_number
    FROM reservations r
    JOIN customers c ON r.customer_id = c.customer_id
    JOIN cars car ON r.car_id = car.car_id
    WHERE r.pickup_date <= :period_to
      AND r.expected_return_date >= :period_from
    ORDER BY r.pickup_date DESC, r.reservation_id DESC
");
$periodStmt->execute([
    ':period_from' => $periodFrom,
    ':period_to'   => $periodTo,
]);
$periodReservations = $periodStmt->fetchAll();

// 2) Status of all cars on a specific day
$daySql = "
    SELECT
        car.car_id,
        {$carModelExpr} AS car_model,
        {$carYearExpr} AS model_year,
        {$carPlateExpr} AS plate_number,
        {$carStatusExpr} AS base_status,
        " . ($hasOffice ? "COALESCE(o.office_name, '—')" : "'Main Branch'") . " AS office_name,
        CASE
            WHEN EXISTS (
                SELECT 1
                FROM reservations r
                WHERE r.car_id = car.car_id
                  AND r.status NOT IN ('Cancelled')
                  AND r.pickup_date <= :day_check
                  AND COALESCE(r.actual_return_date, r.expected_return_date) >= :day_check2
            ) THEN 'Reserved / Rented'
            ELSE {$carStatusExpr}
        END AS day_status
    FROM cars car
    " . ($hasOffice ? "LEFT JOIN offices o ON car.office_id = o.office_id" : "") . "
    ORDER BY car.car_id ASC
";
$dayStmt = $pdo->prepare($daySql);
$dayStmt->execute([
    ':day_check'  => $statusDay,
    ':day_check2' => $statusDay,
]);
$dayFleet = $dayStmt->fetchAll();

// 3) All reservations of a specific customer (customer info, car model, plate id)
$custInfoStmt = $pdo->prepare("
    SELECT
        c.customer_id,
        c.full_name,
        {$custPhoneExpr} AS phone,
        {$custEmailExpr} AS email
    FROM customers c
    WHERE c.customer_id = :cid
");
$custInfoStmt->execute([':cid' => $customerId]);
$selectedCustomer = $custInfoStmt->fetch();

$custResStmt = $pdo->prepare("
    SELECT
        r.reservation_id,
        r.pickup_date,
        r.expected_return_date,
        r.total_amount,
        r.status,
        {$carModelExpr} AS car_model,
        {$carYearExpr} AS model_year,
        {$carPlateExpr} AS plate_number
    FROM reservations r
    JOIN cars car ON r.car_id = car.car_id
    WHERE r.customer_id = :cid
    ORDER BY r.reservation_id DESC
");
$custResStmt->execute([':cid' => $customerId]);
$customerReservations = $custResStmt->fetchAll();

// 4) Daily payments within a specified period
$payDateExpr = $payDateCol !== null
    ? "DATE(p.{$payDateCol})"
    : "DATE(r.pickup_date)";

$dailyPaySql = "
    SELECT
        {$payDateExpr} AS pay_day,
        COUNT(*) AS tx_count,
        SUM({$payAmountExpr}) AS total_paid
    FROM payments p
    JOIN reservations r ON p.reservation_id = r.reservation_id
    {$payStatusCond}
    " . ($payStatusCond === '' ? "WHERE " : "AND ") . "{$payDateExpr} BETWEEN :pay_from AND :pay_to
    GROUP BY {$payDateExpr}
    ORDER BY pay_day DESC
";
$payStmt = $pdo->prepare($dailyPaySql);
$payStmt->execute([
    ':pay_from' => $payFrom,
    ':pay_to'   => $payTo,
]);
$dailyPayments = $payStmt->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports — Autocar</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .report-section { margin-bottom: 28px; }
        .report-header { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 14px; margin-bottom: 14px; }
        .report-header h2 { margin: 0; font-size: 1.2rem; }
        .inline-filter { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .inline-filter .field { display: flex; flex-direction: column; gap: 4px; }
        .inline-filter label { font-size: 0.82rem; opacity: 0.85; }
        .inline-filter input, .inline-filter select { padding: 7px 10px; border-radius: 7px; border: 1px solid rgba(148,185,224,0.3); background: #122642; color: #e6f0fa; }
        .summary-strip { font-size: 0.9rem; opacity: 0.9; margin-bottom: 10px; }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <div>
                <div class="brand-title">Auto<span>car</span></div>
                <div class="brand-sub">Fleet &amp; Reservation Control</div>
            </div>
            <nav class="nav-links">
                <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Overview</a>
                <a href="cars.php" class="<?= $currentPage === 'cars.php' ? 'active' : '' ?>">Fleet</a>
                <a href="booking.php" class="<?= $currentPage === 'booking.php' ? 'active' : '' ?>">New Booking</a>
                <a href="reservations.php" class="<?= $currentPage === 'reservations.php' ? 'active' : '' ?>">Reservations</a>
                <a href="reports.php" class="<?= $currentPage === 'reports.php' ? 'active' : '' ?>">Reports</a>
                <?php if (!empty($_SESSION['customer_id'])): ?>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <!-- Report 1 -->
        <section class="surface-card report-section">
            <div class="report-header">
                <h2>1. Reservations Within Period</h2>
                <form method="GET" class="inline-filter">
                    <input type="hidden" name="status_day" value="<?= htmlspecialchars($statusDay) ?>">
                    <input type="hidden" name="customer_id" value="<?= (int) $customerId ?>">
                    <input type="hidden" name="pay_from" value="<?= htmlspecialchars($payFrom) ?>">
                    <input type="hidden" name="pay_to" value="<?= htmlspecialchars($payTo) ?>">
                    <div class="field">
                        <label for="period_from">From</label>
                        <input type="date" id="period_from" name="period_from" value="<?= htmlspecialchars($periodFrom) ?>">
                    </div>
                    <div class="field">
                        <label for="period_to">To</label>
                        <input type="date" id="period_to" name="period_to" value="<?= htmlspecialchars($periodTo) ?>">
                    </div>
                    <button type="submit" class="btn-primary">Run</button>
                </form>
            </div>
            <div class="summary-strip">Showing <?= count($periodReservations) ?> reservation(s) overlapping <?= htmlspecialchars($periodFrom) ?> to <?= htmlspecialchars($periodTo) ?>.</div>
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Res #</th>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Vehicle</th>
                            <th>Plate</th>
                            <th>Pickup</th>
                            <th>Expected Return</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($periodReservations)): ?>
                            <tr><td colspan="9">No reservations in this period.</td></tr>
                        <?php else: ?>
                            <?php foreach ($periodReservations as $r): ?>
                                <tr>
                                    <td>#<?= (int) $r['reservation_id'] ?></td>
                                    <td><?= htmlspecialchars($r['full_name']) ?></td>
                                    <td><?= htmlspecialchars($r['phone']) ?> / <?= htmlspecialchars($r['email']) ?></td>
                                    <td><?= htmlspecialchars($r['car_model']) ?><?= !empty($r['model_year']) ? ' (' . (int) $r['model_year'] . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($r['plate_number']) ?></td>
                                    <td><?= htmlspecialchars($r['pickup_date']) ?></td>
                                    <td><?= htmlspecialchars($r['expected_return_date']) ?></td>
                                    <td>$<?= number_format((float) $r['total_amount'], 2) ?></td>
                                    <td><span class="badge"><?= htmlspecialchars($r['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Report 2 -->
        <section class="surface-card report-section">
            <div class="report-header">
                <h2>2. Fleet Status on a Specific Day</h2>
                <form method="GET" class="inline-filter">
                    <input type="hidden" name="period_from" value="<?= htmlspecialchars($periodFrom) ?>">
                    <input type="hidden" name="period_to" value="<?= htmlspecialchars($periodTo) ?>">
                    <input type="hidden" name="customer_id" value="<?= (int) $customerId ?>">
                    <input type="hidden" name="pay_from" value="<?= htmlspecialchars($payFrom) ?>">
                    <input type="hidden" name="pay_to" value="<?= htmlspecialchars($payTo) ?>">
                    <div class="field">
                        <label for="status_day">Date</label>
                        <input type="date" id="status_day" name="status_day" value="<?= htmlspecialchars($statusDay) ?>">
                    </div>
                    <button type="submit" class="btn-primary">Check Day</button>
                </form>
            </div>
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Car #</th>
                            <th>Model</th>
                            <th>Plate</th>
                            <th>Branch</th>
                            <th>Base Status</th>
                            <th>Status on <?= htmlspecialchars($statusDay) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dayFleet as $car): ?>
                            <tr>
                                <td>#<?= (int) $car['car_id'] ?></td>
                                <td><?= htmlspecialchars($car['car_model']) ?><?= !empty($car['model_year']) ? ' (' . (int) $car['model_year'] . ')' : '' ?></td>
                                <td><?= htmlspecialchars($car['plate_number']) ?></td>
                                <td><?= htmlspecialchars($car['office_name']) ?></td>
                                <td><?= htmlspecialchars($car['base_status']) ?></td>
                                <td><span class="badge"><?= htmlspecialchars($car['day_status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Report 3 -->
        <section class="surface-card report-section">
            <div class="report-header">
                <h2>3. Reservations by Specific Customer</h2>
                <form method="GET" class="inline-filter">
                    <input type="hidden" name="period_from" value="<?= htmlspecialchars($periodFrom) ?>">
                    <input type="hidden" name="period_to" value="<?= htmlspecialchars($periodTo) ?>">
                    <input type="hidden" name="status_day" value="<?= htmlspecialchars($statusDay) ?>">
                    <input type="hidden" name="pay_from" value="<?= htmlspecialchars($payFrom) ?>">
                    <input type="hidden" name="pay_to" value="<?= htmlspecialchars($payTo) ?>">
                    <div class="field">
                        <label for="customer_id">Customer</label>
                        <select id="customer_id" name="customer_id">
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int) $c['customer_id'] ?>" <?= (int) $c['customer_id'] === $customerId ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-primary">View</button>
                </form>
            </div>
            <?php if ($selectedCustomer): ?>
                <div class="summary-strip">
                    Customer: <strong><?= htmlspecialchars($selectedCustomer['full_name']) ?></strong> —
                    Phone: <?= htmlspecialchars($selectedCustomer['phone']) ?> —
                    Email: <?= htmlspecialchars($selectedCustomer['email']) ?>
                </div>
            <?php endif; ?>
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Res #</th>
                            <th>Car Model</th>
                            <th>Plate ID</th>
                            <th>Pickup</th>
                            <th>Expected Return</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($customerReservations)): ?>
                            <tr><td colspan="7">No reservations found for this customer.</td></tr>
                        <?php else: ?>
                            <?php foreach ($customerReservations as $cr): ?>
                                <tr>
                                    <td>#<?= (int) $cr['reservation_id'] ?></td>
                                    <td><?= htmlspecialchars($cr['car_model']) ?><?= !empty($cr['model_year']) ? ' (' . (int) $cr['model_year'] . ')' : '' ?></td>
                                    <td><?= htmlspecialchars($cr['plate_number']) ?></td>
                                    <td><?= htmlspecialchars($cr['pickup_date']) ?></td>
                                    <td><?= htmlspecialchars($cr['expected_return_date']) ?></td>
                                    <td>$<?= number_format((float) $cr['total_amount'], 2) ?></td>
                                    <td><span class="badge"><?= htmlspecialchars($cr['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Report 4 -->
        <section class="surface-card report-section">
            <div class="report-header">
                <h2>4. Daily Payments Within Period</h2>
                <form method="GET" class="inline-filter">
                    <input type="hidden" name="period_from" value="<?= htmlspecialchars($periodFrom) ?>">
                    <input type="hidden" name="period_to" value="<?= htmlspecialchars($periodTo) ?>">
                    <input type="hidden" name="status_day" value="<?= htmlspecialchars($statusDay) ?>">
                    <input type="hidden" name="customer_id" value="<?= (int) $customerId ?>">
                    <div class="field">
                        <label for="pay_from">From</label>
                        <input type="date" id="pay_from" name="pay_from" value="<?= htmlspecialchars($payFrom) ?>">
                    </div>
                    <div class="field">
                        <label for="pay_to">To</label>
                        <input type="date" id="pay_to" name="pay_to" value="<?= htmlspecialchars($payTo) ?>">
                    </div>
                    <button type="submit" class="btn-primary">Calculate</button>
                </form>
            </div>
            <div class="table-card">
                <table>
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th>Transactions</th>
                            <th>Total Paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dailyPayments)): ?>
                            <tr><td colspan="3">No payments in this period.</td></tr>
                        <?php else: ?>
                            <?php
                            $grandTotal = 0.0;
                            foreach ($dailyPayments as $dp):
                                $grandTotal += (float) $dp['total_paid'];
                            ?>
                                <tr>
                                    <td><?= htmlspecialchars($dp['pay_day']) ?></td>
                                    <td><?= (int) $dp['tx_count'] ?></td>
                                    <td><strong>$<?= number_format((float) $dp['total_paid'], 2) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td colspan="2"><strong>Period Total</strong></td>
                                <td><strong>$<?= number_format($grandTotal, 2) ?></strong></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>