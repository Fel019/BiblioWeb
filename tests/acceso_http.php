<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../includes/acceso.php';
$db=new PDO('mysql:host=127.0.0.1;port=33318;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$name='qa_authweb_'.bin2hex(random_bytes(5));$db->exec('CREATE DATABASE '.$name);$db->exec('USE '.$name);$tmp=sys_get_temp_dir().'/'.$name;mkdir($tmp);$process=null;$checks=0;
function awCheck($v,$m){global $checks;if(!$v)throw new RuntimeException($m);$checks++;}
function awReq($h,$path,$data=null){curl_setopt_array($h,[CURLOPT_URL=>'http://127.0.0.1:8098/'.$path,CURLOPT_POST=>$data!==null]);if($data!==null)curl_setopt($h,CURLOPT_POSTFIELDS,http_build_query($data));$body=curl_exec($h);return [(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE),(string)$body];}
function awCsrf($body){preg_match('/name="csrf" value="([a-f0-9]+)"/',$body,$m);return $m[1]??'';}
try{
 foreach(['001_estructura_inicial.sql','003_acceso_publico.sql'] as $f)$db->exec(file_get_contents(__DIR__.'/../database/migrations/'.$f));
 if(is_file(__DIR__.'/../.biblio-env.php'))throw new RuntimeException('Configuración externa presente.');
 $env=getenv();$env['APP_ENV']='development';$env['DB_HOST']='127.0.0.1;port=33318';$env['DB_NAME']=$name;$env['DB_USER']='root';$env['DB_PASSWORD']='';$env['MAIL_ENABLED']='0';
 $process=proc_open([PHP_BINARY,'-d','session.save_path='.$tmp,'-S','127.0.0.1:8098','-t',dirname(__DIR__)],[0=>['pipe','r'],1=>['file',$tmp.'/server.log','a'],2=>['file',$tmp.'/server.log','a']],$pipes,null,$env);
 $h=curl_init();curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>10]);
 for($i=0;$i<30;$i++){[$status,$body]=awReq($h,'login.php');if($status===200)break;usleep(100000);}
 awCheck(str_contains($body,'registro.php')&&str_contains($body,'recuperar.php'),'Login con ambas opciones');
 awCheck(awReq($h,'registro.php',['correo'=>'x@estudiante.cmd.edu.co','nombre'=>'Prueba'])[0]===403,'CSRF obligatorio');
 [$status,$body]=awReq($h,'registro.php');$csrf=awCsrf($body);
 [$status,$body]=awReq($h,'registro.php',['csrf'=>$csrf,'nombre'=>'Prueba','correo'=>'x@estudiante.cmd.edu.co.evil.test','rol'=>'administrador']);
 awCheck(str_contains($body,'Usa tu correo institucional'),'Dominio engañoso rechazado');
 awCheck((int)$db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()===0,'Sin cuenta antes de verificar');
 [$status,$body]=awReq($h,'registro.php',['csrf'=>$csrf,'nombre'=>'Prueba','correo'=>'x@profesor.cmd.edu.co','rol'=>'administrador']);awCheck($status===302,'Solicitud válida');
 $t=$db->query('SELECT * FROM acceso_tokens')->fetch();awCheck($t['rol']==='profesor','Ignorar rol enviado por cliente');awCheck($t['usada']!==null,'Fallo de correo invalida token');
 $token=accesoEmitir($db,'registro','verificado@estudiante.cmd.edu.co','Lector verificado');
 awCheck(awReq($h,'confirmar.php?token='.$token)[0]===302,'Eliminar token de URL');
 [$status,$body]=awReq($h,'confirmar.php');awCheck(!str_contains($body,$token),'No exponer token en HTML');$csrf=awCsrf($body);
 [$status,$body]=awReq($h,'confirmar.php',['csrf'=>$csrf,'password'=>'Frase temporal segura','confirmacion'=>'Distinta']);awCheck(str_contains($body,'no coinciden'),'Confirmación obligatoria');
 awCheck(awReq($h,'confirmar.php',['csrf'=>$csrf,'password'=>'Frase temporal segura','confirmacion'=>'Frase temporal segura'])[0]===302,'Activar cuenta verificada');
 [$status,$body]=awReq($h,'login.php');$csrf=awCsrf($body);
 awCheck(awReq($h,'login.php',['csrf'=>$csrf,'correo'=>'verificado@estudiante.cmd.edu.co','password'=>'Frase temporal segura'])[0]===302,'Login nueva cuenta');
 awReq($h,'confirmar.php?token='.$token);awCheck(str_contains(awReq($h,'confirmar.php')[1],'ya fue utilizado'),'Token usado no reabre formulario');
 $reset=accesoEmitir($db,'recuperacion','verificado@estudiante.cmd.edu.co');awReq($h,'confirmar.php?token='.$reset);[$status,$body]=awReq($h,'confirmar.php');$csrf=awCsrf($body);
 awCheck(awReq($h,'confirmar.php',['csrf'=>$csrf,'password'=>'Otra frase muy segura','confirmacion'=>'Otra frase muy segura'])[0]===302,'Recuperación por HTTP');
 awCheck(accesoAutenticar($db,'verificado@estudiante.cmd.edu.co','Frase temporal segura')===null,'Recuperación cambia contraseña');
 echo "$checks comprobaciones HTTP de acceso correctas. Sin correos externos.\n";
}finally{if(is_resource($process)){proc_terminate($process);proc_close($process);}$db->exec('DROP DATABASE '.$name);}
