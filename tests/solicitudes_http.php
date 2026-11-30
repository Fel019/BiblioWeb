<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$db=new PDO('mysql:host=127.0.0.1;port=33318;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$name='qa_web_'.bin2hex(random_bytes(5)); $db->exec('CREATE DATABASE '.$name); $db->exec('USE '.$name);
$tmp=sys_get_temp_dir().'/'.$name; mkdir($tmp); $process=null; $checks=0;
function checkWeb($condition,$message) { global $checks; if (!$condition) throw new RuntimeException($message); $checks++; }
function clientWeb() { $h=curl_init(); curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10]); return $h; }
function reqWeb($h,$path,$data=null) {
    curl_setopt_array($h,[CURLOPT_URL=>'http://127.0.0.1:8098/'.$path,CURLOPT_POST=>$data!==null]);
    if ($data!==null) curl_setopt($h,CURLOPT_POSTFIELDS,http_build_query($data));
    $body=curl_exec($h); return [(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE),(string)$body];
}
function tokenWeb($body) { preg_match('/name="csrf" value="([a-f0-9]+)"/',$body,$m); return $m[1]??''; }
try {
    foreach (['001_estructura_inicial.sql','002_solicitudes_notificaciones.sql','003_acceso_publico.sql'] as $f) $db->exec(file_get_contents(__DIR__.'/../database/migrations/'.$f));
    $q=$db->prepare('INSERT INTO usuarios (nombre,correo,password,rol) VALUES (?,?,?,?)');
    foreach (['administrador','alumno','profesor'] as $r) $q->execute([$r,$r.'@example.invalid',md5('local-fixture'),$r]);
    $db->exec("INSERT INTO libros (titulo,autor,categoria,cantidad_total,disponible) VALUES ('<script>alert(1)</script>','Autor','General',3,3)");
    $env=getenv(); $env['APP_ENV']='development'; $env['DB_HOST']='127.0.0.1;port=33318'; $env['DB_NAME']=$name; $env['DB_USER']='root'; $env['DB_PASSWORD']=''; $env['MAIL_ENABLED']='0';
    // No correr con una configuración local que pudiera sobrescribir el entorno aislado.
    if (is_file(__DIR__.'/../.biblio-env.php')) throw new RuntimeException('Apartar la configuración local antes de probar; no se conectó a ella.');
    $process=proc_open([PHP_BINARY,'-d','session.save_path='.$tmp,'-S','127.0.0.1:8098','-t',dirname(__DIR__)],[0=>['pipe','r'],1=>['file',$tmp.'/server.log','a'],2=>['file',$tmp.'/server.log','a']],$pipes,null,$env);
    if (!is_resource($process)) throw new RuntimeException('No se pudo iniciar servidor temporal.');
    $anon=clientWeb();
    for ($i=0;$i<30;$i++) { [$status]=reqWeb($anon,'login.php'); if ($status===200) break; usleep(100000); }
    checkWeb(reqWeb($anon,'solicitudes.php')[0]===302,'Anónimo debe iniciar sesión');
    $student=clientWeb(); $admin=clientWeb(); $other=clientWeb();
    foreach ([[$student,'alumno'],[$admin,'administrador'],[$other,'profesor']] as [$h,$role]) checkWeb(reqWeb($h,'login.php',['csrf'=>tokenWeb(reqWeb($h,'login.php')[1]),'correo'=>$role.'@example.invalid','password'=>'local-fixture'])[0]===302,'Login fixture '.$role);
    [$status,$body]=reqWeb($student,'realizar_prestamo.php'); checkWeb($status===200,'Formulario solicitud'); $token=tokenWeb($body); checkWeb(strlen($token)===64,'Token CSRF');
    $data=['libro_id'=>1,'cantidad'=>1,'fecha_prestamo'=>'2026-10-12','fecha_devolucion'=>'2026-10-19'];
    checkWeb(reqWeb($student,'realizar_prestamo.php',$data)[0]===403,'Rechazar POST sin CSRF');
    $data['csrf']=$token; checkWeb(reqWeb($student,'realizar_prestamo.php',$data)[0]===302,'Crear solicitud desde web');
    [$status,$body]=reqWeb($student,'solicitudes.php'); checkWeb(str_contains($body,'&lt;script&gt;alert(1)&lt;/script&gt;'),'Título escapado');
    [$status,$body]=reqWeb($other,'solicitudes.php?estado=&id=1'); checkWeb(!str_contains($body,'alert(1)'),'Otro lector no ve solicitud ajena');
    checkWeb(reqWeb($student,'solicitudes.php',['csrf'=>$token,'id'=>1,'accion'=>'aprobar'])[0]===403,'Lector no aprueba');
    [$status,$body]=reqWeb($admin,'solicitudes.php'); $at=tokenWeb($body); checkWeb(strlen($at)===64,'Administrador tiene formulario revisión');
    checkWeb(reqWeb($admin,'solicitudes.php',['csrf'=>$at,'id'=>1,'accion'=>'aprobar'])[0]===302,'Aprobar desde web');
    checkWeb(reqWeb($admin,'solicitudes.php',['csrf'=>$at,'id'=>1,'accion'=>'entregar'])[0]===302,'Entregar desde web');
    checkWeb((int)$db->query('SELECT COUNT(*) FROM prestamos')->fetchColumn()===1,'Préstamo persistido');
    [$status,$manual]=reqWeb($admin,'prestamos.php');
    checkWeb($status===200 && substr_count($manual,'name="csrf"')===1,'Formulario manual con un token');
    $directo=['csrf'=>tokenWeb($manual),'registrar_prestamo'=>1,'id_usuario'=>2,'id_libro'=>1,'cantidad'=>3,'fecha_prestamo'=>'2026-10-12','fecha_devolucion'=>'2026-10-19'];
    reqWeb($admin,'prestamos.php',$directo);
    checkWeb((int)$db->query('SELECT COUNT(*) FROM prestamos')->fetchColumn()===1,'Préstamo manual respeta límite');
    checkWeb(reqWeb($student,'correos.php')[0]===403,'Lector no accede a cola');
    $db->exec('UPDATE notificaciones SET leida=NULL');
    checkWeb(reqWeb($other,'notificaciones.php',['csrf'=>tokenWeb(reqWeb($other,'realizar_prestamo.php')[1]),'id'=>1])[0]===302,'Marcar ajeno sin filtrar información');
    checkWeb($db->query('SELECT leida FROM notificaciones WHERE id=1')->fetchColumn()===null,'Aviso ajeno no se modifica');
    [$status,$body]=reqWeb($student,'notificaciones.php?contador=1'); checkWeb($status===200 && json_decode($body,true)['total']===3,'Contador privado actualizado');
    // Recorrido con un libro creado mediante el campo de año de publicación.
    $libroAnio=['agregar_libro'=>1,'titulo'=>'Cosmos QA publicacion','autor'=>'Autor QA','isbn'=>'QA-COSMOS-1980','categoria'=>'Ciencia','anio_publicacion'=>'1980','cantidad_total'=>3];
    checkWeb(reqWeb($admin,'libros.php',$libroAnio)[0]===302,'Crear libro con año de publicación');
    $libro=$db->query("SELECT id,anio_publicacion FROM libros WHERE isbn='QA-COSMOS-1980'")->fetch(PDO::FETCH_ASSOC);
    checkWeb($libro && (int)$libro['anio_publicacion']===1980,'El año indicado se conserva');
    $datosCosmos=['csrf'=>$token,'libro_id'=>$libro['id'],'cantidad'=>1,'fecha_prestamo'=>'2026-11-29','fecha_devolucion'=>'2026-12-06'];
    checkWeb(reqWeb($student,'realizar_prestamo.php',$datosCosmos)[0]===302,'Solicitar libro con año de publicación');
    $solicitudCosmos=(int)$db->query('SELECT MAX(id) FROM solicitudes')->fetchColumn();
    checkWeb(reqWeb($admin,'solicitudes.php',['csrf'=>$at,'id'=>$solicitudCosmos,'accion'=>'aprobar'])[0]===302,'Aprobar reserva del libro con año');
    checkWeb((int)$db->query('SELECT COUNT(*) FROM prestamos WHERE libro_id='.(int)$libro['id'])->fetchColumn()===0,'La aprobación reserva, todavía no crea préstamo');
    [$status,$body]=reqWeb($admin,'solicitudes.php?estado=aprobada&id='.$solicitudCosmos);
    checkWeb($status===200 && str_contains($body,'Confirmar entrega'),'La reserva ofrece confirmar entrega');
    foreach ([[$student,'prestamos_usuario.php'],[$admin,'prestamos.php']] as [$cliente,$paginaPrestamos]) {
        [$status,$body]=reqWeb($cliente,$paginaPrestamos); preg_match('/<tbody>(.*?)<\/tbody>/s',$body,$tabla);
        checkWeb($status===200 && isset($tabla[1]) && !str_contains($tabla[1],$libroAnio['titulo']),'Reserva no figura como préstamo en '.$paginaPrestamos);
    }
    checkWeb(reqWeb($admin,'solicitudes.php',['csrf'=>$at,'id'=>$solicitudCosmos,'accion'=>'entregar'])[0]===302,'Confirmar entrega del libro con año');
    checkWeb((int)$db->query('SELECT COUNT(*) FROM prestamos WHERE libro_id='.(int)$libro['id']." AND estado='prestado'")->fetchColumn()===1,'La entrega registra un único préstamo activo');
    foreach ([[$student,'prestamos_usuario.php'],[$admin,'prestamos.php']] as [$cliente,$paginaPrestamos]) {
        [$status,$body]=reqWeb($cliente,$paginaPrestamos); preg_match('/<tbody>(.*?)<\/tbody>/s',$body,$tabla);
        checkWeb($status===200 && isset($tabla[1]) && str_contains($tabla[1],$libroAnio['titulo']),'Préstamo entregado visible en '.$paginaPrestamos);
    }
    checkWeb((int)$db->query('SELECT disponible FROM libros WHERE id='.(int)$libro['id'])->fetchColumn()===2,'La entrega no descuenta inventario dos veces');
    echo "$checks comprobaciones HTTP correctas.\n";
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    $db->exec('DROP DATABASE '.$name);
}
