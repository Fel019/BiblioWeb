<?php
function accesoEscape(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function accesoCorreo(string $correo): string {
    $correo=strtolower(trim($correo));
    if (strlen($correo)>150 || !filter_var($correo,FILTER_VALIDATE_EMAIL)) throw new DomainException('Escribe un correo electrónico válido.');
    return $correo;
}
function accesoRol(string $correo): string {
    $dominio=substr(strrchr(accesoCorreo($correo),'@'),1);
    $roles=['estudiante.cmd.edu.co'=>'alumno','profesor.cmd.edu.co'=>'profesor'];
    if (!isset($roles[$dominio])) throw new DomainException('Usa tu correo institucional de estudiante o profesor de CMD.');
    return $roles[$dominio];
}
function accesoLimite(PDO $db,string $clave,int $max,int $segundos): bool {
    $key=hash('sha256',$clave); $ventana=(int)floor(time()/$segundos);
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO acceso_limites (clave,ventana,intentos,actualizada) VALUES (?,?,0,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE clave=VALUES(clave)')->execute([$key,$ventana]);
        $q=$db->prepare('SELECT ventana,intentos FROM acceso_limites WHERE clave=? FOR UPDATE'); $q->execute([$key]); $fila=$q->fetch();
        $n=(int)$fila['ventana']===$ventana?(int)$fila['intentos']:0;
        $permitido=$n<$max;
        $db->prepare('UPDATE acceso_limites SET ventana=?,intentos=?,actualizada=UTC_TIMESTAMP() WHERE clave=?')->execute([$ventana,min($max,$n+1),$key]);
        $db->commit(); return $permitido;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function accesoPassword(string $password): string {
    if (mb_strlen($password)<12 || strlen($password)>72) throw new DomainException('La contraseña debe tener al menos 12 caracteres y un máximo de 72 bytes. Puedes usar una frase.');
    return password_hash($password,PASSWORD_BCRYPT);
}
function accesoAutenticar(PDO $db,string $correo,string $password): ?array {
    $q=$db->prepare("SELECT * FROM usuarios WHERE correo=? AND estado='activo' AND rol IN ('administrador','bibliotecario','alumno','profesor') LIMIT 1"); $q->execute([$correo]); $u=$q->fetch();
    $dummy='$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    if (!$u) { password_verify($password,$dummy); return null; }
    $hash=$u['password'];
    $moderno=password_get_info($hash)['algoName']!=='unknown';
    $valida=$moderno?password_verify($password,$hash):(preg_match('/^[a-f0-9]{32}$/i',$hash)?hash_equals(strtolower($hash),md5($password)):hash_equals($hash,$password));
    if (!$valida) return null;
    if (strlen($password)<=72 && (!$moderno || password_needs_rehash($hash,PASSWORD_BCRYPT))) {
        $nuevo=password_hash($password,PASSWORD_BCRYPT);
        $db->prepare('UPDATE usuarios SET password=? WHERE id=? AND password=?')->execute([$nuevo,$u['id'],$hash]);
    }
    return $u;
}
/** Solo devuelve el token al controlador para enviarlo por correo; nunca se guarda en claro. */
function accesoEmitir(PDO $db,string $tipo,string $correo,string $nombre=''): ?string {
    if (!in_array($tipo,['registro','recuperacion'],true)) throw new InvalidArgumentException('Tipo inválido');
    $correo=accesoCorreo($correo); $rol=$tipo==='registro'?accesoRol($correo):'';
    if ($tipo==='registro' && (mb_strlen(trim($nombre))<2 || mb_strlen($nombre)>150)) throw new DomainException('Escribe tu nombre completo (entre 2 y 150 caracteres).');
    $q=$db->prepare("SELECT id,password,estado FROM usuarios WHERE correo=? AND rol IN ('administrador','bibliotecario','alumno','profesor') LIMIT 1"); $q->execute([$correo]); $u=$q->fetch();
    if (($tipo==='registro' && $u) || ($tipo==='recuperacion' && (!$u || $u['estado']!=='activo'))) return null;
    $token=bin2hex(random_bytes(32));
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE acceso_tokens SET usada=UTC_TIMESTAMP() WHERE correo=? AND tipo=? AND usada IS NULL')->execute([$correo,$tipo]);
        $db->prepare('INSERT INTO acceso_tokens (token_hash,tipo,correo,nombre,rol,usuario_id,password_fingerprint,creada,vence) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE))')->execute([hash('sha256',$token),$tipo,$correo,trim($nombre),$rol,$u?$u['id']:null,$u?hash('sha256',$u['password']):null]);
        $db->commit(); return $token;
    } catch(Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function accesoToken(PDO $db,string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return null;
    $q=$db->prepare('SELECT * FROM acceso_tokens WHERE token_hash=? AND usada IS NULL AND vence>UTC_TIMESTAMP()'); $q->execute([hash('sha256',$token)]); return $q->fetch()?:null;
}
function accesoCompletar(PDO $db,string $token,string $password): string {
    $hash=accesoPassword($password); $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT * FROM acceso_tokens WHERE token_hash=? AND usada IS NULL AND vence>UTC_TIMESTAMP() FOR UPDATE'); $q->execute([hash('sha256',$token)]); $t=$q->fetch();
        if (!$t) throw new DomainException('El enlace venció o ya fue utilizado. Solicita uno nuevo.');
        if ($t['tipo']==='registro') {
            $rol=accesoRol($t['correo']);
            $db->prepare("INSERT INTO usuarios (nombre,correo,password,rol,estado) VALUES (?,?,?,?,'activo')")->execute([$t['nombre'],$t['correo'],$hash,$rol]);
        } else {
            $q=$db->prepare("SELECT password,correo,estado FROM usuarios WHERE id=? AND rol IN ('administrador','bibliotecario','alumno','profesor') FOR UPDATE"); $q->execute([$t['usuario_id']]); $u=$q->fetch();
            if (!$u || $u['estado']!=='activo' || strtolower($u['correo'])!==$t['correo'] || !hash_equals($t['password_fingerprint'],hash('sha256',$u['password']))) throw new DomainException('El enlace ya no es válido. Solicita uno nuevo.');
            $db->prepare('UPDATE usuarios SET password=? WHERE id=?')->execute([$hash,$t['usuario_id']]);
        }
        $db->prepare('UPDATE acceso_tokens SET usada=UTC_TIMESTAMP() WHERE correo=? AND usada IS NULL')->execute([$t['correo']]);
        $db->commit(); return $t['tipo'];
    } catch(PDOException $e) { if ($db->inTransaction()) $db->rollBack(); if ($e->getCode()==='23000') throw new DomainException('Esta cuenta ya está registrada. Inicia sesión o recupera tu contraseña.'); throw $e; }
    catch(Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function accesoEnviar(PDO $db,string $tipo,string $correo,string $token): bool {
    $url=rtrim(getenv('APP_URL')?:'','/'); $from=getenv('MAIL_FROM')?:'';
    // Los enlaces de identidad nunca se redirigen al buzón colectivo de pruebas.
    if (getenv('MAIL_ENABLED')!=='1' || !filter_var($from,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$from) || !filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https') throw new RuntimeException('Correo de acceso no configurado');
    if (!accesoLimite($db,'auth-mail-minute',5,60) || !accesoLimite($db,'auth-mail-day',80,86400)) return false;
    $asunto=$tipo==='registro'?'Verifica tu correo y crea tu cuenta':'Restablece tu contraseña';
    $body="Biblioteca CMD\n\n".$asunto.":\n".$url.'/confirmar.php?token='.$token."\n\nEste enlace vence en 30 minutos y solo se puede usar una vez. Si no hiciste esta solicitud, ignora este correo. No compartas este enlace.\n";
    return mail($correo,'=?UTF-8?B?'.base64_encode('BiblioWeb · '.$asunto).'?=',$body,['From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8']);
}
