<?php
include 'conexion.php';
session_start();

// Solo portal de usuarios
if (
    !isset($_SESSION['usuario']) ||
    !in_array($_SESSION['rol'], ['alumno', 'profesor'])
) {
    header("Location: sin_permiso.php");
    exit;
}

// Categorías para guiar la selección del libro.
$stmtCategorias = $conn->query("SELECT DISTINCT categoria FROM libros ORDER BY categoria ASC");
$categorias = $stmtCategorias->fetchAll(PDO::FETCH_COLUMN);
$categoriaSeleccionada = trim($_GET['categoria'] ?? $_POST['categoria'] ?? '');
if (!in_array($categoriaSeleccionada, $categorias, true)) {
    $categoriaSeleccionada = '';
}

require_once 'includes/solicitudes_web.php';
$cuenta = biblioSesion($conn);
biblioVencer($conn);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    biblioCsrf();
    try {
        $inicio = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['fecha_prestamo'] ?? ''));
        $fin = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_POST['fecha_devolucion'] ?? ''));
        if (!$inicio || !$fin || $inicio->format('Y-m-d') !== $_POST['fecha_prestamo'] || $fin->format('Y-m-d') !== $_POST['fecha_devolucion']) throw new DomainException('Las fechas no son válidas.');
        $dias = (int)$inicio->diff($fin)->format('%r%a');
        biblioSolicitar($conn, (int)$cuenta['id'], (int)($_POST['libro_id'] ?? 0), (int)($_POST['cantidad'] ?? 0), $dias);
        header('Location: solicitudes.php'); exit;
    } catch (DomainException $e) { $error = $e->getMessage(); }
    catch (Throwable $e) { error_log('Solicitud: '.$e->getMessage()); $error = 'No se pudo registrar la solicitud. Revisa Mis solicitudes antes de reintentar.'; }
}
// Solo se cargan los libros disponibles de la categoría elegida.
$libros = [];
if ($categoriaSeleccionada !== '') {
    $stmtLibros = $conn->prepare("SELECT id, titulo, disponible FROM libros WHERE disponible > 0 AND categoria = :categoria ORDER BY titulo ASC");
    $stmtLibros->execute([':categoria' => $categoriaSeleccionada]);
    $libros = $stmtLibros->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Solicitar libro | BiblioWeb</title>

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"
    >
    <link rel="stylesheet" href="estilos.css?v=20260916">

    <style>

        body {
            background-color: #f4f6fb;
            font-family: 'Segoe UI', sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }

        .contenedor {
            background: white;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0,0,0,0.1);
            padding: 40px;
            width: 500px;
            max-width: 90%;
        }

        h2 {
            color: #333;
            margin-bottom: 25px;
            font-weight: 700;
            text-align: center;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #444;
        }

        select,
        input {
            width: 100%;
            box-sizing: border-box;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 15px;
        }

        .btn {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: none;
            border-radius: 6px;
            color: white;
            font-weight: bold;
            font-size: 15px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            margin-bottom: 12px;
        }

        .btn-success {
            background-color: #28a745;
        }

        .btn-success:hover {
            background-color: #218838;
        }

        .btn-primary {
            background-color: #007bff;
        }

        .btn-primary:hover {
            background-color: #0056b3;
        }

        .alert {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .alert-danger {
            background: #ffe3e3;
            color: #b02a37;
        }

    </style>

</head>

<body class="portal-user portal-loan-form">
<header class="portal-topbar">
  <a class="portal-brand" href="index.php"><img src="assets/Llanoverde.png" alt=""><span>Institución Educativa<br>Llano Verde Sede Calimio Desepaz</span></a>
  <nav class="portal-links" aria-label="Navegación principal">
    <a href="index.php" title="Inicio"><i class="fa-solid fa-house"></i><span> Inicio</span></a>
    <a href="libros_disponibles.php" title="Catálogo"><i class="fa-solid fa-book-open"></i><span> Catálogo</span></a>
    <a class="active" href="prestamos_usuario.php" title="Mis préstamos"><i class="fa-solid fa-calendar-check"></i><span> Préstamos</span></a>
    <a href="solicitudes.php">Solicitudes</a><?php include __DIR__.'/includes/avisos_widget.php'; ?><a class="portal-exit" href="logout.php" title="Cerrar sesión"><i class="fa-solid fa-arrow-right-from-bracket"></i><span> Salir</span></a>
  </nav>
</header>

<div class="contenedor">

    <h2>
        <i class="fa-solid fa-hand-holding-book"></i>
        Solicitar un libro
    </h2>
    <p class="form-helper">Elige un libro y un plazo de 1 a 30 días. Las fechas indican la duración deseada: el préstamo comenzará el día de la entrega, después de la aprobación.</p>


    <?php if (!empty($error)): ?>

        <div class="alert alert-danger">
            ❌ <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>


    <form method="GET" class="category-filter" action="realizar_prestamo.php">
        <label for="categoria">1. Elige una categoría</label>
        <select id="categoria" name="categoria" onchange="this.form.submit()">
            <option value="">-- Selecciona una categoría --</option>
            <?php foreach ($categorias as $categoria): ?>
                <option value="<?php echo htmlspecialchars($categoria); ?>" <?php echo $categoria === $categoriaSeleccionada ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($categoria); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <form method="POST" class="loan-form"><?php echo biblioToken(); ?>

        <input type="hidden" name="categoria" value="<?php echo htmlspecialchars($categoriaSeleccionada); ?>">

        <label for="libro_id">
            2. Selecciona un libro disponible:
        </label>

        <select
            name="libro_id"
            required
        >

            <option value="">
                <?php echo $categoriaSeleccionada === '' ? '-- Primero selecciona una categoría --' : '-- Elige un libro --'; ?>
            </option>

            <?php foreach ($libros as $row): ?>

                <option value="<?php echo $row['id']; ?>">

                    <?php
                    echo htmlspecialchars($row['titulo']);
                    ?>

                    (<?php echo (int)$row['disponible']; ?> disponibles)

                </option>

            <?php endforeach; ?>

        </select>


        <label for="cantidad">
            3. Cantidad de ejemplares:
        </label>

        <input
            type="number"
            name="cantidad"
            min="1"
            value="<?php echo max(1, (int) ($_POST['cantidad'] ?? 1)); ?>"
            required
        >

        <div class="loan-date-grid">
            <div>
                <label for="fecha_prestamo">4. Inicio orientativo</label>
                <input id="fecha_prestamo" type="date" name="fecha_prestamo" value="<?php echo htmlspecialchars($_POST['fecha_prestamo'] ?? date('Y-m-d')); ?>" required>
            </div>
            <div>
                <label for="fecha_devolucion">5. Fin orientativo</label>
                <input id="fecha_devolucion" type="date" name="fecha_devolucion" value="<?php echo htmlspecialchars($_POST['fecha_devolucion'] ?? date('Y-m-d', strtotime('+7 days'))); ?>" required>
            </div>
        </div>


        <?php if ($categoriaSeleccionada !== '' && !$libros): ?>
            <p role="status">No hay ejemplares disponibles en esta categoría. Selecciona otra categoría.</p>
        <?php endif; ?>
        <button
            type="submit"
            class="btn btn-success"
            <?php echo !$libros ? 'disabled' : ''; ?>
        >

            <i class="fa-solid fa-plus"></i>
            Enviar solicitud

        </button>


        <a
            href="prestamos_usuario.php"
            class="btn btn-primary"
        >

            <i class="fa-solid fa-arrow-left"></i>
            Volver a Mis Préstamos

        </a>

    </form>

</div>


</body>

</html>
