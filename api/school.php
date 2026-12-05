<?php
declare(strict_types=1);
require_once __DIR__.'/access.php';
require_once __DIR__.'/planning.php';
require_once __DIR__.'/report_queries.php';
require_once __DIR__.'/online_enrollment.php';
startLocalSession();
header('Cache-Control: no-store');
try {
    $db=db();$method=$_SERVER['REQUEST_METHOD'];$resource=$_GET['resource']??'';$id=$_GET['id']??'';
    if($resource==='session'){
        if($method==='GET'){$u=currentActor($db);jsonResponse(['user'=>$u?safeUser($db,$u):null,'csrf'=>$u?($_SESSION['csrf']??''):'','institution'=>publicSchoolIdentity($db)]);}
        if($method==='POST')jsonResponse(sessionAction($db,requestJson()));
        fail('Método no permitido.',405);
    }
    // Release PHP's session lock before database work; duplicate sends can run concurrently.
    session_write_close();
    $v=$method==='GET'?$_GET:requestJson();
    if($resource==='exports'&&$method==='GET'){requireRole($db,array_keys(ROLE_PERMISSIONS));require_once __DIR__.'/export_files.php';sendSchoolReport($db,$_GET);}
    authorizeSchoolRequest($db,$resource,$method,$id,$v);
    assertSchoolYearWritable($db,$method,$resource,$id,$v);
    if($method==='GET'){
        switch($resource){
            case 'accounts': jsonResponse(accountList($db,$_GET));
            case 'audit': jsonResponse(auditList($db,$_GET));
            case 'year-plan': jsonResponse(yearPlan($db,required($_GET,'year_id',64)));
            case 'vacancies': jsonResponse(annualVacancies($db,required($_GET,'year_id',64)));
            case 'attendance-summary': jsonResponse(attendanceSummary($db,$_GET));
            case 'students': jsonResponse($id?studentDetail($db,$id,$_GET['year']??''):listStudents($db,$_GET));
            case 'rooms': jsonResponse(roomList($db,$_GET));
            case 'shifts': jsonResponse(rows($db,'SELECT t.*,(SELECT COUNT(*) FROM section_shifts s WHERE s.shift_id=t.id) references_count FROM school_shifts t WHERE year_id=? ORDER BY start_time,name',[required($_GET,'year_id',64)]));
            case 'section-catalogs': jsonResponse(['rooms'=>rows($db,'SELECT sr.*,r.name,r.code,r.status FROM section_rooms sr JOIN rooms r ON r.id=sr.room_id'),'shifts'=>rows($db,'SELECT s.*,t.name,t.status,t.start_time,t.end_time FROM section_shifts s JOIN school_shifts t ON t.id=s.shift_id WHERE s.year_id=?',[required($_GET,'year_id',64)])]);
            case 'special-dates': jsonResponse(rows($db,'SELECT * FROM special_dates WHERE year_id=? ORDER BY date',[required($_GET,'year_id',64)]));
            case 'schedule-catalogs': jsonResponse(scheduleCatalogs($db));
            case 'schedule':
                $w=['b.year_id=?',scopeSql($db,'b.year_id','b.section_id')];$a=[required($_GET,'year_id',64)];foreach(['staff_id','section_id'] as $key)if(!empty($_GET[$key])){$w[]="b.$key=?";$a[]=$_GET[$key];}
                if(!empty($_GET['grade_id'])){$w[]='s.grade_id=?';$a[]=$_GET['grade_id'];}
                if(!empty($_GET['shift_id'])){$w[]='EXISTS(SELECT 1 FROM section_shifts sh WHERE sh.year_id=b.year_id AND sh.section_id=b.section_id AND sh.shift_id=?)';$a[]=$_GET['shift_id'];}
                jsonResponse(rows($db,"SELECT b.*,CONCAT(t.last_name,' ',t.first_name) staff_name,s.grade_id,g.grade_name,s.section_name FROM schedule_blocks b JOIN staff t ON t.id=b.staff_id JOIN sections s ON s.id=b.section_id JOIN grades g ON g.id=s.grade_id WHERE ".implode(' AND ',$w).' ORDER BY weekday,start_time,b.id',$a));
            case 'payroll-inbox':
                if($id){if(!one($db,'SELECT payroll_id FROM payroll_deliveries WHERE payroll_id=?',[$id]))fail('Nómina recibida no encontrada.',404);jsonResponse(payrollDetail($db,$id));}
                $w=[scopeSql($db,'p.year_id','p.section_id')];$a=[];if(!empty($_GET['year_id'])){$w[]='p.year_id=?';$a[]=$_GET['year_id'];}
                jsonResponse(page($db,'FROM payroll_deliveries d JOIN payrolls p ON p.id=d.payroll_id JOIN local_users u ON u.id=d.sent_by JOIN school_years y ON y.id=p.year_id JOIN grades g ON g.id=p.grade_id JOIN sections s ON s.id=p.section_id WHERE '.implode(' AND ',$w),'p.*,d.sent_at,u.display_name sender_name,y.year_number,g.grade_name,s.section_name',$a,'d.sent_at DESC,p.id',$_GET));
            case 'enrollments': jsonResponse(listEnrollments($db,$_GET));
            case 'payments': jsonResponse(empty($_GET['enrollment_id'])?paymentList($db,$_GET):paymentDetailForEnrollment($db,(string)$_GET['enrollment_id']));
            case 'payment-settings': jsonResponse(\IE22627\Http\PagosController::configuracion($db,required($_GET,'year_id',64)));
            case 'enrollment-online': jsonResponse(\IE22627\Http\MatriculaEnLineaController::consultar($db,required($_GET,'enrollment_id',64)));
            case 'schedule-links': jsonResponse(scheduleLinkReport($db,required($_GET,'year_id',64)));
            case 'portal': $portal=\IE22627\Http\MatriculaEnLineaController::portal($db);jsonResponse([...$portal,'context'=>enrollmentPortalContext($db,$portal)]);
            case 'continuity': jsonResponse(continuityCandidates($db,$_GET));
            case 'attendance': jsonResponse(attendanceSheet($db,$_GET));
            case 'summary':
                $selectedYear=$_GET['year_id']??'';
                $enrollmentWhere="e.status='Activo' AND ".scopeSql($db,'e.year_id','e.section_id');
                $payrollWhere=scopeSql($db,'payrolls.year_id','payrolls.section_id');
                $enrollmentArgs=[];$payrollArgs=[];
                if($selectedYear!==''){$enrollmentWhere='e.year_id=? AND '.$enrollmentWhere;$enrollmentArgs[]=$selectedYear;$payrollWhere='payrolls.year_id=? AND '.$payrollWhere;$payrollArgs[]=$selectedYear;}
                else $enrollmentWhere.=" AND EXISTS(SELECT 1 FROM school_years y WHERE y.id=e.year_id AND y.status_name='Activo')";
                jsonResponse(['students'=>(int)one($db,'SELECT COUNT(*) n FROM students WHERE '.studentScopeSql($db,'students.id'))['n'],'enrollments'=>(int)one($db,"SELECT COUNT(*) n FROM enrollments e WHERE {$enrollmentWhere}",$enrollmentArgs)['n'],'payrolls'=>(int)one($db,"SELECT COUNT(*) n FROM payrolls WHERE {$payrollWhere}",$payrollArgs)['n']]);
            case 'catalogs': jsonResponse(schoolCatalogs($db));
            case 'capacity':
                $s=transaction($db,function()use($db){lockYear($db,required($_GET,'year_id',64));return sectionCapacity($db,required($_GET,'year_id',64),required($_GET,'section_id',64));});jsonResponse(['capacity'=>(int)$s['capacity'],'available'=>$s['available']]);
            case 'institutions':
                $w=['1=1'];$a=[];if(!empty($_GET['search'])){$w[]='(code LIKE ? OR name LIKE ?)';$a[]='%'.$_GET['search'].'%';$a[]='%'.$_GET['search'].'%';}if(!empty($_GET['department'])){$w[]='department=?';$a[]=$_GET['department'];}jsonResponse(page($db,'FROM external_institutions WHERE '.implode(' AND ',$w),'*',$a,'name',$_GET));
            case 'transfers':
                if($id){$t=one($db,"SELECT t.*,CONCAT(s.last_name,' ',s.first_name) student_name,i.name institution_name FROM transfers t JOIN students s ON s.id=t.student_id JOIN external_institutions i ON i.id=t.institution_id WHERE t.id=?",[$id]);if(!$t)fail('Traslado no encontrado.',404);$t['documents']=array_column(rows($db,'SELECT document_type FROM transfer_documents WHERE transfer_id=?',[$id]),'document_type');jsonResponse($t);}
                $w=[studentScopeSql($db,'t.student_id'),'(t.enrollment_id IS NULL OR EXISTS(SELECT 1 FROM enrollments te WHERE te.id=t.enrollment_id AND '.scopeSql($db,'te.year_id','te.section_id').'))'];$a=[];if(!empty($_GET['year_id'])){$w[]='(t.enrollment_id IS NULL OR EXISTS(SELECT 1 FROM enrollments ty WHERE ty.id=t.enrollment_id AND ty.year_id=?))';$a[]=$_GET['year_id'];}foreach(['type','status'] as $k)if(!empty($_GET[$k])){$w[]="t.{$k}=?";$a[]=$_GET[$k];}if(!empty($_GET['search'])){$w[]="CONCAT(s.last_name,' ',s.first_name) LIKE ?";$a[]='%'.$_GET['search'].'%';}
                jsonResponse(page($db,"FROM transfers t JOIN students s ON s.id=t.student_id JOIN external_institutions i ON i.id=t.institution_id WHERE ".implode(' AND ',$w),"t.*,CONCAT(s.last_name,' ',s.first_name) student_name,i.name institution_name",$a,'t.created_at DESC,t.id',$_GET));
            case 'section-changes':
                $w=[scopeSql($db,'e.year_id','c.previous_section_id'),scopeSql($db,'e.year_id','c.new_section_id')];$a=[];if(!empty($_GET['year_id'])){$w[]='e.year_id=?';$a[]=$_GET['year_id'];}
                jsonResponse(page($db,'FROM section_changes c JOIN enrollments e ON e.id=c.enrollment_id JOIN students s ON s.id=e.student_id JOIN sections a ON a.id=c.previous_section_id JOIN sections b ON b.id=c.new_section_id WHERE '.implode(' AND ',$w),"c.*,CONCAT(s.last_name,' ',s.first_name) student_name,a.section_name previous_section,b.section_name new_section",$a,'c.created_at DESC,c.id',$_GET));
            case 'payrolls':
                if($id)jsonResponse(payrollDetail($db,$id));$w=[scopeSql($db,'p.year_id','p.section_id')];$a=[];foreach(['year'=>'year_id','grade'=>'grade_id','section'=>'section_id','type'=>'type'] as $k=>$col)if(!empty($_GET[$k])){$w[]="p.{$col}=?";$a[]=$_GET[$k];}
                jsonResponse(page($db,'FROM payrolls p JOIN sections s ON s.id=p.section_id JOIN grades g ON g.id=p.grade_id WHERE '.implode(' AND ',$w),'p.*,s.section_name,g.grade_name',$a,'p.created_at DESC,p.version DESC',$_GET));
        }
    }
    if($method==='POST'||$method==='PATCH'){
        auditEvent($db,$resource.'.intento',$id ?: (is_string($v['enrollment_id']??null)?$v['enrollment_id']:''));
        if(in_array($method,['POST','PATCH'],true))switch($resource){
            case 'accounts': jsonResponse(saveAccount($db,$v,$id));
            case 'year-plan': jsonResponse(saveYearPlan($db,$v));
            case 'vacancies': jsonResponse(saveAnnualVacancies($db,$v));
            case 'rooms': jsonResponse(saveRoom($db,$v,$id));
            case 'shifts': jsonResponse(saveShift($db,$v,$id));
            case 'special-dates': jsonResponse(saveSpecialDate($db,$v,$id));
            case 'section-catalogs': jsonResponse(saveSectionCatalogs($db,$v));
            case 'schedule': jsonResponse(saveSchedule($db,$v,$id));
            case 'payroll-send': jsonResponse(sendPayroll($db,$v));
        }
        if($resource==='students'&&($method==='POST'||$id))jsonResponse(saveStudent($db,$v,$method==='PATCH'?$id:null),$method==='POST'?201:200);
        if($method==='POST')switch($resource){
            case 'enrollments': jsonResponse(\IE22627\Http\MatriculasController::crear($db,$v),201);
            case 'continuity': jsonResponse(continuity($db,$v),201);
            case 'section-changes': jsonResponse(changeSection($db,$v),201);
            case 'transfers': jsonResponse(createTransfer($db,$v),201);
            case 'payrolls': jsonResponse(createPayroll($db,$v),201);
            case 'attendance': jsonResponse(saveAttendance($db,$v));
            case 'attendance-close': jsonResponse(saveAttendance($db,$v,true));
            case 'payments': jsonResponse(\IE22627\Http\PagosController::registrar($db,$v));
            case 'payment-confirm': jsonResponse(\IE22627\Http\PagosController::confirmar($db,$v,currentActor($db)['id']));
            case 'payment-settings': jsonResponse(\IE22627\Http\PagosController::configurar($db,$v,currentActor($db)['id']));
            case 'enrollment-shift': jsonResponse(\IE22627\Http\MatriculaEnLineaController::elegirTurno($db,$v));
            case 'course-registrations': jsonResponse(\IE22627\Http\MatriculaEnLineaController::inscribir($db,$v));
            case 'portal-payment': jsonResponse(\IE22627\Http\MatriculaEnLineaController::portalPago($db,$v));
            case 'portal-shift': jsonResponse(\IE22627\Http\MatriculaEnLineaController::portalTurno($db,$v));
            case 'portal-courses': jsonResponse(\IE22627\Http\MatriculaEnLineaController::portalCursos($db,$v));
            case 'academic-status':
                $kind=choice(required($v,'kind'),['grade','section']);$table=$kind==='grade'?'grade_settings':'section_settings';$col=$kind.'_id';
                $status=choice(required($v,'status'),['Activo','Inactivo','Cerrado']);
                transaction($db,function()use($db,$v,$table,$col,$status){rows($db,'SELECT id FROM school_years ORDER BY id FOR UPDATE');run($db,"INSERT INTO {$table}({$col},status_name) VALUES(?,?) ON DUPLICATE KEY UPDATE status_name=VALUES(status_name)",[required($v,'id',64),$status]);});jsonResponse(['ok'=>true]);
            case 'non-teaching-days':
                $old=one($db,'SELECT id FROM special_dates WHERE year_id=? AND date=?',[required($v,'year_id',64),dateValue(required($v,'date'))]);
                saveSpecialDate($db,[...$v,'description'=>required($v,'reason'),'type'=>'Día no lectivo','teaching'=>false,'status'=>'Activo'],$old['id']??'');jsonResponse(['ok'=>true],201);
        }
    }
    fail('Recurso o método no encontrado.',404);
}catch(DomainError $e){if(isset($db))auditRejectedPayment($db,$resource??'', $v??[], $e->status);jsonResponse(['error'=>$e->getMessage()],$e->status);}
catch(PDOException $e){if(isset($db))auditRejectedPayment($db,$resource??'', $v??[], 409);error_log($e->__toString());$code=$e->errorInfo[1]??0;if($code===1062)jsonResponse(['error'=>'Documento, código o registro duplicado. Revise los datos.'],409);if(in_array($code,[1451,1452],true))jsonResponse(['error'=>'La operación afecta referencias existentes o utiliza una referencia no válida.'],409);if(in_array($code,[1213,1205],true))jsonResponse(['error'=>'Otra operación está en curso. Intente nuevamente.'],409);jsonResponse(['error'=>'No se pudo completar la operación. Verifique la instalación del esquema.'],500);}
catch(Throwable $e){error_log($e->__toString());jsonResponse(['error'=>'No se pudo procesar la solicitud. Revise los campos enviados.'],400);}
