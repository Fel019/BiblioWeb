<?php
require 'conexion.php'; require 'includes/solicitudes_web.php'; $u=biblioSesion($conn);
if (!in_array($u['rol'],['administrador','bibliotecario'],true)) { http_response_code(403); exit('Acceso denegado.'); }
if ($_SERVER['REQUEST_METHOD']==='POST') {
    biblioCsrf();
    $conn->prepare("UPDATE notificaciones SET correo_estado='pendiente',intentos=0,proximo_intento=NULL WHERE id=? AND correo_estado='fallido'")->execute([(int)($_POST['id']??0)]);
    header('Location: correos.php'); exit;
}
$pagina=max(1,(int)($_GET['pagina']??1)); $offset=($pagina-1)*30;
$filas=$conn->query('SELECT n.*,u.correo FROM notificaciones n JOIN usuarios u ON u.id=n.usuario_id ORDER BY n.id DESC LIMIT 31 OFFSET '.$offset)->fetchAll();
biblioCabecera('Envíos de correo'); ?>
<p>Correo <?= getenv('MAIL_ENABLED')==='1'?'habilitado':'desactivado' ?>. «Aceptado» significa que el servicio recibió el mensaje; no confirma entrega al buzón.</p>
<p>«Solo campana» indica que el aviso se conserva en el portal y no se envía por correo a esa cuenta.</p>
<?php foreach (array_slice($filas,0,30) as $n): ?><article><strong><?= biblioEscape($n['correo']) ?></strong><p><?= biblioEscape($n['mensaje']) ?></p><p><?= $n['correo_estado']==='omitido'?'Solo campana':biblioEscape($n['correo_estado']) ?> · <?= (int)$n['intentos'] ?> intento(s)</p><?php if ($n['correo_error']): ?><p><?= biblioEscape($n['correo_error']) ?></p><?php endif; ?><?php if ($n['correo_estado']==='fallido'): ?><form method="post"><?= biblioToken() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button>Volver a poner en cola</button></form><?php endif; ?></article><?php endforeach; ?>
<?php if (!$filas) echo '<p>No hay envíos todavía.</p>'; if ($pagina>1) echo '<a href="?pagina='.($pagina-1).'">Anterior</a> '; if (count($filas)>30) echo '<a href="?pagina='.($pagina+1).'">Siguiente</a>'; biblioPie();
