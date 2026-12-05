<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('IE22627_ENV')!=='test'||!preg_match('/^ie22627_test_/',getenv('IE22627_DB_NAME')?:''))exit(2);
require_once __DIR__.'/../api/access.php';
require_once __DIR__.'/../api/online_enrollment.php';
$v=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$db=db();$actor=one($db,"SELECT id,auth_version FROM local_users WHERE username='admin.test'");
$_SESSION=['user_id'=>$actor['id'],'auth_version'=>$actor['auth_version'],'csrf'=>'worker-token'];$_SERVER['HTTP_X_CSRF_TOKEN']='worker-token';
while(microtime(true)<$v['start_at'])usleep(1000);
try{
 authorizeSchoolRequest($db,$v['resource'],'POST','',$v['body']);
 $result=match($v['resource']){
 'payment-confirm'=>\IE22627\Http\PagosController::confirmar($db,$v['body'],$actor['id']),
 'payments'=>\IE22627\Http\PagosController::registrar($db,$v['body']),
 'enrollment-shift'=>\IE22627\Http\MatriculaEnLineaController::elegirTurno($db,$v['body']),
 'course-registrations'=>\IE22627\Http\MatriculaEnLineaController::inscribir($db,$v['body']),
 };
 echo json_encode(['ok'=>true,'connection'=>(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn(),'result'=>$result]);
}catch(Throwable $e){$status=$e instanceof DomainError?$e->status:409;auditRejectedPayment($db,$v['resource'],$v['body'],$status);echo json_encode(['ok'=>false,'status'=>$status,'error'=>$e->getMessage(),'connection'=>(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn()]);}
