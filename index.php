<?php
session_start();
require_once __DIR__ . '/config/db.php';

$totalCars = 0;
$availableCars = 0;
$totalReservations = 0;
$collectedRevenue = 0.00;
$dbError = '';

try {
    $totalCars = (int) $pdo->query("SELECT COUNT(*) FROM cars")->fetchColumn();
    $availableCars = (int) $pdo->query("SELECT COUNT(*) FROM cars WHERE status = 'Available'")->fetchColumn();
    $totalReservations = (int) $pdo->query("SELECT COUNT(*) FROM reservations")->fetchColumn();
    $collectedRevenue = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Paid'")->fetchColumn();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autocar — Fleet &amp; Reservation Control</title>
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
        <?php if ($dbError !== ''): ?>
            <div class="alert alert-error">Database query notice: <?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>

        <section class="surface-card">
            <div class="badge">Multi-Branch Rental Operations</div>
            <h1 class="hero-title">Smart Vehicle Rental &amp; Booking Management</h1>
            <p class="hero-desc">
                Browse available vehicles across branches, schedule reservations with instant rate previews, and monitor booking and payment records from one place.
            </p>
            <div class="hero-actions">
                <a href="cars.php" class="btn-secondary">Browse Fleet</a>
                <a href="booking.php" class="btn-primary">Create Reservation</a>
            </div>
        </section>

        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Vehicles</div>
                <div class="stat-value"><?= $totalCars ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Available Now</div>
                <div class="stat-value"><?= $availableCars ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Reservations</div>
                <div class="stat-value"><?= $totalReservations ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Collected Revenue</div>
                <div class="stat-value">$<?= number_format($collectedRevenue, 2) ?></div>
            </div>
        </section>
    </main>
</body>
</html>