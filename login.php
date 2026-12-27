<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
if (!empty($_SESSION['user'])) redirect('/nexalife/dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $password = (string) ($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $user['id'], 'full_name' => $user['full_name'], 'email' => $user['email']];
        redirect('/nexalife/dashboard.php');
    }
    $error = 'Invalid email or password.';
}
$pageTitle = 'Login'; ?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Login - NexaLife</title><link rel="stylesheet" href="/nexalife/assets/css/style.css"><link rel="stylesheet" href="/nexalife/assets/css/nexalife-universe.css?v=galaxy"></head>
<body class="auth-page"><main class="auth-card"><h1>NexaLife</h1><p>Your personal life management system</p>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<label>Email<input type="email" name="email" required></label>
<label>Password<input type="password" name="password" required></label>
<button type="submit">Sign in</button></form>
<details class="forgot-password">
<summary>Forgot password?</summary>
<form action="/nexalife/forgot_password.php" method="post">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="request">
<label>Email or mobile number<input name="identifier" required></label>
<label>Send OTP by<select name="channel"><option value="email">Email</option><option value="mobile">Mobile</option></select></label>
<button type="submit">Send OTP</button>
</form>
</details>
<p>New here? <a href="/nexalife/register.php">Create account</a></p></main></body></html>
