<?php
declare(strict_types=1);
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_start();
header('Content-Type: application/json');

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'nexalife_db';
$user = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

try {
    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database connection failed.']);
    exit;
}

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

if ($action === 'session') {
    echo json_encode(['ok' => true, 'user' => $_SESSION['user'] ?? null]);
    exit;
}

if ($action === 'login') {
    $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $passwordInput = (string) ($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $account = $stmt->fetch();
    if (!$account || !password_verify($passwordInput, $account['password_hash'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Invalid email or password.']);
        exit;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int) $account['id'], 'full_name' => $account['full_name'], 'email' => $account['email'], 'phone' => $account['phone']];
    echo json_encode(['ok' => true, 'redirect' => '/nexalife/dashboard.html']);
    exit;
}

if ($action === 'register') {
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $phone = preg_replace('/[^0-9+]/', '', trim((string) ($_POST['phone'] ?? '')));
    $passwordInput = (string) ($_POST['password'] ?? '');
    $phoneDigits = preg_replace('/\D/', '', (string) $phone);
    if (strlen($name) < 2 || !$email || strlen((string) $phoneDigits) < 8 || strlen((string) $phoneDigits) > 15 || strlen($passwordInput) < 8) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Enter a valid name, email, phone number and password.']);
        exit;
    }
    try {
        $stmt = $pdo->prepare('INSERT INTO users (full_name,email,password_hash,phone) VALUES (?,?,?,?)');
        $stmt->execute([$name, $email, password_hash($passwordInput, PASSWORD_DEFAULT), $phone]);
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int) $pdo->lastInsertId(), 'full_name' => $name, 'email' => $email, 'phone' => $phone];
        echo json_encode(['ok' => true, 'redirect' => '/nexalife/dashboard.html']);
    } catch (PDOException $e) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'That email or phone number is already registered.']);
    }
    exit;
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    echo json_encode(['ok' => true, 'redirect' => '/nexalife/login.html']);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
