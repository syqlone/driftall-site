<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Strict','path'=>'/']);
session_start();
function reply($data, int $status=200): void { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE); exit; }
try {
 $action=$_GET['action']??'';
 $body=[];
 if ($_SERVER['REQUEST_METHOD']==='POST') {
  if ((int)($_SERVER['CONTENT_LENGTH']??0)>8192) reply(['error'=>'Message trop long.'],413);
  if (stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) reply(['error'=>'Format invalide.'],415);
  $body=json_decode(file_get_contents('php://input'),true)??[];
 }
 if ($action==='join' && $_SERVER['REQUEST_METHOD']==='POST') {
  $now=time(); if ($now<($_SESSION['join_after']??0)) reply(['error'=>'Réessaie dans quelques secondes.'],429);
  $_SESSION['join_after']=$now+2;
  if (strtolower(trim((string)($body['code']??'')))!=='district 12') reply(['error'=>'Access denied.'],403);
  session_regenerate_id(true); $_SESSION['chat']=true;
  $_SESSION['csrf']=bin2hex(random_bytes(24));
  reply(['token'=>$_SESSION['csrf']]);
 }
 if (empty($_SESSION['chat'])) reply(['error'=>'Rouvre le salon avec district 12.'],401);
 if (!in_array($action,['read','send'],true)) reply(['error'=>'Action inconnue.'],400);
 if ($action==='send') {
  if ($_SERVER['REQUEST_METHOD']!=='POST' || !hash_equals($_SESSION['csrf'],(string)($body['token']??''))) reply(['error'=>'Session invalide.'],403);
  if (microtime(true)-($_SESSION['last_send']??0)<2) reply(['error'=>'Attends deux secondes entre les messages.'],429);
 }
 // Store messages outside the publicly served directory and outside the Git checkout.
 $root=realpath($_SERVER['DOCUMENT_ROOT']??__DIR__)?:__DIR__;
 $dir=dirname($root).'/.dta-district12-'.substr(hash('sha256',$root),0,12);
 if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('storage');
 $fp=fopen($dir.'/messages.json','c+'); if (!$fp || !flock($fp,LOCK_EX)) throw new RuntimeException('storage');
 $raw=stream_get_contents($fp);$messages=$raw===''?[]:json_decode($raw,true);
 if (!is_array($messages)) throw new RuntimeException('storage');
 if ($action==='send') {
  $name=trim((string)($body['name']??''));$text=trim((string)($body['text']??''));
  if ($name==='' || strlen($name)>96 || preg_match('/[\x00-\x1F\x7F]/u',$name) || $text==='' || strlen($text)>4000) {flock($fp,LOCK_UN);fclose($fp);reply(['error'=>'Pseudo ou message invalide.'],400);}
  $messages[]=['id'=>count($messages)+1,'name'=>$name,'text'=>$text,'time'=>gmdate('c')];
  $encoded=json_encode($messages,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  rewind($fp);if(fwrite($fp,$encoded)===false) throw new RuntimeException('storage');ftruncate($fp,strlen($encoded));fflush($fp);
  $_SESSION['last_send']=microtime(true);
 }
 $after=max(0,(int)($_GET['after']??0));
 $result=array_values(array_filter($messages,fn($m)=>$m['id']>$after));
 $result=array_slice($result,-200);
 flock($fp,LOCK_UN);fclose($fp);reply(['messages'=>$result]);
} catch(Throwable $e) { reply(['error'=>'Le stockage du chat est indisponible sur cet hébergement.'],503); }
