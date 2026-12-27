<?php
require_once __DIR__.'/../includes/auth.php'; require_once __DIR__.'/../includes/functions.php'; require_once __DIR__.'/../config/database.php';
$user=require_login();$uid=(int)$user['id'];$pageTitle='Documents';
$uploadDir=realpath(__DIR__.'/../uploads') ?: (__DIR__.'/../uploads');
if(!is_dir($uploadDir))mkdir($uploadDir,0755,true);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 if(($_POST['action']??'')==='delete'){
  $s=$pdo->prepare('SELECT file_path FROM documents WHERE id=? AND user_id=?');$s->execute([(int)$_POST['id'],$uid]);$r=$s->fetch();
  if($r&&$r['file_path']&&is_file(__DIR__.'/../'.$r['file_path']))unlink(__DIR__.'/../'.$r['file_path']);
  $s=$pdo->prepare('DELETE FROM documents WHERE id=? AND user_id=?');$s->execute([(int)$_POST['id'],$uid]);
 }else{
  $filePath=null;$original=null;
  if(!empty($_FILES['document']['name'])){
   $file=$_FILES['document'];$allowed=['application/pdf','image/jpeg','image/png'];
   $mime=mime_content_type($file['tmp_name']);
   if($file['error']!==UPLOAD_ERR_OK||$file['size']>5*1024*1024||!in_array($mime,$allowed,true))exit('Invalid document. Use PDF/JPEG/PNG under 5 MB.');
   $original=basename($file['name']);$name=bin2hex(random_bytes(16)).'.'.pathinfo($original,PATHINFO_EXTENSION);
   move_uploaded_file($file['tmp_name'],$uploadDir.'/'.$name);$filePath='uploads/'.$name;
  }
  $stmt=$pdo->prepare('INSERT INTO documents(user_id,name,category,reference_number,issue_date,expiry_date,file_path,original_name) VALUES(?,?,?,?,?,?,?,?)');
  $stmt->execute([$uid,$_POST['name'],$_POST['category'],$_POST['reference_number'],$_POST['issue_date'] ?: null,$_POST['expiry_date'] ?: null,$filePath,$original]);
 }
 redirect('/nexalife/modules/documents.php');
}
$s=$pdo->prepare('SELECT * FROM documents WHERE user_id=? ORDER BY id DESC');$s->execute([$uid]);$rows=$s->fetchAll();
require __DIR__.'/../includes/header.php';require __DIR__.'/../includes/sidebar.php';?>
<section class="page-heading"><h1>Documents</h1></section>
<div class="grid-two"><form class="panel form-grid" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
<label>Name<input name="name" required></label><label>Category<input name="category"></label><label>Reference number<input name="reference_number"></label>
<label>Issue date<input type="date" name="issue_date"></label><label>Expiry date<input type="date" name="expiry_date"></label>
<label>File<input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png"></label><button>Upload document</button></form>
<article class="panel"><h2>Records</h2><?php foreach($rows as $row):?><div class="list-row"><div><strong><?=e($row['name'])?></strong><small><?=e($row['category'])?> <?=e($row['expiry_date'])?></small>
<?php if($row['file_path']):?><small><?=e($row['original_name'])?></small><?php endif;?></div><form method="post" onsubmit="return confirm('Delete document?')"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=e($row['id'])?>"><button class="link danger">Delete</button></form></div><?php endforeach;if(!$rows):?><p class="muted">No documents yet.</p><?php endif;?></article></div>
<?php require __DIR__.'/../includes/footer.php';
