<?php
session_start();
require_once __DIR__ . '/config/db.php';

$carId = (int) ($_GET['id'] ?? 0);
$car = null;
$errorMsg = '';

if ($carId <= 0) {
    $errorMsg = 'Invalid vehicle ID.';
} else {
    try {
        $stmt = $pdo->prepare("
            SELECT c.*, o.office_name, o.city, o.phone AS office_phone
            FROM cars c
            JOIN offices o ON c.office_id = o.office_id
            WHERE c.car_id = :car_id
            LIMIT 1
        ");
        $stmt->execute([':car_id' => $carId]);
        $car = $stmt->fetch();

        if (!$car) {
            $errorMsg = 'Vehicle not found.';
        }
    } catch (Throwable $e) {
        $errorMsg = 'Database error: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vehicle Details — FleetCore</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <div>
                <div class="brand-title">Fleet<span>Core</span></div>
                <div class="brand-sub">Fleet &amp; Reservation Control</div>
            </div>
            <nav class="nav-links">
                <a href="index.php">Overview</a>
                <a href="cars.php" class="active">Fleet</a>
                <a href="booking.php">New Booking</a>
                <a href="reservations.php">Reservations</a>
                <a href="reports.php">Reports</a>
                <?php if (!empty($_SESSION['customer_id'])): ?>
                    <a href="logout.php">Logout</a>
                <?php else: ?>
                    <a href="login.php">Login</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container">
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
            <a href="cars.php" class="btn-secondary">Back to Fleet</a>
        <?php else: ?>
            <section class="surface-card">
                <span class="badge"><?= htmlspecialchars($car['status']) ?></span>
                <h1 class="hero-title"><?= htmlspecialchars($car['brand'] . ' ' . $car['model']) ?> (<?= (int) $car['model_year'] ?>)</h1>
                <p class="hero-desc">
                    Plate Number: <strong><?= htmlspecialchars($car['plate_number']) ?></strong> —
                    Branch: <strong><?= htmlspecialchars($car['office_name'] . ' (' . $car['city'] . ')') ?></strong>
                </p>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-label">Daily Rental Rate</div>
                        <div class="stat-value">$<?= number_format((float) $car['daily_rate'], 2) ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">Branch Contact</div>
                        <div class="stat-value" style="font-size:1.15rem;"><?= htmlspecialchars($car['office_phone']) ?></div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-label">Vehicle ID</div>
                        <div class="stat-value">#<?= (int) $car['car_id'] ?></div>
                    </div>
                </div>

                <div class="hero-actions">
                    <a href="cars.php" class="btn-secondary">Back to Fleet</a>
                    <?php if ($car['status'] !== 'Maintenance'): ?>
                        <a href="booking.php?car_id=<?= (int) $car['car_id'] ?>" class="btn-primary">Reserve This Vehicle</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>