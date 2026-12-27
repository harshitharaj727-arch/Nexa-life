<?php
require_once __DIR__.'/../includes/auth.php';
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../config/database.php';
$user=require_login(); $uid=(int)$user['id'];
$configs=[
'tasks'=>['table'=>'tasks','title'=>'Tasks','fields'=>[
 ['title','Title','text',true],['description','Description','textarea',false],['priority','Priority','select',false,['Low','Medium','High']],
 ['category','Category','text',false],['due_date','Due date','date',false]],
 'status'=>'status'],
'expenses'=>['table'=>'expenses','title'=>'Expenses','fields'=>[
 ['amount','Amount','number',true],['category','Category','text',true],['description','Description','textarea',false],['expense_date','Expense date','date',true]],
 'status'=>null],
'bills'=>['table'=>'bills','title'=>'Bills','fields'=>[
 ['name','Name','text',true],['bill_type','Type','text',true],['amount','Amount','number',true],['due_date','Due date','date',true],
 ['status','Status','select',false,['Pending','Paid']],['recurring','Recurring','select',false,['No','Monthly','Yearly']]],
 'status'=>'status'],
'shopping'=>['table'=>'shopping_items','title'=>'Shopping list','fields'=>[
 ['name','Item','text',true],['quantity','Quantity','number',true],['estimated_price','Estimated price','number',true],['category','Category','text',false]],
 'status'=>'purchased'],
'goals'=>['table'=>'goals','title'=>'Goals','fields'=>[
 ['title','Goal','text',true],['target_value','Target','number',true],['current_value','Current progress','number',false],['unit','Unit','text',false],['target_date','Target date','date',false]],
 'status'=>'status'],
'income'=>['table'=>'income','title'=>'Income','fields'=>[
 ['source','Income source','text',true],['amount','Amount','number',true],['transaction_date','Transaction date','date',true]],
 'status'=>null]
];
$config=$configs[$module]; $table=$config['table']; $pageTitle=$config['title'];

if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $action=$_POST['action'] ?? 'save';
 if($action==='delete'){
   $s=$pdo->prepare("DELETE FROM {$table} WHERE id=? AND user_id=?");$s->execute([(int)$_POST['id'],$uid]);
 }elseif($action==='toggle'){
   $id=(int)$_POST['id']; $field=$config['status'];
   if($table==='tasks'){$s=$pdo->prepare("UPDATE tasks SET status=IF(status='Pending','Completed','Pending') WHERE id=? AND user_id=?");}
   elseif($table==='bills'){$s=$pdo->prepare("UPDATE bills SET status=IF(status='Pending','Paid','Pending') WHERE id=? AND user_id=?");}
   elseif($table==='shopping_items'){$s=$pdo->prepare("UPDATE shopping_items SET purchased=IF(purchased=1,0,1) WHERE id=? AND user_id=?");}
   else{$s=$pdo->prepare("UPDATE goals SET status=IF(status='Active','Completed','Active') WHERE id=? AND user_id=?");}
   $s->execute([$id,$uid]);
 }else{
   $columns=array_column($config['fields'],0); $values=[]; $clean=[];
   foreach($columns as $col){$value=$_POST[$col]??'';$clean[$col]=trim((string)$value);$values[]=($clean[$col]===''?null:$clean[$col]);}
   if(!empty($_POST['id'])){
     $sets=implode('=?,', $columns).'=?'; $s=$pdo->prepare("UPDATE {$table} SET {$sets} WHERE id=? AND user_id=?");
     $s->execute([...$values,(int)$_POST['id'],$uid]);
   }else{
     $marks=implode(',',array_fill(0,count($columns),'?'));$cols=implode(',', $columns);
     $s=$pdo->prepare("INSERT INTO {$table} (user_id,{$cols}) VALUES (?,{$marks})");$s->execute([$uid,...$values]);
   }
 }
 redirect('/nexalife/modules/'.$module.'.php');
}
$edit=null;if(isset($_GET['edit'])){$s=$pdo->prepare("SELECT * FROM {$table} WHERE id=? AND user_id=?");$s->execute([(int)$_GET['edit'],$uid]);$edit=$s->fetch();}
$s=$pdo->prepare("SELECT * FROM {$table} WHERE user_id=? ORDER BY id DESC");$s->execute([$uid]);$rows=$s->fetchAll();
require __DIR__.'/../includes/header.php'; require __DIR__.'/../includes/sidebar.php';
?>
<section class="page-heading"><div><h1><?=e($pageTitle)?></h1></div></section>
<div class="grid-two">
<form class="panel form-grid" method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
<input type="hidden" name="action" value="save"><?php if($edit):?><input type="hidden" name="id" value="<?=e($edit['id'])?>"><?php endif;?>
<?php foreach($config['fields'] as $field):
 [$name,$label,$type,$required,$options]=array_pad($field,5,null);$value=$edit[$name]??'';?>
<label><?=e($label)?><?php if($type==='textarea'):?><textarea name="<?=e($name)?>"><?=e($value)?></textarea>
<?php elseif($type==='select'):?><select name="<?=e($name)?>"><?php foreach($options as $opt):?><option <?=($value==$opt?'selected':'')?>><?=e($opt)?></option><?php endforeach;?></select>
<?php else:?><input type="<?=e($type)?>" name="<?=e($name)?>" value="<?=e($value)?>" <?=($required?'required':'')?> step="0.01"><?php endif;?></label>
<?php endforeach;?><button><?=e($edit?'Update':'Add')?></button></form>
<article class="panel"><h2>Records</h2><?php foreach($rows as $row):?><div class="list-row"><div>
<?php
$title=$row['title'] ?? $row['name'] ?? $row['source'] ?? '';
echo '<strong>'.e($title).'</strong>';
foreach(['due_date','expense_date','transaction_date','category','amount','status','purchased'] as $col){if(array_key_exists($col,$row)&&$row[$col]!==null&&$row[$col]!=='')echo '<small>'.e($col).': '.e($row[$col]).'</small>';}
?></div><div class="row-actions">
<?php if($config['status']):?><form method="post"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=e($row['id'])?>"><button class="link">Toggle</button></form><?php endif;?>
<a href="?edit=<?=e($row['id'])?>">Edit</a><form method="post" onsubmit="return confirm('Delete this record?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($row['id'])?>"><button class="link danger">Delete</button></form>
</div></div><?php endforeach;if(!$rows):?><p class="muted">No records yet.</p><?php endif;?></article>
</div>
<?php require __DIR__.'/../includes/footer.php';
