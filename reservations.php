<?php
session_start();
require_once __DIR__ . '/config/db.php';

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_reservation'])) {
    $reservationId = (int) ($_POST['reservation_id'] ?? 0);

    if ($reservationId > 0) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT reservation_id, car_id, status FROM reservations WHERE reservation_id = :id FOR UPDATE");
            $stmt->execute([':id' => $reservationId]);
            $res = $stmt->fetch();

            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            if ($res['status'] === 'Completed' || $res['status'] === 'Cancelled') {
                throw new RuntimeException('This reservation is already closed.');
            }

            $updRes = $pdo->prepare("
                UPDATE reservations
                SET status = 'Completed',
                    actual_return_date = COALESCE(actual_return_date, CURDATE())
                WHERE reservation_id = :id
            ");
            $updRes->execute([':id' => $reservationId]);

            $updCar = $pdo->prepare("UPDATE cars SET status = 'Available' WHERE car_id = :car_id");
            $updCar->execute([':car_id' => (int) $res['car_id']]);

            $pdo->commit();
            $successMsg = "Reservation #{$reservationId} completed and vehicle returned to Available status.";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = $e->getMessage();
        }
    }
}

$colStmt = $pdo->prepare("
    SELECT TABLE_NAME, COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('cars', 'payments')
");
$colStmt->execute();

$colsByTable = ['cars' => [], 'payments' => []];
foreach ($colStmt->fetchAll() as $colRow) {
    $colsByTable[$colRow['TABLE_NAME']][] = $colRow['COLUMN_NAME'];
}

$carCols = $colsByTable['cars'];
$payCols = $colsByTable['payments'];

$hasPlate = in_array('plate_number', $carCols, true);
$hasBrand = in_array('brand', $carCols, true);
$hasModel = in_array('model', $carCols, true);
$hasMake  = in_array('make', $carCols, true);
$hasName  = in_array('car_name', $carCols, true);

$carSelectParts = ['car.car_id'];
$carSelectParts[] = $hasPlate ? 'car.plate_number' : "'' AS plate_number";

if ($hasBrand && $hasModel) {
    $carSelectParts[] = "CONCAT(COALESCE(car.brand, ''), ' ', COALESCE(car.model, '')) AS car_title";
} elseif ($hasMake && $hasModel) {
    $carSelectParts[] = "CONCAT(COALESCE(car.make, ''), ' ', COALESCE(car.model, '')) AS car_title";
} elseif ($hasName) {
    $carSelectParts[] = 'car.car_name AS car_title';
} else {
    $carSelectParts[] = "CONCAT('Vehicle #', car.car_id) AS car_title";
}

if (in_array('payment_method', $payCols, true)) {
    $payMethodExpr = "COALESCE(p.payment_method, 'N/A') AS payment_method";
} elseif (in_array('method', $payCols, true)) {
    $payMethodExpr = "COALESCE(p.method, 'N/A') AS payment_method";
} elseif (in_array('payment_type', $payCols, true)) {
    $payMethodExpr = "COALESCE(p.payment_type, 'N/A') AS payment_method";
} else {
    $payMethodExpr = "'N/A' AS payment_method";
}

$payStatusExpr = in_array('status', $payCols, true)
    ? "COALESCE(p.status, 'N/A') AS payment_status"
    : "'N/A' AS payment_status";

$carSelectSql = implode(",\n        ", $carSelectParts);

$rows = $pdo->query("
    SELECT
        r.reservation_id,
        r.pickup_date,
        r.expected_return_date,
        r.actual_return_date,
        r.total_amount,
        r.status,
        c.full_name,
        c.phone,
        {$carSelectSql},
        {$payMethodExpr},
        {$payStatusExpr}
    FROM reservations r
    JOIN customers c ON r.customer_id = c.customer_id
    JOIN cars car ON r.car_id = car.car_id
    LEFT JOIN payments p ON p.reservation_id = r.reservation_id
    ORDER BY r.reservation_id DESC
")->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations — Autocar</title>
    <link rel="stylesheet" href="assets/style.css">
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
        <?php if ($successMsg !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
        <?php endif; ?>

        <section class="table-card">
            <table>
                <thead>
                    <tr>
                        <th>Res #</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Pickup</th>
                        <th>Expected Return</th>
                        <th>Actual Return</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="10">No reservations recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $days = max(1, (int) round((strtotime($row['expected_return_date']) - strtotime($row['pickup_date'])) / 86400));
                            $plate = trim((string) ($row['plate_number'] ?? ''));
                            $vehicleLabel = trim((string) ($row['car_title'] ?? ''));
                            if ($vehicleLabel === '') {
                                $vehicleLabel = 'Vehicle #' . (int) $row['car_id'];
                            }
                            if ($plate !== '') {
                                $vehicleLabel .= ' (' . $plate . ')';
                            }
                            ?>
                            <tr>
                                <td>#<?= (int) $row['reservation_id'] ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($row['full_name']) ?></strong><br>
                                    <span style="color:var(--text-secondary);font-size:0.84rem;"><?= htmlspecialchars($row['phone']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($vehicleLabel) ?></td>
                                <td><?= htmlspecialchars((string) $row['pickup_date']) ?></td>
                                <td><?= htmlspecialchars((string) $row['expected_return_date']) ?> (<?= $days ?>d)</td>
                                <td><?= htmlspecialchars((string) ($row['actual_return_date'] ?? '—')) ?></td>
                                <td><strong>$<?= number_format((float) $row['total_amount'], 2) ?></strong></td>
                                <td><?= htmlspecialchars(($row['payment_method'] ?? 'N/A') . ' • ' . ($row['payment_status'] ?? 'N/A')) ?></td>
                                <td><span class="badge"><?= htmlspecialchars((string) $row['status']) ?></span></td>
                                <td>
                                    <?php if ($row['status'] !== 'Completed' && $row['status'] !== 'Cancelled'): ?>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="reservation_id" value="<?= (int) $row['reservation_id'] ?>">
                                            <button type="submit" name="complete_reservation" class="btn-primary">Return Car</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--text-secondary);font-size:0.85rem;">Closed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>
    </main>
</body>
</html>