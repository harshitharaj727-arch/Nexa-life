<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
$user = require_login();
$uid = (int)$user['id'];
$pageTitle = 'Memoire';

$settingsStmt = $pdo->prepare('SELECT * FROM diary_settings WHERE user_id=?');
$settingsStmt->execute([$uid]);
$diarySettings = $settingsStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'lock') {
    verify_csrf();
    unset($_SESSION['diary_unlocked'], $_SESSION['diary_activity']);
    redirect('/nexalife/modules/diary.php');
}

$lastActivity = (int)($_SESSION['diary_activity'] ?? 0);
$timeout = $diarySettings ? max(1, (int)$diarySettings['inactivity_minutes']) * 60 : 900;
if (!empty($_SESSION['diary_unlocked']) && $lastActivity && time() - $lastActivity > $timeout) {
    unset($_SESSION['diary_unlocked'], $_SESSION['diary_activity']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'setup' && !$diarySettings) {
        $password = (string)($_POST['password'] ?? '');
        if (strlen($password) < 6 || $password !== ($_POST['password_confirm'] ?? '')) {
            flash('diary', 'Use at least 6 characters and make both passwords match.');
        } else {
            $pdo->prepare('INSERT INTO diary_settings (user_id,password_hash) VALUES (?,?)')
                ->execute([$uid, password_hash($password, PASSWORD_DEFAULT)]);
            $_SESSION['diary_unlocked'] = $uid;
            $_SESSION['diary_activity'] = time();
            flash('diary', 'Your diary password was created.');
        }
        redirect('/nexalife/modules/diary.php');
    }
    if ($action === 'unlock' && $diarySettings) {
        if (password_verify((string)($_POST['password'] ?? ''), $diarySettings['password_hash'])) {
            $_SESSION['diary_unlocked'] = $uid;
            $_SESSION['diary_activity'] = time();
        } else {
            flash('diary', 'Incorrect diary password.');
        }
        redirect('/nexalife/modules/diary.php');
    }
    if ($action === 'recover_password' && $diarySettings) {
        $accountStmt = $pdo->prepare('SELECT password_hash FROM users WHERE id=?');
        $accountStmt->execute([$uid]);
        $account = $accountStmt->fetch();
        $new = (string)($_POST['new_password'] ?? '');
        if (!$account || !password_verify((string)($_POST['account_password'] ?? ''), $account['password_hash']) || strlen($new) < 6 || $new !== ($_POST['new_password_confirm'] ?? '')) {
            flash('diary', 'Recovery failed. Verify your NexaLife password and new diary password.');
        } else {
            $pdo->prepare('UPDATE diary_settings SET password_hash=? WHERE user_id=?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('diary', 'Diary password recovered.');
        }
        redirect('/nexalife/modules/diary.php');
    }
    if (!empty($_SESSION['diary_unlocked']) && (int)$_SESSION['diary_unlocked'] === $uid) {
        $_SESSION['diary_activity'] = time();
        if ($action === 'change_password') {
            $current = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            if (!password_verify($current, $diarySettings['password_hash']) || strlen($new) < 6 || $new !== ($_POST['new_password_confirm'] ?? '')) {
                flash('diary', 'Password change failed. Check your current password and confirmation.');
            } else {
                $pdo->prepare('UPDATE diary_settings SET password_hash=? WHERE user_id=?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                flash('diary', 'Diary password changed.');
            }
            redirect('/nexalife/modules/diary.php?view=settings');
        }
        if ($action === 'settings') {
            $theme = ($_POST['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
            $minutes = max(1, min(120, (int)($_POST['inactivity_minutes'] ?? 15)));
            $pdo->prepare('UPDATE diary_settings SET theme=?, inactivity_minutes=? WHERE user_id=?')->execute([$theme, $minutes, $uid]);
            flash('diary', 'Diary settings saved.');
            redirect('/nexalife/modules/diary.php?view=settings');
        }
        if (in_array($action, ['save', 'draft'], true)) {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            $entryDate = (string)($_POST['entry_date'] ?? date('Y-m-d'));
            if ($action !== 'draft' && (!$title || !$body)) {
                flash('diary', 'A title, date and entry are required.');
                redirect('/nexalife/modules/diary.php?view=write');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
                flash('diary', 'A valid date is required.');
                redirect('/nexalife/modules/diary.php?view=write');
            }
            if ($action === 'draft') {
                $title = $title ?: 'Untitled draft';
                $body = $body ?: ' ';
            }
            $photoPath = null;
            if (!empty($_FILES['photo']['name'])) {
                $file = $_FILES['photo'];
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !isset($allowed[$mime]) || $file['size'] > 5 * 1024 * 1024) {
                    flash('diary', 'Photo upload failed or is not a supported image under 5 MB.');
                    redirect('/nexalife/modules/diary.php?view=write');
                }
                $dir = __DIR__ . '/../uploads/diary';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $name = 'diary_' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
                    flash('diary', 'Photo could not be saved.');
                    redirect('/nexalife/modules/diary.php?view=write');
                }
                $photoPath = '/nexalife/uploads/diary/' . $name;
            }
            $status = $action === 'draft' ? 'draft' : 'published';
            $values = [$title, $entryDate, (string)($_POST['tags'] ?? ''), $body, $status];
            if ($id) {
                $check = $pdo->prepare('SELECT id,photo_path FROM diary_entries WHERE id=? AND user_id=?');
                $check->execute([$id, $uid]);
                $existing = $check->fetch();
                if (!$existing) redirect('/nexalife/modules/diary.php?view=entries');
                if ($photoPath) {
                    $sql = 'UPDATE diary_entries SET title=?,entry_date=?,tags=?,body=?,status=?,photo_path=? WHERE id=? AND user_id=?';
                    $pdo->prepare($sql)->execute([...$values, $photoPath, $id, $uid]);
                } else {
                    $sql = 'UPDATE diary_entries SET title=?,entry_date=?,tags=?,body=?,status=? WHERE id=? AND user_id=?';
                    $pdo->prepare($sql)->execute([...$values, $id, $uid]);
                }
            } else {
                $sql = 'INSERT INTO diary_entries (user_id,title,entry_date,tags,body,status,photo_path) VALUES (?,?,?,?,?,?,?)';
                $pdo->prepare($sql)->execute([$uid, ...$values, $photoPath]);
            }
            flash('diary', $action === 'draft' ? 'Draft saved.' : 'Diary entry saved.');
            redirect('/nexalife/modules/diary.php?view=entries');
        }
        if ($action === 'delete') {
            $pdo->prepare('DELETE FROM diary_entries WHERE id=? AND user_id=?')->execute([(int)$_POST['id'], $uid]);
            flash('diary', 'Entry deleted.');
            redirect('/nexalife/modules/diary.php?view=entries');
        }
        if ($action === 'favourite') {
            $pdo->prepare('UPDATE diary_entries SET is_favourite=1-is_favourite WHERE id=? AND user_id=?')->execute([(int)$_POST['id'], $uid]);
            redirect('/nexalife/modules/diary.php?view=' . (($_POST['next_view'] ?? '') === 'favourites' ? 'favourites' : 'entries'));
        }
    }
}

$unlocked = !empty($_SESSION['diary_unlocked']) && (int)$_SESSION['diary_unlocked'] === $uid;
if ($unlocked) $_SESSION['diary_activity'] = time();
$view = $_GET['view'] ?? 'home';
$allowedViews = ['home','write','entries','calendar','favourites','settings'];
if (!in_array($view, $allowedViews, true)) $view = 'home';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/sidebar.php';
?>
<div class="diary-app <?= e($diarySettings['theme'] ?? 'light') ?>">
<?php if (!$diarySettings): ?>
  <section class="diary-lock"><div class="diary-lock-card">
    <div class="diary-emoji">📔</div><h1>Create your diary password</h1><p>This password is separate from your NexaLife password.</p>
    <?php if ($message = flash('diary')): ?><div class="diary-alert"><?= e($message) ?></div><?php endif; ?>
    <form method="post" class="diary-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="setup">
      <label>Diary password<input type="password" name="password" minlength="6" required></label>
      <label>Confirm password<input type="password" name="password_confirm" minlength="6" required></label><button>Create & open diary</button>
    </form>
  </div></section>
<?php elseif (!$unlocked): ?>
  <section class="diary-lock"><div class="diary-lock-card">
    <div class="diary-emoji">🔐</div><h1>Memoire</h1><p>Enter your independent diary password to unlock.</p>
    <?php if ($message = flash('diary')): ?><div class="diary-alert"><?= e($message) ?></div><?php endif; ?>
    <form method="post" class="diary-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="unlock">
      <label>Diary password<input type="password" name="password" required autofocus></label><button>Unlock Diary</button>
    </form>
    <details class="diary-recovery"><summary>Forgot diary password?</summary><form method="post" class="diary-form">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="recover_password">
      <label>NexaLife password<input type="password" name="account_password" required></label>
      <label>New diary password<input type="password" name="new_password" minlength="6" required></label>
      <label>Confirm diary password<input type="password" name="new_password_confirm" minlength="6" required></label><button>Recover password</button>
    </form></details>
  </div></section>
<?php else: ?>
  <div class="diary-opening" aria-hidden="true"><div>Memoire</div></div>
  <header class="diary-header">
    <div><span class="diary-kicker">Memoire</span><h1><?= ['home'=>'A quiet space for you','write'=>'Write a new memory','entries'=>'Previous entries','calendar'=>'Memory calendar','favourites'=>'Favourite memories','settings'=>'Diary settings'][$view] ?></h1></div>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="lock"><button class="diary-lock-button">🔒 Lock Diary</button></form>
  </header>
  <nav class="diary-nav">
    <a class="<?= $view==='home'?'active':'' ?>" href="?view=home">Home</a><a class="<?= $view==='write'?'active':'' ?>" href="?view=write">Write</a>
    <a class="<?= $view==='entries'?'active':'' ?>" href="?view=entries">Entries</a><a class="<?= $view==='calendar'?'active':'' ?>" href="?view=calendar">Calendar</a>
    <a class="<?= $view==='favourites'?'active':'' ?>" href="?view=favourites">Favourites</a>
    <a class="<?= $view==='settings'?'active':'' ?>" href="?view=settings">Settings</a>
  </nav>
  <?php if ($message = flash('diary')): ?><div class="diary-alert"><?= e($message) ?></div><?php endif; ?>
  <?php
  if ($view === 'write'):
      $edit = null;
      if (!empty($_GET['id'])) { $st=$pdo->prepare('SELECT * FROM diary_entries WHERE id=? AND user_id=?'); $st->execute([(int)$_GET['id'],$uid]); $edit=$st->fetch(); }
  ?>
    <form method="post" enctype="multipart/form-data" class="diary-editor">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">
      <input class="diary-title-input" name="title" maxlength="180" placeholder="Give this memory a title..." value="<?= e($edit['title'] ?? '') ?>" required>
      <div class="diary-editor-meta">
        <label>Date<input type="date" name="entry_date" value="<?= e($edit['entry_date'] ?? date('Y-m-d')) ?>" required></label>
        <label>Tags<input name="tags" value="<?= e($edit['tags'] ?? '') ?>" placeholder="family, joy"></label>
      </div>
      <textarea class="diary-paper" name="body" rows="15" placeholder="Dear diary..." required><?= e($edit['body'] ?? '') ?></textarea>
      <label class="diary-photo">Add photograph<input type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp"></label>
      <?php if (!empty($edit['photo_path'])): ?><img class="diary-edit-photo" src="<?= e($edit['photo_path']) ?>" alt="Entry photograph"><?php endif; ?>
      <div class="diary-editor-actions"><button type="submit" name="action" value="draft" formnovalidate>Save draft</button><button type="submit" name="action" value="save">Save entry</button></div>
    </form>
  <?php elseif ($view === 'entries' || $view === 'favourites'):
      $search = trim((string)($_GET['q'] ?? '')); $date = (string)($_GET['date'] ?? '');
      $sql = 'SELECT * FROM diary_entries WHERE user_id=?'; $params = [$uid];
      if ($view === 'favourites') { $sql .= ' AND is_favourite=1'; }
      if ($search !== '') { $sql .= ' AND (title LIKE ? OR body LIKE ? OR tags LIKE ?)'; $params[]='%'.$search.'%'; $params[]='%'.$search.'%'; $params[]='%'.$search.'%'; }
      if ($date) { $sql .= ' AND entry_date=?'; $params[]=$date; }
      $sql .= ' ORDER BY entry_date DESC, id DESC';
      $st=$pdo->prepare($sql); $st->execute($params); $entries=$st->fetchAll();
  ?>
    <form class="diary-filters" method="get"><input type="hidden" name="view" value="<?= e($view) ?>"><input name="q" placeholder="Search entries..." value="<?= e($search) ?>"><input type="date" name="date" value="<?= e($date) ?>"><button>Filter</button></form>
    <div class="diary-cards">
      <?php foreach ($entries as $entry): ?>
        <article class="diary-card"><div class="diary-card-top"><time><?= e(date('d M Y', strtotime($entry['entry_date']))) ?></time></div>
          <?php if ($entry['photo_path']): ?><img src="<?= e($entry['photo_path']) ?>" alt=""><?php endif; ?>
          <h2><?= e($entry['title']) ?></h2><p><?= e(mb_strimwidth(strip_tags($entry['body']),0,180,'…')) ?></p>
          <div class="diary-card-tags"><?= e($entry['tags']) ?></div>
          <div class="diary-card-actions">
            <a href="?view=write&id=<?= e($entry['id']) ?>">Edit</a>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="favourite"><input type="hidden" name="id" value="<?= e($entry['id']) ?>"><input type="hidden" name="next_view" value="<?= e($view) ?>"><button><?= $entry['is_favourite']?'★ Favourite':'☆ Favourite' ?></button></form>
            <form method="post" onsubmit="return confirm('Delete this entry?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($entry['id']) ?>"><button class="danger">Delete</button></form>
          </div>
        </article>
      <?php endforeach; ?>
    </div><?php if (!$entries): ?><p class="diary-empty">No memories found in this view.</p><?php endif; ?>
  <?php elseif ($view === 'calendar'):
      $month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? $_GET['month'] : date('Y-m');
      $start = new DateTime($month.'-01'); $days=(int)$start->format('t'); $offset=(int)$start->format('N')-1;
      $st=$pdo->prepare('SELECT * FROM diary_entries WHERE user_id=? AND entry_date BETWEEN ? AND ? ORDER BY entry_date'); $st->execute([$uid,$month.'-01',$month.'-'.$days]); $byDate=[];
      foreach($st->fetchAll() as $e) $byDate[$e['entry_date']][]=$e;
  ?>
    <div class="diary-calendar-tools"><a href="?view=calendar&month=<?= e((clone $start)->modify('-1 month')->format('Y-m')) ?>">‹ Previous</a><h2><?= e($start->format('F Y')) ?></h2><a href="?view=calendar&month=<?= e((clone $start)->modify('+1 month')->format('Y-m')) ?>">Next ›</a></div>
    <div class="diary-calendar"><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div><div>Sun</div>
    <?php for($i=0;$i<$offset;$i++): ?><div class="calendar-empty"></div><?php endfor; for($d=1;$d<=$days;$d++):
      $key=$month.'-'.str_pad((string)$d,2,'0',STR_PAD_LEFT); ?>
      <div class="calendar-day"><strong><?= $d ?></strong><?php foreach($byDate[$key] ?? [] as $entry): ?><a href="?view=write&id=<?= e($entry['id']) ?>"><?= e(mb_strimwidth($entry['title'],0,18,'…')) ?></a><?php endforeach; ?></div>
    <?php endfor; ?></div>
  <?php elseif ($view === 'settings'): ?>
    <div class="diary-settings-grid">
      <form method="post" class="diary-settings-card"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="change_password"><h2>Change diary password</h2><label>Current password<input type="password" name="current_password" required></label><label>New password<input type="password" name="new_password" minlength="6" required></label><label>Confirm new password<input type="password" name="new_password_confirm" minlength="6" required></label><button>Change password</button></form>
      <form method="post" class="diary-settings-card"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="recover_password"><h2>Secure recovery</h2><p>Reset with your NexaLife account password.</p><label>NexaLife password<input type="password" name="account_password" required></label><label>New diary password<input type="password" name="new_password" minlength="6" required></label><label>Confirm new diary password<input type="password" name="new_password_confirm" minlength="6" required></label><button>Recover password</button></form>
      <form method="post" class="diary-settings-card"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="settings"><h2>Appearance & security</h2><label>Theme<select name="theme"><option value="light" <?= ($diarySettings['theme']??'light')==='light'?'selected':'' ?>>Light</option><option value="dark" <?= ($diarySettings['theme']??'light')==='dark'?'selected':'' ?>>Dark</option></select></label><label>Auto-lock after (minutes)<input type="number" name="inactivity_minutes" min="1" max="120" value="<?= e($diarySettings['inactivity_minutes'] ?? 15) ?>"></label><button>Save settings</button></form>
    </div>
  <?php else:
      $st=$pdo->prepare('SELECT * FROM diary_entries WHERE user_id=? ORDER BY entry_date DESC LIMIT 3'); $st->execute([$uid]); $recent=$st->fetchAll();
      $monthDay=date('m-d');
      $st=$pdo->prepare("SELECT * FROM diary_entries WHERE user_id=? AND DATE_FORMAT(entry_date,'%m-%d')=? AND entry_date<? ORDER BY entry_date DESC");
      $st->execute([$uid,$monthDay,date('Y-m-d')]); $onThisDay=$st->fetchAll();
  ?>
    <section class="diary-home">
      <div class="diary-welcome"><div><span>Today, <?= e(date('l')) ?></span><h2><?= e(date('F j, Y')) ?></h2><p>Pause for a moment and keep what matters.</p></div><a href="?view=write">Write today's entry</a></div>
      <h2 class="diary-section-title">Recent memories</h2>
      <div class="diary-cards"><?php foreach($recent as $entry): ?><article class="diary-card"><div class="diary-card-top"><time><?= e(date('d M Y',strtotime($entry['entry_date']))) ?></time></div><?php if($entry['photo_path']): ?><img src="<?= e($entry['photo_path']) ?>" alt=""><?php endif; ?><h2><?= e($entry['title']) ?></h2><p><?= e(mb_strimwidth(strip_tags($entry['body']),0,140,'…')) ?></p></article><?php endforeach; if(!$recent): ?><p class="diary-empty">Your first page is waiting.</p><?php endif; ?></div>
      <?php if($onThisDay): ?><h2 class="diary-section-title">On this day in previous years</h2><div class="diary-cards"><?php foreach($onThisDay as $entry): ?><article class="diary-card"><time><?= e(date('d M Y',strtotime($entry['entry_date']))) ?></time><h2><?= e($entry['title']) ?></h2><p><?= e(mb_strimwidth(strip_tags($entry['body']),0,140,'…')) ?></p></article><?php endforeach; ?></div><?php endif; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
