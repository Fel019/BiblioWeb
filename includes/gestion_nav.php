<style>body:has(.navbar) .navbar-center .nav-tabs a[href="solicitudes.php"]::before{content:"\f46d"}@media(max-width:900px){body:has(.navbar) .navbar{position:relative}}</style>
<nav class="nav-tabs" aria-label="Panel de gestión">
<?php foreach (['libros.php'=>'Gestión de Libros','solicitudes.php'=>'Solicitudes','prestamos.php'=>'Préstamos','usuarios.php'=>'Usuarios','reportes.php'=>'Reportes'] as $rutaModulo=>$nombreModulo):
$moduloActivo=basename($_SERVER['SCRIPT_NAME'])===$rutaModulo;
?>
<a href="<?= $rutaModulo ?>" <?= $moduloActivo ? 'class="active" aria-current="page"' : '' ?>><?= $nombreModulo ?></a>
<?php endforeach; ?>
</nav>
