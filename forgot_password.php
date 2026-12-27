<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

function normalize_phone(string $phone): string {
    $digits = preg_replace('/\D/', '', $phone);
    if (strlen($digits) === 10) return '+91' . $digits;
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) return '+' . $digits;
    return '+' . $digits;
}

function send_email_otp(string $email, string $otp): bool {
    $subject = 'NexaLife password reset OTP';
    $message = "Your NexaLife password reset OTP is {$otp}. It expires in 10 minutes.";
    $headers = "From: NexaLife <no-reply@nexalife.local>\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    return mail($email, $subject, $message, $headers);
}

function send_twilio_otp(string $phone, string $otp): array {
    $sid = getenv('TWILIO_ACCOUNT_SID');
    $token = getenv('TWILIO_AUTH_TOKEN');
    $from = getenv('TWILIO_FROM_NUMBER');
    if (!function_exists('curl_init')) {
        return [false, 'SMS is unavailable because PHP cURL is not enabled.'];
    }
    if (!$sid || !$token || !$from) {
        return [false, 'SMS is unavailable because Twilio is not configured.'];
    }
    $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/" . rawurlencode($sid) . "/Messages.json");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => $sid . ':' . $token,
        CURLOPT_POSTFIELDS => http_build_query([
            'To' => $phone,
            'From' => $from,
            'Body' => "Your NexaLife password reset OTP is {$otp}. It expires in 10 minutes.",
        ]),
    ]);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false || $status < 200 || $status >= 300) {
        return [false, 'SMS could not be sent. Please try again later.'];
    }
    return [true, ''];
}

$error = '';
$message = '';
$step = 'request';
if (!empty($_SESSION['password_reset_verified'])) $step = 'reset';
elseif (!empty($_SESSION['password_reset_pending'])) $step = 'verify';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'request') {
        $channel = (string) ($_POST['channel'] ?? '');
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $user = null;
        if ($channel === 'email' && filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
            $stmt->execute([strtolower($identifier)]);
            $user = $stmt->fetch();
        } elseif ($channel === 'mobile') {
            $phone = normalize_phone($identifier);
            $stmt = $pdo->prepare('SELECT * FROM users WHERE phone = ?');
            $stmt->execute([$phone]);
            $user = $stmt->fetch();
            if (!$user) {
                foreach ($pdo->query('SELECT * FROM users WHERE phone IS NOT NULL') as $candidate) {
                    if (normalize_phone((string) $candidate['phone']) === $phone) {
                        $user = $candidate;
                        break;
                    }
                }
            }
        }

        if (!$user) {
            $message = 'If an account matches, an OTP will be sent.';
        } else {
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if ($channel === 'email') [$sent, $deliveryError] = send_email_otp((string) $user['email'], $otp);
            else [$sent, $deliveryError] = send_twilio_otp((string) $user['phone'], $otp);

            if (!$sent) {
                $error = $deliveryError;
            } else {
                $pdo->prepare('DELETE FROM password_reset_otps WHERE user_id = ?')->execute([$user['id']]);
                $pdo->prepare('INSERT INTO password_reset_otps (user_id, code_hash, channel, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))')
                    ->execute([$user['id'], password_hash($otp, PASSWORD_DEFAULT), $channel]);
                $_SESSION['password_reset_pending'] = [
                    'user_id' => (int) $user['id'],
                    'channel' => $channel,
                ];
                unset($_SESSION['password_reset_verified']);
                $step = 'verify';
                $message = 'OTP sent.';
            }
        }
    } elseif ($action === 'verify') {
        $pending = $_SESSION['password_reset_pending'] ?? null;
        $otp = preg_replace('/\D/', '', (string) ($_POST['otp'] ?? ''));
        if (!$pending || strlen($otp) !== 6) {
            $error = 'Enter the 6-digit OTP.';
        } else {
            $stmt = $pdo->prepare('SELECT * FROM password_reset_otps WHERE user_id = ? AND channel = ? AND used_at IS NULL AND expires_at >= NOW() ORDER BY id DESC LIMIT 1');
            $stmt->execute([$pending['user_id'], $pending['channel']]);
            $record = $stmt->fetch();
            if (!$record || (int) $record['attempts'] >= 5) {
                $error = 'OTP is invalid or expired.';
            } elseif (!password_verify($otp, $record['code_hash'])) {
                $pdo->prepare('UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id = ?')->execute([$record['id']]);
                $error = 'Invalid OTP.';
            } else {
                $pdo->prepare('UPDATE password_reset_otps SET used_at = NOW() WHERE id = ?')->execute([$record['id']]);
                unset($_SESSION['password_reset_pending']);
                $_SESSION['password_reset_verified'] = (int) $pending['user_id'];
                $step = 'reset';
            }
        }
    } elseif ($action === 'reset') {
        $userId = (int) ($_SESSION['password_reset_verified'] ?? 0);
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!$userId || strlen($password) < 8 || $password !== $confirm) {
            $error = 'Passwords must match and contain at least 8 characters.';
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
            $pdo->prepare('DELETE FROM password_reset_otps WHERE user_id = ?')->execute([$userId]);
            unset($_SESSION['password_reset_verified']);
            $message = 'Password updated. You can now sign in.';
            $step = 'request';
        }
    } elseif ($action === 'cancel') {
        unset($_SESSION['password_reset_pending'], $_SESSION['password_reset_verified']);
        $step = 'request';
    }
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Forgot password - NexaLife</title><link rel="stylesheet" href="/nexalife/assets/css/style.css"><link rel="stylesheet" href="/nexalife/assets/css/nexalife-universe.css?v=galaxy"></head>
<body class="auth-page"><main class="auth-card"><h1>Reset password</h1>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert success"><?= e($message) ?></div><?php endif; ?>
<?php if ($step === 'request'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="request">
<label>Email or mobile number<input name="identifier" required></label>
<label>Send OTP by
<select name="channel"><option value="email">Email</option><option value="mobile">Mobile</option></select></label>
<button>Send OTP</button></form>
<?php elseif ($step === 'verify'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="verify">
<label>6-digit OTP<input name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label><button>Verify OTP</button></form>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="cancel"><button type="submit">Cancel</button></form>
<?php else: ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="reset">
<label>New password<input type="password" name="password" minlength="8" required></label>
<label>Confirm password<input type="password" name="confirm_password" minlength="8" required></label><button>Update password</button></form>
<?php endif; ?>
<p><a href="/nexalife/login.php">Back to login</a></p></main></body></html>
