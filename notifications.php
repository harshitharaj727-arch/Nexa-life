<?php
require_once __DIR__.'/includes/auth.php'; require_once __DIR__.'/includes/functions.php'; require_once __DIR__.'/config/database.php';
$user=require_login(); $pageTitle='Notifications';
require __DIR__.'/includes/header.php'; require __DIR__.'/includes/sidebar.php';
?>
<section class="page-heading"><h1>Notifications</h1></section>
<article class="panel"><p>Reminders are generated while the application is open. No closed-browser background notifications are enabled.</p></article>
<?php
$uid=$user['id'];
$notices=[];
$q=$pdo->prepare("SELECT title,due_date FROM tasks WHERE user_id=? AND status='Pending' AND due_date <= CURDATE()+INTERVAL 7 DAY ORDER BY due_date"); $q->execute([$uid]); foreach($q as $r)$notices[]='Task due: '.$r['title'].' ('.$r['due_date'].')';
$q=$pdo->prepare("SELECT name,due_date FROM bills WHERE user_id=? AND status='Pending' AND due_date <= CURDATE()+INTERVAL 7 DAY ORDER BY due_date"); $q->execute([$uid]); foreach($q as $r)$notices[]='Bill due: '.$r['name'].' ('.$r['due_date'].')';
$q=$pdo->prepare("SELECT name,expiry_date FROM documents WHERE user_id=? AND expiry_date IS NOT NULL AND expiry_date <= CURDATE()+INTERVAL 30 DAY ORDER BY expiry_date"); $q->execute([$uid]); foreach($q as $r)$notices[]='Document expires: '.$r['name'].' ('.$r['expiry_date'].')';
foreach($notices as $n): ?><div class="list-row"><?= e($n) ?></div><?php endforeach; if(!$notices): ?><p class="muted">No upcoming reminders.</p><?php endif;
require __DIR__.'/includes/footer.php';
