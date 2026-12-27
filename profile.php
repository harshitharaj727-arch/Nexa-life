<?php
require_once __DIR__.'/includes/auth.php'; require_once __DIR__.'/includes/functions.php'; require_once __DIR__.'/config/database.php';
$user=require_login(); $pageTitle='Profile'; $message='';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$name=trim((string)$_POST['full_name']);$phone=trim((string)$_POST['phone']);
$s=$pdo->prepare('UPDATE users SET full_name=?,phone=? WHERE id=?');$s->execute([$name,$phone,$user['id']]);$_SESSION['user']['full_name']=$name;$message='Profile updated.';
}
$s=$pdo->prepare('SELECT * FROM users WHERE id=?');$s->execute([$user['id']]);$profile=$s->fetch();
require __DIR__.'/includes/header.php'; require __DIR__.'/includes/sidebar.php'; ?>
<section class="page-heading"><h1>Profile</h1></section><?php if($message):?><div class="alert success"><?=e($message)?></div><?php endif;?>
<form class="panel form-grid" method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
<label>Full name<input name="full_name" value="<?=e($profile['full_name'])?>" required></label>
<label>Phone<input name="phone" value="<?=e($profile['phone'])?>"></label>
<label>Email<input value="<?=e($profile['email'])?>" disabled></label><button>Save profile</button></form>
<?php require __DIR__.'/includes/footer.php';
