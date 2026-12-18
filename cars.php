<?php
session_start();
require_once __DIR__ . '/config/db.php';

$successMsg = '';
$errorMsg = '';

$colStmt = $pdo->prepare("
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cars'
");
$colStmt->execute();
$carCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);

$hasBrand = in_array('brand', $carCols, true);
$hasMake  = in_array('make', $carCols, true);
$hasModel = in_array('model', $carCols, true);
$hasName  = in_array('car_name', $carCols, true);
$hasYear  = in_array('model_year', $carCols, true) || in_array('year', $carCols, true);
$yearCol  = in_array('model_year', $carCols, true) ? 'model_year' : (in_array('year', $carCols, true) ? 'year' : null);
$hasPlate = in_array('plate_number', $carCols, true);
$hasRate  = in_array('daily_rate', $carCols, true);
$hasStatus = in_array('status', $carCols, true);
$hasOffice = in_array('office_id', $carCols, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $carId = (int) ($_POST['car_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? 'Available';
    if ($carId > 0 && $hasStatus && in_array($newStatus, ['Available', 'Rented', 'Maintenance'], true)) {
        try {
            $upd = $pdo->prepare("UPDATE cars SET status = :status WHERE car_id = :id");
            $upd->execute([':status' => $newStatus, ':id' => $carId]);
            $successMsg = "Vehicle #{$carId} status updated to {$newStatus}.";
        } catch (Throwable $e) {
            $errorMsg = 'Could not update status: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_car'])) {
    $officeId = (int) ($_POST['office_id'] ?? 0);
    $brandOrMake = trim($_POST['brand'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $modelYear = (int) ($_POST['model_year'] ?? 0);
    $plateNumber = strtoupper(trim($_POST['plate_number'] ?? ''));
    $dailyRate = (float) ($_POST['daily_rate'] ?? 0);
    $status = $_POST['status'] ?? 'Available';

    if (($hasOffice && $officeId <= 0) || $brandOrMake === '' ||$model === '' || $modelYear < 1990 || ($hasPlate && $plateNumber === '') || ($hasRate && $dailyRate <= 0)) {$errorMsg = 'Please fill all vehicle fields with valid values.';
    } else {
        $insertCols = [];
        $insertVals = [];$params = [];

        if ($hasOffice) {
            $insertCols[] = 'office_id';$insertVals[] = ':office_id';
            $params[':office_id'] =$officeId;
        }
        if ($hasBrand) {
            $insertCols[] = 'brand';$insertVals[] = ':brand';
            $params[':brand'] =$brandOrMake;
        } elseif ($hasMake) {
            $insertCols[] = 'make';$insertVals[] = ':make';
            $params[':make'] =$brandOrMake;
        } elseif ($hasName) {$insertCols[] = 'car_name';
            $insertVals[] = ':car_name';$params[':car_name'] = trim($brandOrMake . ' ' .$model);
        }
        if ($hasModel) {
            $insertCols[] = 'model';$insertVals[] = ':model';
            $params[':model'] =$model;
        }
        if ($yearCol !== null) {
            $insertCols[] =$yearCol;
            $insertVals[] = ':model_year';
            $params[':model_year'] =$modelYear;
        }
        if ($hasPlate) {
            $insertCols[] = 'plate_number';$insertVals[] = ':plate_number';
            $params[':plate_number'] =$plateNumber;
        }
        if ($hasRate) {
            $insertCols[] = 'daily_rate';$insertVals[] = ':daily_rate';
            $params[':daily_rate'] =$dailyRate;
        }
        if ($hasStatus) {$insertCols[] = 'status';
            $insertVals[] = ':status';$params[':status'] = in_array($status, ['Available', 'Rented', 'Maintenance'], true) ?$status : 'Available';
        }

        try {
            $sqlIns = "INSERT INTO cars (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")";
            $stmt =$pdo->prepare($sqlIns);$stmt->execute($params);$successMsg = 'Vehicle added to the fleet successfully.';
        } catch (Throwable $e) {
            $errorMsg = 'Could not add vehicle: ' .$e->getMessage();
        }
    }
}

$offices =$pdo->query("SELECT office_id, office_name FROM offices ORDER BY office_name")->fetchAll();

$filterOffice = (int) ($_GET['office_id'] ?? 0);
$filterStatus =$_GET['status'] ?? '';
$searchQuery = trim($_GET['q'] ?? '');

$selectParts = ['c.car_id'];
if ($hasBrand) {$selectParts[] = 'c.brand';
} elseif ($hasMake) {$selectParts[] = 'c.make AS brand';
} else {
    $selectParts[] = "'' AS brand";
}
$selectParts[] =$hasModel ? 'c.model' : "'' AS model";
if ($hasName) {$selectParts[] = 'c.car_name';
}
$selectParts[] = $yearCol !== null ? "c.{$yearCol} AS model_year" : "NULL AS model_year";
$selectParts[] =$hasPlate ? 'c.plate_number' : "'' AS plate_number";
$selectParts[] =$hasRate ? 'c.daily_rate' : '0 AS daily_rate';
$selectParts[] =$hasStatus ? 'c.status' : "'Available' AS status";
$selectParts[] =$hasOffice ? 'o.office_name' : "'Main Branch' AS office_name";

$sql = "SELECT " . implode(', ', $selectParts) . " FROM cars c ";
$sql .=$hasOffice ? "JOIN offices o ON c.office_id = o.office_id " : "";
$sql .= "WHERE 1=1";
$params = [];

if ($hasOffice && $filterOffice > 0) {$sql .= " AND c.office_id = :office_id";
    $params[':office_id'] =$filterOffice;
}
if ($hasStatus && in_array($filterStatus, ['Available', 'Rented', 'Maintenance'], true)) {$sql .= " AND c.status = :status";
    $params[':status'] =$filterStatus;
}
if ($searchQuery !== '') {$likeConds = [];
    if ($hasBrand)$likeConds[] = "c.brand LIKE :q";
    if ($hasMake)$likeConds[] = "c.make LIKE :q";
    if ($hasModel)$likeConds[] = "c.model LIKE :q";
    if ($hasName)$likeConds[] = "c.car_name LIKE :q";
    if ($hasPlate)$likeConds[] = "c.plate_number LIKE :q";
    if (!empty($likeConds)) {
        $sql .= " AND (" . implode(' OR ', $likeConds) . ")";
        $params[':q'] = '%' .$searchQuery . '%';
    }
}

$sql .= " ORDER BY c.car_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$cars =$stmt->fetchAll();

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fleet Management — Autocar</title>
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

        <section class="surface-card">
            <h2>Add New Vehicle</h2>
            <form method="POST" class="form-grid">
                <?php if ($hasOffice): ?>
                <div class="field">
                    <label for="office_id">Branch Office</label>
                    <select id="office_id" name="office_id" required>
                        <?php foreach ($offices as$office): ?>
                            <option value="<?= (int) $office['office_id'] ?>">
                                <?= htmlspecialchars($office['office_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="field">
                    <label for="brand">Brand / Make</label>
                    <input type="text" id="brand" name="brand" placeholder="Toyota" required>
                </div>
                <div class="field">
                    <label for="model">Model</label>
                    <input type="text" id="model" name="model" placeholder="Camry" required>
                </div>
                <div class="field">
                    <label for="model_year">Year</label>
                    <input type="number" id="model_year" name="model_year" min="1990" max="2027" value="2025" required>
                </div>
                <?php if ($hasPlate): ?>
                <div class="field">
                    <label for="plate_number">Plate Number</label>
                    <input type="text" id="plate_number" name="plate_number" placeholder="ABC-1234" required>
                </div>
                <?php endif; ?>
                <?php if ($hasRate): ?>
                <div class="field">
                    <label for="daily_rate">Daily Rate ($)</label>
                    <input type="number" id="daily_rate" name="daily_rate" step="0.01" min="1" placeholder="55.00" required>
                </div>
                <?php endif; ?>
                <?php if ($hasStatus): ?>
                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="Available">Available</option>
                        <option value="Rented">Rented</option>
                        <option value="Maintenance">Maintenance</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="field" style="justify-content: flex-end;">
                    <button type="submit" name="add_car" class="btn-primary">Add Vehicle</button>
                </div>
            </form>
        </section>

        <form method="GET" class="filter-panel">
            <?php if ($hasOffice): ?>
            <div class="field">
                <label for="filter_office">Office</label>
                <select id="filter_office" name="office_id">
                    <option value="0">All Offices</option>
                    <?php foreach ($offices as$office): ?>
                        <option value="<?= (int) $office['office_id'] ?>" <?= $filterOffice === (int)$office['office_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($office['office_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <?php if ($hasStatus): ?>
            <div class="field">
                <label for="filter_status">Status</label>
                <select id="filter_status" name="status">
                    <option value="">All Statuses</option>
                    <option value="Available" <?= $filterStatus === 'Available' ? 'selected' : '' ?>>Available</option>
                    <option value="Rented" <?= $filterStatus === 'Rented' ? 'selected' : '' ?>>Rented</option>
                    <option value="Maintenance" <?= $filterStatus === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                </select>
            </div>
            <?php endif; ?>
            <div class="field">
                <label for="q">Search Brand / Model / Plate</label>
                <input type="text" id="q" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Corolla or ABC-1234">
            </div>
            <button type="submit" class="btn-secondary">Filter</button>
            <a href="cars.php" class="btn-secondary">Reset</a>
        </form>

        <section class="table-card">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Vehicle</th>
                        <th>Plate</th>
                        <th>Branch</th>
                        <th>Daily Rate</th>
                        <th>Status</th>
                        <th>Update Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($cars)): ?>
                        <tr><td colspan="7">No vehicles match the selected filters.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cars as$car): ?>
                            <?php
                            $title = trim(($car['brand'] ?? '') . ' ' . ($car['model'] ?? ''));
                            if ($title === '' && !empty($car['car_name'])) {
                                $title = (string)$car['car_name'];
                            }
                            if ($title === '') {
                                $title = 'Vehicle #' . (int) $car['car_id'];
                            }
                            $yearText = !empty($car['model_year']) ? ' (' . (int)$car['model_year'] . ')' : '';
                            ?>
                            <tr>
                                <td>#<?= (int) $car['car_id'] ?></td>
                                <td><strong><?= htmlspecialchars($title) ?></strong><?= htmlspecialchars($yearText) ?></td>
                                <td><?= htmlspecialchars((string) ($car['plate_number'] ?? '—')) ?></td>
                                <td><?= htmlspecialchars((string) ($car['office_name'] ?? '—')) ?></td>
                                <td>$<?= number_format((float) ($car['daily_rate'] ?? 0), 2) ?></td>
                                <td><span class="badge"><?= htmlspecialchars((string) ($car['status'] ?? 'Available')) ?></span></td>
                                <td>
                                    <?php if ($hasStatus): ?>
                                    <form method="POST" style="display:flex;gap:6px;align-items:center;">
                                        <input type="hidden" name="car_id" value="<?= (int) $car['car_id'] ?>">
                                        <select name="new_status" style="padding:5px 8px;border-radius:6px;">
                                            <option value="Available" <?= ($car['status'] ?? '') === 'Available' ? 'selected' : '' ?>>Available</option>
                                            <option value="Rented" <?= ($car['status'] ?? '') === 'Rented' ? 'selected' : '' ?>>Rented</option>
                                            <option value="Maintenance" <?= ($car['status'] ?? '') === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                        </select>
                                        <button type="submit" name="update_status" class="btn-secondary" style="padding:5px 10px;font-size:0.82rem;">Save</button>
                                    </form>
                                    <?php else: ?>
                                    —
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