<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../config/database.php';
$user=require_login();
$uid=(int)$user['id'];
$pageTitle='Habit Tracker';

$selectedMonth=$_GET['month'] ?? date('Y-m');
if(!preg_match('/^\d{4}-\d{2}$/',$selectedMonth))$selectedMonth=date('Y-m');
$monthStart=$selectedMonth.'-01';
$monthDate=new DateTime($monthStart);
$days=(int)$monthDate->format('t');

$pdo->exec("CREATE TABLE IF NOT EXISTS habit_sleep_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    log_date DATE NOT NULL,
    bedtime TIME NULL,
    wake_time TIME NULL,
    sleep_minutes INT UNSIGNED DEFAULT 0,
    UNIQUE KEY sleep_user_day (user_id, log_date),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $action=$_POST['action'] ?? '';
    if($action==='save_sleep'){
        $date=(string)($_POST['sleep_date'] ?? '');
        $bedtime=(string)($_POST['bedtime'] ?? '');
        $wakeTime=(string)($_POST['wake_time'] ?? '');
        if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)&&preg_match('/^\d{2}:\d{2}$/',$bedtime)&&preg_match('/^\d{2}:\d{2}$/',$wakeTime)){
            [$bedHour,$bedMinute]=array_map('intval',explode(':',$bedtime));
            [$wakeHour,$wakeMinute]=array_map('intval',explode(':',$wakeTime));
            $bedMinutes=$bedHour*60+$bedMinute;
            $wakeMinutes=$wakeHour*60+$wakeMinute;
            $duration=$wakeMinutes-$bedMinutes;
            if($duration<0)$duration+=1440;
            $stmt=$pdo->prepare('INSERT INTO habit_sleep_logs(user_id,log_date,bedtime,wake_time,sleep_minutes)
                VALUES(?,?,?,?,?)
                ON DUPLICATE KEY UPDATE bedtime=VALUES(bedtime),wake_time=VALUES(wake_time),sleep_minutes=VALUES(sleep_minutes)');
            $stmt->execute([$uid,$date,$bedtime.':00',$wakeTime.':00',$duration]);
        }
    }elseif($action==='add'){
        $name=trim((string)($_POST['name'] ?? ''));
        if($name!==''){
            $stmt=$pdo->prepare('INSERT INTO habits(user_id,name,frequency) VALUES(?,?,?)');
            $stmt->execute([$uid,$name,'Daily']);
        }
    }elseif($action==='delete'){
        $stmt=$pdo->prepare('UPDATE habits SET is_archived=1 WHERE id=? AND user_id=?');
        $stmt->execute([(int)$_POST['habit_id'],$uid]);
    }elseif($action==='toggle'){
        $habitId=(int)$_POST['habit_id'];
        $date=(string)$_POST['log_date'];
        $valid=$pdo->prepare('SELECT id FROM habits WHERE id=? AND user_id=?');
        $valid->execute([$habitId,$uid]);
        if($valid->fetch()&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)&&substr($date,0,7)===$selectedMonth){
            $check=$pdo->prepare('SELECT id FROM habit_logs WHERE habit_id=? AND user_id=? AND log_date=?');
            $check->execute([$habitId,$uid,$date]);
            if($check->fetch()){
                $remove=$pdo->prepare('DELETE FROM habit_logs WHERE habit_id=? AND user_id=? AND log_date=?');
                $remove->execute([$habitId,$uid,$date]);
            }else{
                $insert=$pdo->prepare('INSERT INTO habit_logs(habit_id,user_id,log_date,completed) VALUES(?,?,?,1)');
                $insert->execute([$habitId,$uid,$date]);
            }
        }
        if(!empty($_SERVER['HTTP_X_REQUESTED_WITH'])){
            $countStmt=$pdo->prepare('SELECT COUNT(*) c FROM habit_logs WHERE habit_id=? AND user_id=? AND DATE_FORMAT(log_date,"%Y-%m")=?');
            $countStmt->execute([$habitId,$uid,$selectedMonth]);
            $completed=(int)$countStmt->fetch()['c'];
            header('Content-Type: application/json');
            echo json_encode(['success'=>true,'completed'=>$completed]);
            exit;
        }
    }
    redirect('/nexalife/modules/habits.php?month='.rawurlencode($selectedMonth));
}

