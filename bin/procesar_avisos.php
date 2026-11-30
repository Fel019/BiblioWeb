<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../conexion.php';
require __DIR__.'/../includes/circulacion.php';
require __DIR__.'/../includes/correo_cola.php';
require __DIR__.'/../includes/correo_destinos.php';
biblioVencer($conn);
if (getenv('MAIL_ENABLED')!=='1') { echo "Reservas procesadas. Correo desactivado; avisos conservados en cola.\n"; exit; }
$from=getenv('MAIL_FROM')?:''; $url=getenv('APP_URL')?:'';
if (!filter_var($from,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$from)) throw new RuntimeException('Configura MAIL_FROM con un remitente válido.');
$resolverDestino=biblioResolverDestinoCorreo($appEnv);
$transport=function(string $to,string $subject,string $body,int $id,string $original) use ($from,$appEnv): bool {
    if ($appEnv!=='production') { $body="[Pruebas; destinatario original: $original]\n\n".$body; }
    $domain=substr(strrchr($from,'@'),1);
    return mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$body,[
        'From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8',
        'Message-ID'=>'<biblio-'.substr(hash('sha256',getenv('DB_NAME')?:'local'),0,12).'-'.$id.'@'.$domain.'>'
    ]);
};
echo 'Correos aceptados por el transporte: '.biblioEnviarCola($conn,$transport,$url,50,$resolverDestino)."\n";
