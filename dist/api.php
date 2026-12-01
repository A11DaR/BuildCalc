<?php
declare(strict_types=1);
// BuildCalc account API. Deploy with PHP 8.1+, PDO MySQL and HTTPS outside localhost.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Strict','path'=>'/']);
session_start();
function out(array $data,int $status=200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); exit; }
function fail(string $msg,int $status=400): never {out(['error'=>$msg],$status);}
function token(): string {return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));}
function idval($v): string {if(!is_string($v)||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$v))fail('Некорректный ID');return $v;}
function nameval($v): string {if(!is_string($v)||!preg_match('/^.{1,70}$/usD',trim($v)))fail('Название: от 1 до 70 символов');return trim($v);}
function num($v,float $min,float $max,bool $integer=false): float {if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<$min||$v>$max||($integer&&floor($v)!=(float)$v))fail('Некорректное число');return (float)$v;}
function validate_item($i): array {
 if(!is_array($i))fail('Некорректная позиция');
 $type=$i['type']??'';
 $rules=[
 'paint'=>['length','width','height','openings','coats','coverage','pack','price','reserve'],
 'tile'=>['length','width','openings','tileL','tileW','pack','price','reserve'],
 'brick'=>['length','height','openings','brickL','brickH','joint','layers','price','reserve']];
 if(!isset($rules[$type])||!is_array($i['params']??null))fail('Неизвестный материал');
 $p=[];
 foreach($rules[$type] as $k){
   $min=in_array($k,['openings','joint','price','reserve'],true)?0:0.000001;
   $max=$k==='reserve'?50:($k==='price'?1e12:1e6);
   $int=in_array($k,['coats','layers'],true)||($k==='pack'&&$type==='tile');
   $p[$k]=num($i['params'][$k]??null,$min,$max,$int);
 }
 if($type==='brick'&&!in_array($p['layers'],[1.0,2.0],true))fail('Некорректная толщина');
 $area=match($type){'paint'=>2*($p['length']+$p['width'])*$p['height'],'tile'=>$p['length']*$p['width'],'brick'=>$p['length']*$p['height']};
 if($p['openings'] >= $area)fail('Проверьте площадь проёмов');
 $mode=$i['mode']??null;$prices=null;
 if($mode!==null){
   if($type!=='paint'||!in_array($mode,['cheapest','leastSurplus'],true)||!is_array($i['packPrices']??null)||count($i['packPrices'])!==4)fail('Некорректный подбор упаковок');
   $prices=array_map(fn($v)=>num($v,0.01,1e12),array_values($i['packPrices']));
 }
 return [idval($i['id']??null),$type,nameval($i['label']??null),json_encode($p,JSON_THROW_ON_ERROR),$mode,$prices===null?null:json_encode($prices,JSON_THROW_ON_ERROR)];
}
try {
 $method=$_SERVER['REQUEST_METHOD']??'GET';
 $action=$_GET['action']??'status';
 if($method==='GET'&&$action==='status')out(['user'=>$_SESSION['username']??null,'csrf'=>token()]);
 if($method!=='POST'&& !($method==='GET'&&$action==='projects'))fail('Метод не поддерживается',405);
 $data=[];
 if($method==='POST'){
  if(!hash_equals(token(),$_SERVER['HTTP_X_CSRF_TOKEN']??''))fail('Обновите страницу и повторите',403);
  $raw=file_get_contents('php://input',false,null,0,1000001);if(strlen($raw)>1000000)fail('Запрос слишком большой',413);
  $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);if(!is_array($data))fail('Некорректный запрос');
 }
 if($action==='logout'&&$method==='POST'){$_SESSION=[];session_regenerate_id(true);out(['user'=>null,'csrf'=>token()]);}
 $db=new PDO(getenv('BUILDCALC_DSN')?:'mysql:host=127.0.0.1;dbname=buildcalc_accounts;charset=utf8mb4',getenv('BUILDCALC_DB_USER')?:'root',getenv('BUILDCALC_DB_PASSWORD')?:'',[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 if(in_array($action,['register','login'],true)&&$method==='POST'){
  if(($_SESSION['auth_attempts']??0)>=10&&time()-($_SESSION['auth_window']??0)<60)fail('Повторите через минуту',429);
  if(time()-($_SESSION['auth_window']??0)>=60){$_SESSION['auth_attempts']=0;$_SESSION['auth_window']=time();}
  $_SESSION['auth_attempts']=($_SESSION['auth_attempts']??0)+1;
  $u=$data['username']??'';$p=$data['password']??'';
  if(!is_string($u)||!preg_match('/^[A-Za-z0-9_]{3,32}$/D',$u)||!is_string($p)||strlen($p)<8||strlen($p)>72||str_contains($p,"\0"))fail('Логин: 3–32 латинских символа, цифры или _. Пароль: 8–72 байта.');
  if($action==='register'){
   try{$q=$db->prepare('INSERT INTO user_account(username,password_hash) VALUES(?,?)');$q->execute([$u,password_hash($p,PASSWORD_DEFAULT)]);}catch(PDOException $e){if($e->getCode()==='23000')fail('Логин уже занят',409);throw $e;}
   $id=(int)$db->lastInsertId();
  } else {
   $q=$db->prepare('SELECT user_id,username,password_hash FROM user_account WHERE username=?');$q->execute([$u]);$row=$q->fetch();
   if(!$row||!password_verify($p,$row['password_hash']))fail('Неверный логин или пароль',401);
   $id=(int)$row['user_id'];$u=$row['username'];
  }
  session_regenerate_id(true);$_SESSION=['user_id'=>$id,'username'=>$u];out(['user'=>$u,'csrf'=>token()]);
 }
 $uid=$_SESSION['user_id']??null;if(!$uid)fail('Войдите в аккаунт',401);
 if($method==='GET'&&$action==='projects'){
  $q=$db->prepare('SELECT project_id,client_id,project_name,budget_kzt,updated_at FROM project WHERE user_id=? ORDER BY updated_at DESC, project_id DESC');$q->execute([$uid]);
  $projects=[];$items=$db->prepare('SELECT client_id,material_type,label,inputs_json,pack_mode,pack_prices_json FROM estimate_item WHERE project_id=? ORDER BY position_no');
  foreach($q->fetchAll() as $p){$items->execute([$p['project_id']]);$list=[];
   foreach($items->fetchAll() as $i)$list[]=['id'=>$i['client_id'],'type'=>$i['material_type'],'label'=>$i['label'],'params'=>json_decode($i['inputs_json'],true,32,JSON_THROW_ON_ERROR),'mode'=>$i['pack_mode'],'packPrices'=>$i['pack_prices_json']===null?null:json_decode($i['pack_prices_json'],true,32,JSON_THROW_ON_ERROR)];
   $projects[]=['id'=>$p['client_id'],'name'=>$p['project_name'],'budget'=>(float)$p['budget_kzt'],'date'=>str_replace(' ','T',$p['updated_at']),'items'=>$list];
  }out(['projects'=>$projects]);
 }
 if($method==='POST'&&$action==='save'){
  $p=$data['project']??null;if(!is_array($p))fail('Некорректная смета');
  $cid=idval($p['id']??null);$name=nameval($p['name']??null);$budget=num($p['budget']??null,0,1e12);
  $items=$p['items']??null;if(!is_array($items)||count($items)<1||count($items)>100)fail('Смета: от 1 до 100 позиций');
  $valid=[];foreach($items as $i)$valid[]=validate_item($i);
  if(count(array_unique(array_column($valid,0)))!==count($valid))fail('Повтор ID позиции');
  $db->beginTransaction();
  $q=$db->prepare('SELECT user_id FROM user_account WHERE user_id=? FOR UPDATE');$q->execute([$uid]);if(!$q->fetch())fail('Аккаунт не найден',401);
  $q=$db->prepare('SELECT COUNT(*) FROM project WHERE user_id=?');$q->execute([$uid]);$count=(int)$q->fetchColumn();
  $q=$db->prepare('SELECT project_id FROM project WHERE user_id=? AND client_id=?');$q->execute([$uid,$cid]);$pid=$q->fetchColumn();
  if(!$pid&&$count>=100){$db->rollBack();fail('Лимит: 100 проектов',409);}
  $q=$db->prepare('INSERT INTO project(user_id,client_id,project_name,budget_kzt) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE project_name=VALUES(project_name),budget_kzt=VALUES(budget_kzt),updated_at=CURRENT_TIMESTAMP');$q->execute([$uid,$cid,$name,$budget]);
  $q=$db->prepare('SELECT project_id FROM project WHERE user_id=? AND client_id=?');$q->execute([$uid,$cid]);$pid=$q->fetchColumn();
  $q=$db->prepare('DELETE FROM estimate_item WHERE project_id=?');$q->execute([$pid]);
  $q=$db->prepare('INSERT INTO estimate_item(project_id,position_no,client_id,material_type,label,inputs_json,pack_mode,pack_prices_json) VALUES(?,?,?,?,?,?,?,?)');
  foreach($valid as $n=>$i)$q->execute([$pid,$n,...$i]);
  $db->commit();out(['ok'=>true]);
 }
 if($method==='POST'&&$action==='delete'){
  $q=$db->prepare('DELETE FROM project WHERE user_id=? AND client_id=?');$q->execute([$uid,idval($data['id']??null)]);out(['ok'=>true]);
 }
 fail('Действие не найдено',404);
} catch(JsonException $e){fail('Некорректный JSON');} catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log('BuildCalc API: '.$e->getMessage());fail('Сервер недоступен. Проверьте настройку базы данных.',500);}