$sleepStmt=$pdo->prepare('SELECT * FROM habit_sleep_logs WHERE user_id=? AND log_date>=? AND log_date<?
    ORDER BY log_date DESC');
$sleepEnd=(clone $monthDate)->modify('+1 month')->format('Y-m-d');
$sleepStmt->execute([$uid,$monthStart,$sleepEnd]);
$sleepLogs=$sleepStmt->fetchAll();

$habitStmt=$pdo->prepare('SELECT * FROM habits WHERE user_id=? AND is_archived=0 ORDER BY id');
$habitStmt->execute([$uid]);
$habits=$habitStmt->fetchAll();
$habitIds=array_column($habits,'id');
$logs=[];
if($habitIds){
    $placeholders=implode(',',array_fill(0,count($habitIds),'?'));
    $logStmt=$pdo->prepare("SELECT habit_id,log_date FROM habit_logs WHERE user_id=? AND log_date>=? AND log_date<? AND habit_id IN ($placeholders)");
    $nextMonth=(clone $monthDate)->modify('+1 month')->format('Y-m-d');
    $logStmt->execute([$uid,$monthStart,$nextMonth,...$habitIds]);
    foreach($logStmt->fetchAll() as $log)$logs[$log['habit_id'].'|'.$log['log_date']]=true;
}

    $historyStmt=$pdo->prepare("SELECT DATE_FORMAT(log_date,'%Y-%m') month, COUNT(*) completions FROM habit_logs WHERE user_id=? GROUP BY DATE_FORMAT(log_date,'%Y-%m') ORDER BY month DESC");
    $historyStmt->execute([$uid]);
    $historyMonths=$historyStmt->fetchAll();
    $historyLookup=[];
    foreach($historyMonths as $history)$historyLookup[$history['month']]=(int)$history['completions'];
    if(!isset($historyLookup[$selectedMonth]))$historyLookup=$historyLookup;

require __DIR__.'/../includes/header.php';
require __DIR__.'/../includes/sidebar.php';
?>
<section class="page-heading habit-heading">
  <div><h1>Habit Tracker</h1><p>Small habits. Big change.</p></div>
</section>

<section class="habit-controls">
  <form class="habit-add" method="post">
    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
    <input type="hidden" name="action" value="add">
    <input name="name" placeholder="Add a new habit" maxlength="150" required>
    <button type="submit">Add habit</button>
  </form>
</section>

<section class="sleep-panel panel">
  <div class="sleep-heading">
    <div><h2>Sleep time</h2><p>Record bedtime and wake time.</p></div>
  </div>
  <form class="sleep-add" method="post">
    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
    <input type="hidden" name="action" value="save_sleep">
    <label>Date<input type="date" name="sleep_date" value="<?=e(date('Y-m-d'))?>" required></label>
    <label>Bedtime<input type="time" name="bedtime" required></label>
    <label>Wake time<input type="time" name="wake_time" required></label>
    <button type="submit">Save sleep</button>
  </form>
  <?php if($sleepLogs): ?>
    <div class="sleep-log-list">
      <?php foreach($sleepLogs as $sleep):
        $hours=floor((int)$sleep['sleep_minutes']/60);
        $minutes=(int)$sleep['sleep_minutes']%60;
      ?>
        <div><strong><?=e(date('d M Y',strtotime($sleep['log_date'])))?></strong><span><?=e(substr($sleep['bedtime'],0,5))?> – <?=e(substr($sleep['wake_time'],0,5))?></span><b><?= $hours ?>h <?= $minutes ?>m</b></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<nav class="habit-month-list" aria-label="Habit months">
  <?php
  $displayMonths=[];
  $currentDate=new DateTime(date('Y-m').'-01');
  for($i=0;$i<2;$i++){
      $monthDate=(clone $currentDate)->modify("-{$i} months");
      $displayMonths[]=$monthDate;
  }
  foreach($displayMonths as $monthDate):
      $monthValue=$monthDate->format('Y-m');
  ?>
    <a class="<?= $selectedMonth=== $monthValue?'active':'' ?>" href="?month=<?=e($monthValue)?>">
      <?=e($monthDate->format('F Y'))?>
    </a>
  <?php endforeach; ?>
</nav>

<section class="habit-board panel">
  <div class="habit-table-wrap">
    <table class="habit-table">
      <thead>
        <tr>
          <th class="habit-name-head">Habit</th>
          <?php for($day=1;$day<=31;$day++): ?>
            <th class="<?= $day>$days?'outside-month':'' ?>"><?= $day ?></th>
          <?php endfor; ?>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if($habits): foreach($habits as $habit):
          $completed=0;
        ?>
          <tr>
            <td class="habit-name"><?=e($habit['name'])?></td>
            <?php for($day=1;$day<=31;$day++):
              $date=sprintf('%s-%02d',$selectedMonth,$day);
              $checked=$day<=$days&&isset($logs[$habit['id'].'|'.$date]);
              if($checked)$completed++;
            ?>
              <td class="<?= $day>$days?'outside-month':'' ?>">
                <?php if($day<= $days): ?>
                  <label class="habit-check" title="<?=e($date)?>">
                    <input type="checkbox" data-habit="<?=e($habit['id'])?>" data-date="<?=e($date)?>" <?= $checked?'checked':'' ?>>
                    <span></span>
                  </label>
                <?php endif; ?>
              </td>
            <?php endfor; ?>
            <td class="habit-actions">
              <span class="habit-count"><?= $completed ?>/<?= $days ?></span>
              <form method="post" onsubmit="return confirm('Archive this habit? Its history will be kept.')">
                <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="habit_id" value="<?=e($habit['id'])?>">
                <button type="submit" class="habit-delete" aria-label="Archive habit">×</button>
              </form>
            </td>
          </tr>
        <?php endforeach; else: ?>
          <tr><td colspan="33" class="habit-empty">Add a habit to start your monthly tracker.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
$(function(){
  $('.habit-check input').on('change',function(){
    const input=this;
    const row=$(input).closest('tr');
    $.ajax({
      url: window.location.href,
      method:'POST',
      headers:{'X-Requested-With':'XMLHttpRequest'},
      data:{
        csrf_token: <?= json_encode(csrf_token()) ?>,
        action:'toggle',
        habit_id:input.dataset.habit,
        log_date:input.dataset.date
      }
    }).done(function(response){
      const count=row.find('.habit-count');
      const total=count.text().split('/')[1] || '';
      count.text(response.completed + '/' + total);
    }).fail(function(){
      input.checked=!input.checked;
      alert('Could not save that check.');
    });
  });
});
</script>
<?php require __DIR__.'/../includes/footer.php'; ?>
