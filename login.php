<?php
session_start();
require_once __DIR__ . '/config/db.php';

$successMsg = '';
$errorMsg = '';

$colStmt = $pdo->prepare("
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customers'
");
$colStmt->execute();
$custCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);

$hasUsername = in_array('username', $custCols, true);
$hasEmail    = in_array('email', $custCols, true);
$hasPhone    = in_array('phone', $custCols, true);
$hasPassword = in_array('password', $custCols, true);
$hasLicense  = in_array('license_number', $custCols, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_user'])) {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        $errorMsg = 'Please enter your username or email and password.';
    } else {
        try {
            $selectCols = ['customer_id', 'full_name'];
            if ($hasUsername) $selectCols[] = 'username';
            if ($hasEmail)    $selectCols[] = 'email';
            if ($hasPhone)    $selectCols[] = 'phone';
            if ($hasPassword) $selectCols[] = 'password';
            if ($hasLicense)  $selectCols[] = 'license_number';

            $whereParts = [];
            $params = [];

            if ($hasUsername) {
                $whereParts[] = 'LOWER(username) = LOWER(:username)';
                $params[':username'] = $identifier;
            }
            if ($hasEmail) {
                $whereParts[] = 'LOWER(email) = LOWER(:email)';
                $params[':email'] = $identifier;
            }
            if (empty($whereParts) && $hasLicense) {
                $whereParts[] = 'UPPER(license_number) = UPPER(:license)';
                $params[':license'] = $identifier;
            }

            $sql = "SELECT " . implode(', ', $selectCols) . " FROM customers WHERE " . implode(' OR ', $whereParts) . " LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $user = $stmt->fetch();

            $passwordMatches = false;
            if ($user) {
                if ($hasPassword && !empty($user['password'])) {
                    $passwordMatches = password_verify($password, $user['password']);
                } elseif ($hasPhone && !empty($user['phone'])) {
                    // Fallback for legacy accounts created before adding password column
                    $passwordMatches = ($password === $user['phone']);
                }
            }

            if ($user && $passwordMatches) {
                session_regenerate_id(true);
                $_SESSION['customer_id'] = (int) $user['customer_id'];
                $_SESSION['customer_name'] = $user['full_name'];
                if ($hasUsername && !empty($user['username'])) {
                    $_SESSION['customer_username'] = $user['username'];
                }
                $displayHandle = !empty($user['username']) ? '@' . $user['username'] : ($user['email'] ?? '');
                $successMsg = "Welcome back, {$user['full_name']}" . ($displayHandle !== '' ? " ({$displayHandle})" : '') . "! You are now signed in.";
            } else {
                $errorMsg = 'Invalid credentials. Please check your username/email and password.';
            }
        } catch (Throwable $e) {
            $errorMsg = 'Login error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Autocar</title>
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
            letter-spacing: 0.01em;
            min-height: 100vh;
        }

        .top-banner {
            background-color: var(--banner-top);
            text-align: center;
            padding: 22px 16px 18px;
        }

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

        .sub-nav a {
            color: var(--text-main);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 500;
        }

        .sub-nav a:hover, .sub-nav a.active { color: var(--accent); }

        .page-wrap { max-width: 440px; margin: 36px auto 48px; padding: 0 16px; }

        .auth-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 26px 24px;
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.28);
        }

        .auth-card h2 { text-align: center; font-size: 1.45rem; margin-bottom: 20px; color: #ffffff; }
        .form-group { margin-bottom: 16px; }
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

        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem; line-height: 1.5; }
        .alert-success { background-color: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #86efac; }
        .alert-error { background-color: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; }

        .helper-link { text-align: center; margin-top: 14px; font-size: 0.88rem; color: var(--text-muted); }
        .helper-link a { color: var(--accent); text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <header class="top-banner">
        <h1>Sign In</h1>
        <p>Autocar Car Rental System</p>
    </header>

    <nav class="sub-nav">
        <a href="index.php">Home</a>
        <a href="cars.php">Cars</a>
        <a href="register.php">Register</a>
        <a href="login.php" class="active">Login</a>
        <?php if (!empty($_SESSION['customer_id'])): ?>
            <a href="logout.php">Logout</a>
        <?php endif; ?>
    </nav>

    <main class="page-wrap">
        <section class="auth-card">
            <h2>Login</h2>

            <?php if ($successMsg !== ''): ?>
                <div class="alert alert-success"><?= htmlspecialchars($successMsg) ?></div>
            <?php endif; ?>

            <?php if ($errorMsg !== ''): ?>
                <div class="alert alert-error"><?= htmlspecialchars($errorMsg) ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label for="identifier">Username or Email</label>
                    <input type="text" id="identifier" name="identifier" placeholder="username or name@example.com" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                </div>

                <button type="submit" name="login_user" class="btn-submit">Login</button>
            </form>

            <div class="helper-link">
                Don't have an account? <a href="register.php">Create Account</a>
            </div>
        </section>
    </main>
</body>
</html>