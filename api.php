<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
session_name('devkala_session');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off','httponly'=>true,'samesite'=>'Strict']);
session_start();
function respond($data, int $status=200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function fail(string $message, int $status=400): never { respond(['error'=>$message], $status); }
function query(string $sql, array $values=[]): PDOStatement { global $db; $q=$db->prepare($sql); $q->execute($values); return $q; }
function textval(array $data, string $key, int $max=10000, string $default=''): string { $s=trim((string)($data[$key]??$default)); if(mb_strlen($s)>$max) fail("$key is too long."); return $s; }
function dateval($value): ?string { if(!$value)return null; $s=str_replace('T',' ',(string)$value); if(strlen($s)===16)$s.=':00'; $d=DateTime::createFromFormat('!Y-m-d H:i:s',$s); if(!$d || $d->format('Y-m-d H:i:s')!==$s)fail('Invalid date.'); return $s; }
function admin(): void { global $user; if($user['role']!=='admin')fail('Administrator access required.',403); }
function activity(int $id, string $body, string $kind='note'): void { global $user; query('INSERT INTO activities (lead_id,user_id,kind,body) VALUES (?,?,?,?)',[$id,$user['id'],$kind,$body]); }
function lead(int $id): array { $row=query('SELECT * FROM leads WHERE id=?',[$id])->fetch(); if(!$row)fail('Lead not found.',404); return $row; }
function branding(): array {
 try { $row=query('SELECT company_name,logo FROM workspace_settings WHERE id=1')->fetch(); }
 catch(PDOException $e) { if($e->getCode()!=='42S02')throw $e; $row=false; }
 return $row?:['company_name'=>'DevKala','logo'=>''];
}
function leadData(array $data): array {
 global $db;
 $row=[];
 foreach(['name'=>200,'contact'=>150,'email'=>254,'phone'=>50,'address'=>500,'website'=>500,'requirements'=>10000,'notes'=>20000,'source'=>100] as $key=>$max)$row[$key]=textval($data,$key,$max);
 if(!$row['name'])fail('Lead name is required.');
 if($row['email'] && !filter_var($row['email'],FILTER_VALIDATE_EMAIL))fail('Enter a valid email address.');
 if($row['website'] && (!filter_var($row['website'],FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($row['website'],PHP_URL_SCHEME)??''),['http','https'])))fail('Website must be an http or https URL.');
 $row['status']=$data['status']??'New';
 if(!in_array($row['status'],['New','Contacted','Follow Up','Qualified','Converted','Lost'],true))fail('Invalid lead status.');
 $row['value']=$data['value']??0;
 if(!is_numeric($row['value']) || $row['value']<0 || $row['value']>999999999999)fail('Invalid lead value.');
 $row['owner_id']=!empty($data['owner_id'])?(int)$data['owner_id']:null;
 if($row['owner_id'] && !query('SELECT id FROM users WHERE id=? AND active=1',[$row['owner_id']])->fetch())fail('Choose an active owner.');
 $row['next_follow_up']=dateval($data['next_follow_up']??null);
 $values=$data['custom_values']??[];
 if(!is_array($values))fail('Invalid custom values.');
 $clean=[];
 foreach(query('SELECT * FROM custom_fields')->fetchAll() as $field){
  $v=trim((string)($values[$field['id']]??''));
  if($field['required'] && $v==='')fail($field['name'].' is required.');
  if(mb_strlen($v)>2000)fail('Custom value is too long.');
  if($v!=='' && $field['type']==='number' && !is_numeric($v))fail($field['name'].' must be a number.');
  if($v!=='' && $field['type']==='date')dateval($v.' 00:00:00');
  if($v!=='' && $field['type']==='select' && !in_array($v,json_decode($field['options']??'[]',true)))fail('Invalid option for '.$field['name']);
  $clean[$field['id']]=$v;
 }
 $row['custom_values']=json_encode((object)$clean);
 return $row;
}
try {
 $configPath=is_file(__DIR__.'/config.php')?__DIR__.'/config.php':dirname(__DIR__).'/config.php';
 if(!is_file($configPath))fail('Server configuration is pending.',503);
 $config=require $configPath;
 $db=new PDO('mysql:host='.$config['db_host'].';dbname='.$config['db_name'].';charset=utf8mb4',$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $db->exec("SET time_zone = '+05:30'");
 $action=$_GET['action']??'session'; $method=$_SERVER['REQUEST_METHOD'];
 $mutations=['setup','login','logout','save_lead','delete_lead','activity','save_task','delete_task','save_field','delete_field','save_user','password','import','save_branding'];
 if(in_array($action,$mutations,true) && $method!=='POST')fail('POST required.',405);
 if((int)($_SERVER['CONTENT_LENGTH']??0)>2000000)fail('Request exceeds 2 MB.',413);
 $data=json_decode(file_get_contents('php://input')?:'{}',true);
 if(!is_array($data))fail('Invalid JSON request.');
 $_SESSION['csrf']??=bin2hex(random_bytes(32));
 if($method==='POST' && !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail('Session expired. Refresh and try again.',403);
 // Schema installation is available only with the private one-time setup key.
 if($action==='setup'){
  if(!hash_equals($config['setup_key']??'',(string)($data['key']??'')) || empty($config['setup_key']))fail('Invalid setup key.',403);
  $db->exec(file_get_contents(__DIR__.'/schema.sql'));
  $lock=query("SELECT GET_LOCK('devkala_setup',10)")->fetchColumn();
  if(!$lock)fail('Setup is busy. Try again.',409);
  try {
   if(query('SELECT COUNT(*) FROM users')->fetchColumn()>0)fail('Setup is already complete.',409);
   $name=textval($data,'name',120); $email=strtolower(textval($data,'email',254)); $password=(string)($data['password']??'');
   if(!$name || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12 || strlen($password)>200)fail('Provide a name, valid email, and a password of 12–200 characters.');
   query('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)',[$name,$email,password_hash($password,PASSWORD_DEFAULT),'admin']);
  } finally { query("SELECT RELEASE_LOCK('devkala_setup')"); }
  respond(['ok'=>true]);
 }
 if($action==='session'){
  $user=null;
  if(isset($_SESSION['user_id']))$user=query('SELECT id,name,email,role FROM users WHERE id=? AND active=1',[$_SESSION['user_id']])->fetch()?:null;
  respond(['user'=>$user,'csrf'=>$_SESSION['csrf'],'branding'=>branding()]);
 }
 if($action==='login'){
  $email=strtolower(textval($data,'email',254));
  $fingerprint=hash('sha256',($_SERVER['REMOTE_ADDR']??'unknown'));
  query('DELETE FROM login_attempts WHERE last_attempt < DATE_SUB(NOW(),INTERVAL 1 DAY)');
  query('INSERT INTO login_attempts (fingerprint,attempts,last_attempt) VALUES (?,0,NOW()) ON DUPLICATE KEY UPDATE attempts=IF(last_attempt < DATE_SUB(NOW(),INTERVAL 15 MINUTE),0,attempts)',[$fingerprint]);
  if(query('SELECT attempts FROM login_attempts WHERE fingerprint=?',[$fingerprint])->fetchColumn()>=10)fail('Too many attempts. Please try again in 15 minutes.',429);
  query('UPDATE login_attempts SET attempts=attempts+1,last_attempt=NOW() WHERE fingerprint=?',[$fingerprint]);
  $u=query('SELECT * FROM users WHERE email=? AND active=1',[$email])->fetch();
  if(!$u || !password_verify((string)($data['password']??''),$u['password']))fail('Email or password is incorrect.',401);
  query('DELETE FROM login_attempts WHERE fingerprint=?',[$fingerprint]);
  session_regenerate_id(true); $_SESSION['user_id']=$u['id']; $_SESSION['csrf']=bin2hex(random_bytes(32)); $_SESSION['last_seen']=time();
  respond(['ok'=>true,'csrf'=>$_SESSION['csrf']]);
 }
 $user=isset($_SESSION['user_id'])?query('SELECT id,name,email,role FROM users WHERE id=? AND active=1',[$_SESSION['user_id']])->fetch():false;
 if(!$user || (isset($_SESSION['last_seen']) && time()-$_SESSION['last_seen']>28800)){unset($_SESSION['user_id']);fail('Please sign in.',401);}
 $_SESSION['last_seen']=time();
 if($action==='logout'){$_SESSION=[];session_destroy();respond(['ok'=>true]);}
 if($action==='data'){
  $leads=query('SELECT * FROM leads ORDER BY updated_at DESC,id DESC LIMIT 10000')->fetchAll();
  foreach($leads as &$l)$l['custom_values']=json_decode($l['custom_values']??'{}',true);unset($l);
  respond(['leads'=>$leads,'tasks'=>query('SELECT * FROM tasks ORDER BY done,due_at,id DESC')->fetchAll(),'users'=>query('SELECT id,name,email,role,active FROM users')->fetchAll(),'fields'=>query('SELECT * FROM custom_fields ORDER BY id')->fetchAll(),'branding'=>branding(),'total'=>(int)query('SELECT COUNT(*) FROM leads')->fetchColumn(),'user'=>$user]);
 }
 if($action==='detail'){ $id=(int)($_GET['id']??0); lead($id);respond(['activities'=>query('SELECT a.*,u.name AS author FROM activities a LEFT JOIN users u ON u.id=a.user_id WHERE lead_id=? ORDER BY a.id DESC LIMIT 500',[$id])->fetchAll()]); }
 if($action==='save_lead'){
  $id=(int)($data['id']??0); $row=leadData($data);
  $db->beginTransaction();
  if($id){
   $old=lead($id); $version=(int)($data['version']??0);
   $set=implode(',',array_map(fn($key)=>"`$key`=?",array_keys($row)));
   $q=query("UPDATE leads SET $set,version=version+1 WHERE id=? AND version=?",[...array_values($row),$id,$version]);
   if(!$q->rowCount()){ $db->rollBack();fail('This lead changed elsewhere. Refresh before saving.',409); }
   activity($id,$old['status']!==$row['status']?'Status changed to '.$row['status']:'Lead details updated.','update');
  } else {
   $cols=implode(',',array_keys($row)); $marks=implode(',',array_fill(0,count($row),'?'));
   query("INSERT INTO leads ($cols) VALUES ($marks)",array_values($row));$id=(int)$db->lastInsertId();activity($id,'Lead created.','created');
  }
  $db->commit();respond(['ok'=>true,'id'=>$id]);
 }
 if($action==='delete_lead'){admin();$id=(int)($data['id']??0);lead($id);query('DELETE FROM leads WHERE id=?',[$id]);respond(['ok'=>true]);}
 if($action==='activity'){
  $id=(int)($data['lead_id']??0);lead($id);$body=textval($data,'body',10000);$kind=$data['kind']??'note';
  if(!$body || !in_array($kind,['note','call','email','meeting']))fail('Enter an activity and a valid type.');
  $db->beginTransaction();activity($id,$body,$kind);
  query($kind==='call'?'UPDATE leads SET last_call=NOW(),updated_at=NOW(),version=version+1 WHERE id=?':'UPDATE leads SET updated_at=NOW(),version=version+1 WHERE id=?',[$id]);
  $db->commit();respond(['ok'=>true]);
 }
 if($action==='save_task'){
  $title=textval($data,'title',250);if(!$title)fail('Task title is required.');
  $id=(int)($data['id']??0);$lid=!empty($data['lead_id'])?(int)$data['lead_id']:null;if($lid)lead($lid);
  $owner=!empty($data['owner_id'])?(int)$data['owner_id']:(int)$user['id'];if(!query('SELECT id FROM users WHERE id=? AND active=1',[$owner])->fetch())fail('Invalid task owner.');
  $values=[$title,$lid,$owner,dateval($data['due_at']??null),!empty($data['done'])?1:0];
  if($id)query('UPDATE tasks SET title=?,lead_id=?,owner_id=?,due_at=?,done=? WHERE id=?',[...$values,$id]);else query('INSERT INTO tasks (title,lead_id,owner_id,due_at,done) VALUES (?,?,?,?,?)',$values);
  respond(['ok'=>true]);
 }
 if($action==='delete_task'){query('DELETE FROM tasks WHERE id=?',[(int)($data['id']??0)]);respond(['ok'=>true]);}
 if($action==='save_field'){
  admin();$name=textval($data,'name',100);$type=$data['type']??'text';if(!$name || !in_array($type,['text','textarea','number','date','select']))fail('Invalid field.');
  $options=array_values(array_filter(array_map('trim',explode(',',textval($data,'options',2000)))));if($type==='select' && !$options)fail('Add at least one option.');
  query('INSERT INTO custom_fields (name,type,options,required) VALUES (?,?,?,?)',[$name,$type,json_encode($options),!empty($data['required'])?1:0]);respond(['ok'=>true]);
 }
 if($action==='delete_field'){admin();query('DELETE FROM custom_fields WHERE id=?',[(int)($data['id']??0)]);respond(['ok'=>true]);}
 if($action==='save_user'){
  admin();$id=(int)($data['id']??0);$name=textval($data,'name',120);$email=strtolower(textval($data,'email',254));$role=$data['role']??'member';$active=!empty($data['active'])?1:0;
  if(!$name || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($role,['admin','member']))fail('Invalid user details.');
  if($id===$user['id'] && ($role!=='admin' || !$active))fail('You cannot remove your own administrator access.');
  $pw=(string)($data['password']??'');if((!$id || $pw!=='') && (strlen($pw)<12 || strlen($pw)>200))fail('Password must contain 12–200 characters.');
  if($id){query('UPDATE users SET name=?,email=?,role=?,active=? WHERE id=?',[$name,$email,$role,$active,$id]);if($pw!=='')query('UPDATE users SET password=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$id]);}
  else query('INSERT INTO users (name,email,password,role,active) VALUES (?,?,?,?,?)',[$name,$email,password_hash($pw,PASSWORD_DEFAULT),$role,$active]);
  respond(['ok'=>true]);
 }
 if($action==='save_branding'){
  admin();$name=textval($data,'company_name',120);if($name==='')fail('Company name is required.');
  $logo=textval($data,'logo',700000);
  if($logo!==''){
   if(!preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#D',$logo,$parts))fail('Choose a PNG, JPG or WebP logo.');
   $bytes=base64_decode($parts[2],true);
   if($bytes===false || strlen($bytes)>512000)fail('Logo must be at most 500 KB.');
   $info=@getimagesizefromstring($bytes);
   if(!$info || $info['mime']!=='image/'.$parts[1] || $info[0]>2048 || $info[1]>2048)fail('Choose a valid image no larger than 2048 × 2048 pixels.');
  }
  query('CREATE TABLE IF NOT EXISTS workspace_settings (id TINYINT UNSIGNED PRIMARY KEY,company_name VARCHAR(120) NOT NULL,logo MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
  query('INSERT INTO workspace_settings (id,company_name,logo) VALUES (1,?,?) ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),logo=VALUES(logo)',[$name,$logo]);
  respond(['ok'=>true,'branding'=>branding()]);
 }
 if($action==='password'){
  $pw=(string)($data['password']??'');if(strlen($pw)<12 || strlen($pw)>200)fail('Password must contain 12–200 characters.');
  $hash=query('SELECT password FROM users WHERE id=?',[$user['id']])->fetchColumn();if(!password_verify((string)($data['current']??''),$hash))fail('Current password is incorrect.');
  query('UPDATE users SET password=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$user['id']]);session_regenerate_id(true);respond(['ok'=>true]);
 }
 if($action==='import'){
  $rows=$data['rows']??[];if(!is_array($rows) || count($rows)<1 || count($rows)>1000)fail('Import 1–1,000 rows at a time.');
  $prepared=[];foreach($rows as $r){if(!is_array($r))fail('Invalid import row.');$prepared[]=leadData($r);}
  $db->beginTransaction();
  foreach($prepared as $row){$cols=implode(',',array_keys($row));$marks=implode(',',array_fill(0,count($row),'?'));query("INSERT INTO leads ($cols) VALUES ($marks)",array_values($row));activity((int)$db->lastInsertId(),'Lead imported from CSV.','created');}
  $db->commit();respond(['ok'=>true,'count'=>count($rows)]);
 }
 fail('Unknown action.',404);
} catch(PDOException $e) {
 if(isset($db) && $db->inTransaction())$db->rollBack();
 error_log('DevKala database error: '.$e->getCode());
 if($e->getCode()==='23000')fail('That record already exists or references an unavailable record.',409);
 fail('Database service is unavailable. Please try again.',503);
} catch(Throwable $e) {
 if(isset($db) && $db->inTransaction())$db->rollBack();
 error_log('DevKala application error: '.$e->getMessage());fail('The request could not be completed.',500);
}
