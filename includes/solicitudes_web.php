<?php
require_once __DIR__.'/circulacion.php';
function biblioEscape($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function biblioSesion(PDO $db): array {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    $q=$db->prepare("SELECT id,nombre,rol FROM usuarios WHERE id=? AND estado='activo' AND rol IN ('administrador','bibliotecario','alumno','profesor')");
    $q->execute([(int)($_SESSION['id']??0)]); $u=$q->fetch();
    if (!$u) { header('Location: login.php'); exit; }
    $_SESSION['solicitudes_csrf']=$_SESSION['solicitudes_csrf']??bin2hex(random_bytes(32));
    return $u;
}
function biblioCsrf(): void {
    if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['solicitudes_csrf'],$_POST['csrf'])) {
        http_response_code(403); exit('El formulario venció. Recarga la página.');
    }
}
function biblioToken(): string { return '<input type="hidden" name="csrf" value="'.biblioEscape($_SESSION['solicitudes_csrf']).'">'; }
function biblioCabecera(string $titulo, bool $mostrarTitulo = true): void {
    global $conn;
    $gestor=in_array($_SESSION['rol']??'', ['administrador','bibliotecario'],true);
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= biblioEscape($titulo) ?> | BiblioWeb</title><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"><link rel="stylesheet" href="estilos.css?v=20260916"><link rel="stylesheet" href="assets/solicitudes.css?v=20261012d"><link rel="stylesheet" href="assets/estados.css?v=20261012"></head><body class="<?= $gestor ? 'gestion-solicitudes' : 'portal-user portal-requests' ?>">
<?php if ($gestor): ?>
<header class="navbar">
<div class="navbar-left"><img class="navbar-logo" src="assets/Llanoverde.png" alt="Escudo institucional"><span class="navbar-title">Institución Educativa Llano Verde Sede Calimio Desepaz</span></div>
<div class="navbar-center"><?php include __DIR__.'/gestion_nav.php'; ?></div>
<div class="navbar-right"><?php include __DIR__.'/avisos_widget.php'; ?><span><?= biblioEscape($_SESSION['usuario']??'') ?></span><a href="logout.php" class="btn btn-small btn-primary">Salir</a></div>
</header>
<?php else: ?>
<header class="portal-topbar">
<a class="portal-brand" href="index.php"><img src="assets/Llanoverde.png" alt=""><span>Institución Educativa<br>Llano Verde Sede Calimio Desepaz</span></a>
<nav class="portal-links" aria-label="Navegación principal">
<a href="index.php" title="Inicio"><i class="fa-solid fa-house" aria-hidden="true"></i><span> Inicio</span></a>
<a href="libros_disponibles.php" title="Catálogo"><i class="fa-solid fa-book-open" aria-hidden="true"></i><span> Catálogo</span></a>
<a href="prestamos_usuario.php" title="Mis préstamos"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i><span> Préstamos</span></a>
<a href="solicitudes.php" title="Mis solicitudes" <?= basename($_SERVER['SCRIPT_NAME'])==='solicitudes.php'?'class="active" aria-current="page"':'' ?>><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i><span> Solicitudes</span></a>
<?php include __DIR__.'/avisos_widget.php'; ?><a class="portal-exit" href="logout.php" title="Cerrar sesión"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span> Salir</span></a>
</nav></header>
<?php endif; ?>
<main class="main-content solicitudes-contenido"><?php if ($mostrarTitulo): ?><h1><?= biblioEscape($titulo) ?></h1><?php endif; ?>
<?php }
function biblioPie(): void { echo '</main></body></html>'; }