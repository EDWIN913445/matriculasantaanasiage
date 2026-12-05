<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../api/enrollments.php';
try {
    $result=transaction(db(),function()use($argv){
        $v=json_decode($argv[1],true,512,JSON_THROW_ON_ERROR);
        lockYear(db(),$v['year_id']);
        usleep(200000); // Hold the shared year lock while the second connection competes.
        return createEnrollment(db(),$v);
    });
    echo json_encode(['ok'=>true,'id'=>$result['id']]);
}catch(DomainError $e){echo json_encode(['ok'=>false,'status'=>$e->status,'error'=>$e->getMessage()]);}
