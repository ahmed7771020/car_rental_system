<?php
session_start();
require_once __DIR__ . '/config/db.php';

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_customer'])) {
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $licenseNumber = strtoupper(trim($_POST['license_number'] ?? ''));

    if ($fullName === '' || $phone === '' || $email === '' || $licenseNumber === '') {
        $errorMsg = 'Please complete all customer fields.';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO customers (full_name, phone, email, license_number)
                VALUES (:full_name, :phone, :email, :license_number)
            ");
            $stmt->execute([
                ':full_name'      => $fullName,
                ':phone'          => $phone,
                ':email'          => $email,
                ':license_number' => $licenseNumber,
            ]);
            $successMsg = 'Customer account created and added to the booking list.';
        } catch (Throwable $e) {
            $errorMsg = 'Could not create customer: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_reservation'])) {
    $customerId = (int) ($_POST['customer_id'] ?? 0);
    $carId = (int) ($_POST['car_id'] ?? 0);
    $pickupDate = $_POST['pickup_date'] ?? '';
    $returnDate = $_POST['return_date'] ?? '';
    $paymentMethod = $_POST['payment_method'] ?? 'Cash';

    $startObj = DateTime::createFromFormat('Y-m-d', $pickupDate);
    $endObj = DateTime::createFromFormat('Y-m-d', $returnDate);

    if ($customerId <= 0 || $carId <= 0 || !$startObj || !$endObj) {
        $errorMsg = 'Please select a customer, vehicle, and valid dates.';
    } elseif ($endObj <= $startObj) {
        $errorMsg = 'Return date must be strictly after pickup date.';
    } else {
        try {
            $pdo->beginTransaction();

            $carStmt = $pdo->prepare("
                SELECT car_id, office_id, plate_number, daily_rate, status
                FROM cars
                WHERE car_id = :car_id
                FOR UPDATE
            ");
            $carStmt->execute([':car_id' => $carId]);
            $car = $carStmt->fetch();

            if (!$car) {
                throw new RuntimeException('Selected vehicle does not exist.');
            }
            if ($car['status'] === 'Maintenance') {
                throw new RuntimeException('Selected vehicle is currently under maintenance.');
            }

            $conflictStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM reservations
                WHERE car_id = :car_id
                  AND status NOT IN ('Cancelled')
                  AND pickup_date < :return_date
                  AND expected_return_date > :pickup_date
            ");
            $conflictStmt->execute([
                ':car_id'      => $carId,
                ':pickup_date' => $pickupDate,
                ':return_date' => $returnDate,
            ]);

            if ((int) $conflictStmt->fetchColumn() > 0) {
                throw new RuntimeException('Booking conflict: this vehicle already has an overlapping reservation in the selected date range.');
            }

            $days = (int) $startObj->diff($endObj)->days;
            $totalAmount = round($days * (float) $car['daily_rate'], 2);
            $officeId = (int) $car['office_id'];

            $insRes = $pdo->prepare("
                INSERT INTO reservations (
                    customer_id, car_id, pickup_office_id, return_office_id,
                    pickup_date, expected_return_date, total_amount, status
                )
                VALUES (
                    :customer_id, :car_id, :pickup_office_id, :return_office_id,
                    :pickup_date, :expected_return_date, :total_amount, 'Confirmed'
                )
            ");
            $insRes->execute([
                ':customer_id'          => $customerId,
                ':car_id'               => $carId,
                ':pickup_office_id'     => $officeId,
                ':return_office_id'     => $officeId,
                ':pickup_date'          => $pickupDate,
                ':expected_return_date' => $returnDate,
                ':total_amount'         => $totalAmount,
            ]);

            $reservationId = (int) $pdo->lastInsertId();

            $methodSafe = in_array($paymentMethod, ['Cash', 'Card', 'Transfer'], true) ? $paymentMethod : 'Cash';
            $insPay = $pdo->prepare("
                INSERT INTO payments (reservation_id, amount, payment_method, status)
                VALUES (:reservation_id, :amount, :payment_method, 'Paid')
            ");
            $insPay->execute([
                ':reservation_id' => $reservationId,
                ':amount'         => $totalAmount,
                ':payment_method' => $methodSafe,
            ]);

            $pdo->commit();
            $successMsg = "Reservation #{$reservationId} confirmed for Vehicle #{$car['car_id']} ({$days} days) — Total: $" . number_format($totalAmount, 2) . " (Paid via {$methodSafe}).";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = $e->getMessage();
        }
    }
}

$selectedCarId = (int) ($_POST['car_id'] ?? ($_GET['car_id'] ?? 0));
$selectedCustomerId = (int) ($_POST['customer_id'] ?? ($_SESSION['customer_id'] ?? 0));

$customers = $pdo->query("SELECT customer_id, full_name, license_number FROM customers ORDER BY full_name")->fetchAll();
$cars = $pdo->query("
    SELECT
        c.car_id,
        c.plate_number,
        c.daily_rate,
        c.status,
        o.office_name
    FROM cars c
    JOIN offices o ON c.office_id = o.office_id
    WHERE c.status != 'Maintenance'
    ORDER BY c.car_id DESC
")->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Booking — Autocar</title>
    <link rel="stylesheet" href="assets/style.css">
    <script src="assets/app.js" defer></script>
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

        <div class="two-col-grid">
            <section class="surface-card">
                <h2>Create Customer Account</h2>
                <p class="card-desc">Register a new driver before placing a reservation.</p>
                <form method="POST" class="form-grid">
                    <div class="field">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" placeholder="Omar Adel" required>
                    </div>
                    <div class="field">
                        <label for="phone">Phone</label>
                        <input type="text" id="phone" name="phone" placeholder="+20 109 000 1122" required>
                    </div>
                    <div class="field">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" placeholder="omar.adel@example.com" required>
                    </div>
                    <div class="field">
                        <label for="license_number">License Number</label>
                        <input type="text" id="license_number" name="license_number" placeholder="LIC-55410" required>
                    </div>
                    <div class="field" style="justify-content: flex-end;">
                        <button type="submit" name="create_customer" class="btn-secondary">Create Account</button>
                    </div>
                </form>
            </section>

            <section class="surface-card">
                <h2>Reserve a Vehicle</h2>
                <p class="card-desc">Dates are checked automatically against existing bookings.</p>
                <form method="POST" class="form-grid">
                    <div class="field">
                        <label for="customer_id">Customer</label>
                        <select id="customer_id" name="customer_id" required>
                            <option value="">-- Choose Customer --</option>
                            <?php foreach ($customers as $cust): ?>
                                <option value="<?= (int) $cust['customer_id'] ?>" <?= $selectedCustomerId === (int) $cust['customer_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cust['full_name'] . ' (' . $cust['license_number'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="car_id">Vehicle</label>
                        <select id="car_id" name="car_id" required>
                            <option value="" data-rate="0">-- Choose Vehicle --</option>
                            <?php foreach ($cars as $car): ?>
                                <?php
                                $optionText = 'Vehicle #' . (int) $car['car_id']
                                    . ' [' . $car['plate_number'] . '] — ' . $car['office_name']
                                    . ' — $' . number_format((float) $car['daily_rate'], 2) . '/day';
                                ?>
                                <option value="<?= (int) $car['car_id'] ?>" data-rate="<?= htmlspecialchars((string) $car['daily_rate']) ?>" <?= $selectedCarId === (int) $car['car_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($optionText) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="pickup_date">Pickup Date</label>
                        <input type="date" id="pickup_date" name="pickup_date" required>
                    </div>

                    <div class="field">
                        <label for="return_date">Return Date</label>
                        <input type="date" id="return_date" name="return_date" required>
                    </div>

                    <div class="field">
                        <label for="payment_method">Payment Method</label>
                        <select id="payment_method" name="payment_method">
                            <option value="Cash">Cash</option>
                            <option value="Card">Card</option>
                            <option value="Transfer">Transfer</option>
                        </select>
                    </div>

                    <div class="field" style="justify-content: flex-end;">
                        <button type="submit" name="confirm_reservation" class="btn-primary">Confirm Reservation</button>
                    </div>
                </form>

                <div id="pricePreview" class="price-box">
                    Estimated Rental Summary: <strong>Select a vehicle and valid dates</strong>
                </div>
            </section>
        </div>
    </main>
</body>
</html>