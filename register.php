<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $phone = preg_replace('/[^0-9+]/', '', trim((string) ($_POST['phone'] ?? '')));
    if ($phone !== '' && !str_starts_with($phone, '+')) {
        $phone = strlen(preg_replace('/\D/', '', $phone)) === 10 ? '+91' . preg_replace('/\D/', '', $phone) : '+' . preg_replace('/\D/', '', $phone);
    }
    $password = (string) ($_POST['password'] ?? '');
    $phoneDigits = preg_replace('/\D/', '', $phone);
    if (strlen($name) < 2 || !$email || strlen($phoneDigits) < 8 || strlen($phoneDigits) > 15 || strlen($password) < 8) {
        $error = 'Enter a valid name, email, phone number and a password of at least 8 characters.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO users (full_name,email,password_hash,phone) VALUES (?,?,?,?)');
        try {
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $phone]);
            $_SESSION['user'] = ['id' => (int) $pdo->lastInsertId(), 'full_name' => $name, 'email' => $email, 'phone' => $phone];
            redirect('/nexalife/dashboard.php');
        } catch (PDOException) { $error = 'That email or phone number is already registered.'; }
    }
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Register - NexaLife</title><link rel="stylesheet" href="/nexalife/assets/css/style.css"><link rel="stylesheet" href="/nexalife/assets/css/nexalife-universe.css?v=galaxy"></head>
<body class="auth-page"><main class="auth-card"><h1>Create account</h1>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<label>Full name<input name="full_name" required></label><label>Email<input type="email" name="email" required></label>
<label>Phone number<input name="phone" type="tel" placeholder="+919876543210" required></label>
<label>Password<input type="password" name="password" minlength="8" required></label><button>Create account</button></form>
<p><a href="/nexalife/login.php">Already have an account?</a></p></main></body></html>
