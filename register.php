<?php
session_start();
require_once __DIR__ . '/config/db.php';

$successMsg  = '';
$welcomeData = null;
$errorMsg    = '';

$colStmt = $pdo->prepare("
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customers'
");
$colStmt->execute();
$custCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);

$hasUsernameCol = in_array('username', $custCols, true);
$hasPasswordCol = in_array('password', $custCols, true);
$hasLicenseCol  = in_array('license_number', $custCols, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_user'])) {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName  = trim($_POST['last_name'] ?? '');
    $username  = strtolower(trim($_POST['username'] ?? ''));
    $email     = strtolower(trim($_POST['email'] ?? ''));
    $phone     = trim($_POST['phone'] ?? '');
    $password  = $_POST['password'] ?? '';

    if ($firstName === '' || $lastName === '' || $username === '' || $email === '' || $phone === '') {
        $errorMsg = 'Please fill in all required fields.';
    } elseif ($hasPasswordCol && strlen($password) < 6) {
        $errorMsg = 'Password must be at least 6 characters.';
    } else {
        $fullName = $firstName . ' ' . $lastName;
        $generatedLicense = 'LIC-' . strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $username)) . '-' . rand(100, 999);

        try {
            if ($hasUsernameCol) {
                $checkStmt = $pdo->prepare("SELECT customer_id FROM customers WHERE LOWER(TRIM(username)) = :u LIMIT 1");
                $checkStmt->execute([':u' => $username]);
                if ($checkStmt->fetch()) {
                    throw new RuntimeException('This username is already taken.');
                }
            }

            $checkEmail = $pdo->prepare("SELECT customer_id FROM customers WHERE LOWER(TRIM(email)) = :e LIMIT 1");
            $checkEmail->execute([':e' => $email]);
            if ($checkEmail->fetch()) {
                throw new RuntimeException('This email is already registered.');
            }

            $insertCols = ['full_name'];
            $insertVals = [':full_name'];
            $params = [':full_name' => $fullName];

            if ($hasUsernameCol) {
                $insertCols[] = 'username';
                $insertVals[] = ':username';
                $params[':username'] = $username;
            }

            $insertCols[] = 'phone';
            $insertVals[] = ':phone';
            $params[':phone'] = $phone;

            $insertCols[] = 'email';
            $insertVals[] = ':email';
            $params[':email'] = $email;

            if ($hasPasswordCol) {
                $insertCols[] = 'password';
                $insertVals[] = ':password';
                $params[':password'] = password_hash($password, PASSWORD_DEFAULT);
            }

            if ($hasLicenseCol) {
                $insertCols[] = 'license_number';
                $insertVals[] = ':license_number';
                $params[':license_number'] = $generatedLicense;
            }

            $sql = "INSERT INTO customers (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $newCustomerId = (int) $pdo->lastInsertId();
            $_SESSION['customer_id'] = $newCustomerId;
            $_SESSION['customer_name'] = $fullName;
            if ($hasUsernameCol) {
                $_SESSION['customer_username'] = $username;
            }

            $welcomeData = [
                'full_name' => $fullName,
                'username'  => $username,
                'email'     => $email,
            ];
            $successMsg = "Welcome to Autocar, {$fullName}! Your account (@{$username}) is ready.";
        } catch (Throwable $e) {
            $errorMsg = 'Could not create account: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — Autocar</title>
    <style>
        :root {
            --bg-page: #0c192c;
            --banner-top: #102a4c;
            --nav-bar: #163763;
            --card-bg: #122642;
            --input-bg: #1a355b;
            --accent: #38bdf8;
            --accent-hover: #0284c7;
            --text-main: #e6f0fa;
            --text-muted: #9fb7d3;
            --border: rgba(148, 185, 224, 0.22);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { font-size: 15.5px; }
        body {
            background-color: var(--bg-page);
            color: var(--text-main);
            font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif;
            line-height: 1.65;
            min-height: 100vh;
        }
        .top-banner { background-color: var(--banner-top); text-align: center; padding: 22px 16px 18px; }
        .top-banner h1 { font-size: 1.75rem; font-weight: 700; color: #f0f7ff; }
        .top-banner p { font-size: 0.9rem; color: var(--text-muted); margin-top: 4px; }
        .sub-nav {
            background-color: var(--nav-bar);
            border-top: 1px solid var(--border);
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 24px;
            padding: 11px 16px;
        }
        .sub-nav a { color: var(--text-main); text-decoration: none; font-size: 0.92rem; font-weight: 500; }
        .sub-nav a:hover, .sub-nav a.active { color: var(--accent); }
        .page-wrap { max-width: 460px; margin: 34px auto 48px; padding: 0 16px; }
        .auth-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 26px 24px;
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.28);
        }
        .auth-card h2 { text-align: center; font-size: 1.45rem; margin-bottom: 20px; color: #ffffff; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-size: 0.88rem; color: var(--text-muted); margin-bottom: 6px; font-weight: 500; }
        .form-group input {
            width: 100%;
            padding: 10px 13px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background-color: var(--input-bg);
            color: var(--text-main);
            font-family: inherit;
            font-size: 0.94rem;
            outline: none;
        }
        .form-group input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.16); }
        .btn-submit {
            width: 100%;
            margin-top: 8px;
            padding: 11px 16px;
            border: none;
            border-radius: 8px;
            background-color: var(--accent);
            color: #071526;
            font-family: inherit;
            font-size: 0.96rem;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-submit:hover { background-color: var(--accent-hover); color: #ffffff; }
        .alert { padding: 14px 16px; border-radius: 10px; margin-bottom: 18px; font-size: 0.92rem; line-height: 1.6; }
        .alert-success { background-color: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.45); color: #a7f3d0; }
        .alert-error { background-color: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.45); color: #fca5a5; }
        .welcome-box {
            background: rgba(56, 189, 248, 0.1);
            border: 1px solid rgba(56, 189, 248, 0.35);
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 18px;
        }
        .welcome-box h3 { color: #ffffff; font-size: 1.05rem; margin-bottom: 6px; }
        .welcome-box p { color: var(--text-muted); font-size: 0.88rem; margin-bottom: 12px; }
        .welcome-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn-link {
            display: inline-block;
            padding: 8px 14px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 0.86rem;
            font-weight: 600;
        }
        .btn-link-primary { background-color: var(--accent); color: #071526; }
        .btn-link-secondary { background-color: var(--input-bg); color: var(--text-main); border: 1px solid var(--border); }
    </style>
</head>
<body>
    <header class="top-banner">
        <h1>Create Account</h1>
        <p>Join Autocar Car Rental System</p>
    </header>

    <nav class="sub-nav">
        <a href="index.php">Home</a>
        <a href="cars.php">Cars</a>
        <a href="booking.php">Booking</a>
        <a href="register.php" class="active">Register</a>
        <a href="login.php">Login</a>
    </nav>

    <main class="page-wrap">
        <section class="auth-card">
            <h2>Register</h2>

            <?php if ($successMsg !== '' && $welcomeData !== null): ?>
                <div class="alert alert-success"><?= htmlspecialchars($successMsg) ?></div>
                <div class="welcome-box">
                    <h3>Welcome aboard, <?= htmlspecialchars($welcomeData['full_name']) ?>!</h3>
                    <p>
                        Account <strong>@<?= htmlspecialchars($welcomeData['username']) ?></strong> (<?= htmlspecialchars($welcomeData['email']) ?>) is active.
                    </p>
                    <div class="welcome-actions">
                        <a href="booking.php" class="btn-link btn-link-primary">Reserve a Car Now</a>
                        <a href="login.php" class="btn-link btn-link-secondary">Go to Login</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($errorMsg !== ''): ?>
                <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" placeholder="First name" required>
                </div>
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" placeholder="Last name" required>
                </div>
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Username" required>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" placeholder="name@example.com" required>
                </div>
                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="text" id="phone" name="phone" placeholder="Phone number" required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" minlength="6" placeholder="At least 6 characters" <?= $hasPasswordCol ? 'required' : '' ?>>
                </div>
                <button type="submit" name="register_user" class="btn-submit">Create Account</button>
            </form>
        </section>
    </main>
</body>
</html>