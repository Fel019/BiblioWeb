<?php
require 'conexion.php'; require 'includes/solicitudes_web.php';
$u=biblioSesion($conn); header('Cache-Control: no-store');
if (isset($_GET['contador'])) {
    $q=$conn->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id=? AND leida IS NULL'); $q->execute([$u['id']]);
    header('Content-Type: application/json'); echo json_encode(['total'=>(int)$q->fetchColumn()]); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    biblioCsrf();
    $q=$conn->prepare('UPDATE notificaciones SET leida=UTC_TIMESTAMP() WHERE id=? AND usuario_id=? AND leida IS NULL'); $q->execute([(int)($_POST['id']??0),$u['id']]);
    header('Location: notificaciones.php'); exit;
}
$pagina=max(1,(int)($_GET['pagina']??1)); $offset=($pagina-1)*30;
$q=$conn->prepare('SELECT * FROM notificaciones WHERE usuario_id=? ORDER BY id DESC LIMIT 31 OFFSET '.$offset); $q->execute([$u['id']]); $avisos=$q->fetchAll(); $mas=count($avisos)>30;
$q=$conn->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id=? AND leida IS NULL');
$q->execute([$u['id']]); $sinLeer=(int)$q->fetchColumn();
biblioCabecera('Notificaciones', false);
require __DIR__.'/includes/notificaciones_vista.php';
biblioPie();