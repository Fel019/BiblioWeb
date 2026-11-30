<?php
// Solo CLI y base local desechable en el puerto 33317. Nunca usa conexion.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$db = new PDO('mysql:host=127.0.0.1;port=33317;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
if (($argv[1] ?? '') === '--seed') {
    $db->exec('CREATE DATABASE biblioweb_regression CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    $db->exec('USE biblioweb_regression');
    $db->exec(file_get_contents(__DIR__ . '/../database/migrations/001_estructura_inicial.sql'));
    $insert = $db->prepare('INSERT INTO usuarios (nombre,correo,password,rol) VALUES (?,?,?,?)');
    foreach (['administrador','bibliotecario','profesor','alumno'] as $role) {
        $insert->execute(['QA '.$role, $role.'@example.invalid', md5('QA-local-fixture'), $role]);
    }
    $insert = $db->prepare('INSERT INTO libros (titulo,autor,isbn,categoria,anio_publicacion,cantidad_total,disponible) VALUES (?,?,?,?,1980,2,2)');
    $insert->execute(['Cosmos','Carl Sagan','QA-COSMOS','Ciencia']);
    for ($i=1; $i<=25; $i++) { $insert->execute(['Lectura '.$i,'Autor común','QA-'.$i,'Novela']); }
    echo "Fixtures creadas en base aislada.\n"; exit;
}
$db->exec('USE biblioweb_regression');
require __DIR__ . '/../vendor/autoload.php';
$curl = curl_init();
curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_COOKIEFILE=>'', CURLOPT_FOLLOWLOCATION=>false, CURLOPT_TIMEOUT=>15]);
$passed=0;
function requestQA($path, $data=null) {
    global $curl;
    curl_setopt_array($curl,[CURLOPT_URL=>'http://127.0.0.1:8087/'.$path, CURLOPT_POST=>$data!==null, CURLOPT_HEADER=>true]);
    if ($data!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($data));
    $raw=curl_exec($curl);
    if ($raw===false) throw new RuntimeException(curl_error($curl));
    $size=curl_getinfo($curl,CURLINFO_HEADER_SIZE);
    return ['status'=>curl_getinfo($curl,CURLINFO_HTTP_CODE),'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];
}
function checkQA($condition,$label) {
    global $passed;
    if (!$condition) throw new RuntimeException('FALLO: '.$label);
    $passed++; echo "OK $label\n";
}
function loginQA($role) {
    requestQA('logout.php');
    $r=requestQA('login.php',['correo'=>$role.'@example.invalid','password'=>'QA-local-fixture']);
    checkQA($r['status']===302,'login '.$role);
}
foreach (['administrador','bibliotecario'] as $role) {
    loginQA($role);
    foreach (['Cosmos','Carl Sagan','QA-COSMOS','0'] as $query) {
        $r=requestQA('libros.php?q='.urlencode($query));
        checkQA($r['status']===200 && !str_contains($r['body'],'Fatal error') && str_contains($r['body'],$query==='0'?'Lectura 10':'Cosmos'),'búsqueda libros '.$role.' '.$query);
    }
    foreach (['QA profesor','profesor@example.invalid'] as $query) {
        $r=requestQA('usuarios.php?q='.urlencode($query).'&rol=profesor');
        checkQA($r['status']===200 && str_contains($r['body'],'profesor@example.invalid'),'búsqueda usuarios '.$role);
    }
    $r=requestQA('editar_libro.php?id=1');
    checkQA((bool)preg_match('/value="Ciencia"\s+selected/s',$r['body']),'categoría Ciencia conservada '.$role);
    $r=requestQA('editar_usuario.php?id=4');
    checkQA(str_contains($r['body'],'value="alumno" selected') && str_contains($r['body'],'value="alumno@example.invalid"'),'precarga alumno y correo '.$role);
    $r=requestQA('editar_usuario.php?id=4',['nombre'=>'QA alumno','correo'=>'profesor@example.invalid','rol'=>'alumno','estado'=>'activo']);
    checkQA(str_contains($r['body'],'El correo ya está registrado'),'correo duplicado controlado '.$role);
    $r=requestQA('editar_usuario.php?id=4',['nombre'=>'QA alumno','correo'=>'alumno@example.invalid','rol'=>'alumno','estado'=>'activo']);
    checkQA($r['status']===302 && $db->query('SELECT rol FROM usuarios WHERE id=4')->fetchColumn()==='alumno','guardar alumno '.$role);
    $r=requestQA('reportes.php?tipo=prestamos&inicio=2026-12-31&fin=2026-01-01');
    checkQA(str_contains($r['body'],'La fecha inicial no puede ser posterior'),'fechas reporte '.$role);
    $r=requestQA('exportar_reporte.php?tipo=libros&inicio=2026-12-31&fin=2026-01-01');
    checkQA(str_contains($r['body'],'La fecha inicial no puede ser posterior'),'fechas exportación '.$role);
    foreach (['libros','usuarios'] as $tipo) {
        $r=requestQA('exportar_reporte.php?tipo='.$tipo);
        checkQA(str_starts_with($r['body'],'PK'),'XLSX '.$tipo.' '.$role);
        $tmp=tempnam(sys_get_temp_dir(),'biblio-xlsx-'); file_put_contents($tmp,$r['body']);
        $sheet=\PhpOffice\PhpSpreadsheet\IOFactory::load($tmp)->getActiveSheet();
        checkQA($sheet->getHighestRow()===($tipo==='libros'?27:5),'filas XLSX '.$tipo.' '.$role);
        unlink($tmp);
    }
}
foreach (['profesor','alumno'] as $role) {
    loginQA($role);
    foreach (['libros.php','usuarios.php','prestamos.php','reportes.php','editar_usuario.php?id=4','editar_libro.php?id=1','exportar.php','exportar_reporte.php?tipo=usuarios'] as $path) {
        $r=requestQA($path); checkQA($r['status']===302 && str_contains($r['headers'],'sin_permiso.php'),'denegado '.$role.' '.$path);
    }
    $r=requestQA('libros_disponibles.php?categoria=&q=Carl');
    checkQA(str_contains($r['body'],'Cosmos') && !str_contains($r['body'],'Lectura 1</td>'),'catálogo global '.$role);
    $r=requestQA('libros_disponibles.php?categoria=Novela&q=Lectura&pagina=2');
    checkQA(str_contains($r['body'],'Página 2 de 2') && str_contains($r['body'],'q=Lectura'),'paginación mantiene búsqueda '.$role);
    $r=requestQA('libros_disponibles.php?categoria=&q=NO-EXISTE');
    checkQA(str_contains($r['body'],'No se encontraron libros con estos filtros.'),'sin resultados '.$role);
    $r=requestQA('realizar_prestamo.php?categoria=Ciencia',['categoria'=>'Ciencia','libro_id'=>1,'cantidad'=>3,'fecha_prestamo'=>'2026-09-29','fecha_devolucion'=>'2026-10-06']);
    checkQA(str_contains($r['body'],'Solo hay 2 ejemplar'),'stock insuficiente '.$role);
    $r=requestQA('realizar_prestamo.php?categoria=Ciencia',['categoria'=>'Ciencia','libro_id'=>1,'cantidad'=>2,'fecha_prestamo'=>'2026-09-29','fecha_devolucion'=>'2026-10-06']);
    checkQA($r['status']===302 && (int)$db->query('SELECT disponible FROM libros WHERE id=1')->fetchColumn()===0,'préstamo y stock '.$role);
    $loan=(int)$db->query('SELECT MAX(id) FROM prestamos')->fetchColumn();
    $r=requestQA('realizar_prestamo.php?categoria=Ciencia');
    checkQA(str_contains($r['body'],'No hay ejemplares disponibles en esta categoría'),'mensaje agotado '.$role);
    loginQA('administrador'); requestQA('prestamos.php?devolver='.$loan);
    checkQA((int)$db->query('SELECT disponible FROM libros WHERE id=1')->fetchColumn()===2,'devolución stock '.$role);
    loginQA($role); $r=requestQA('prestamos_usuario.php');
    checkQA(str_contains($r['body'],'Devuelto'),'historial devolución '.$role);
}
loginQA('administrador');
$r=requestQA('exportar_reporte.php?tipo=prestamos');
$tmp=tempnam(sys_get_temp_dir(),'biblio-xlsx-'); file_put_contents($tmp,$r['body']);
$rows=\PhpOffice\PhpSpreadsheet\IOFactory::load($tmp)->getActiveSheet()->toArray(); unlink($tmp);
checkQA(in_array('Ejemplares',$rows[0],true) && in_array('Devolución real',$rows[0],true) && count($rows)===3,'XLSX préstamos columnas y filas');
requestQA('logout.php');
$r=requestQA('exportar_reporte.php?tipo=usuarios');
checkQA($r['status']===302 && str_contains($r['headers'],'login.php'),'exportación anónima bloqueada');
echo "$passed comprobaciones correctas.\n";
