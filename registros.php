<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Definir filtros
$estado = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

// Construir consulta
$sql = "SELECT r.*, v.placa, v.marca, v.modelo, c.nombre as cliente_nombre,
        tv.nombre as tipo_vehiculo, e.numero as espacio_numero
        FROM registros r
        JOIN vehiculos v ON r.vehiculo_id = v.id
        JOIN clientes c ON v.cliente_id = c.id
        JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
        JOIN espacios e ON r.espacio_id = e.id
        WHERE r.fecha_entrada BETWEEN ? AND ?";

$params = [$fecha_inicio, $fecha_fin . ' 23:59:59'];
$types = "ss";

if ($estado != 'todos') {
    $sql .= " AND r.estado = ?";
    $params[] = $estado;
    $types .= "s";
}

$sql .= " ORDER BY r.fecha_entrada DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registros - Sistema de Estacionamiento</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container mt-4">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-journal-text me-2"></i>Historial de Registros
                    </h5>
                    <a href="nuevo_registro.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle me-2"></i>Nuevo Registro
                    </a>
                </div>
            </div>
            <div class="card-body">
                <form method="GET" class="row g-3 mb-4">
                    <div class="col-md-3">
                        <label class="form-label">Estado</label>
                        <select name="estado" class="form-select">
                            <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todos</option>
                            <option value="activo" <?php echo $estado == 'activo' ? 'selected' : ''; ?>>Activos</option>
                            <option value="finalizado" <?php echo $estado == 'finalizado' ? 'selected' : ''; ?>>Finalizados</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Fecha Inicio</label>
                        <input type="date" name="fecha_inicio" class="form-control" value="<?php echo $fecha_inicio; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Fecha Fin</label>
                        <input type="date" name="fecha_fin" class="form-control" value="<?php echo $fecha_fin; ?>">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search me-2"></i>Filtrar
                        </button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Cliente</th>
                                <th>Vehículo</th>
                                <th>Espacio</th>
                                <th>Entrada</th>
                                <th>Salida</th>
                                <th>Estado</th>
                                <th>Costo</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $row['id']; ?></td>
                                <td><?php echo htmlspecialchars($row['cliente_nombre']); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($row['placa']); ?>
                                    <small class="text-muted d-block"><?php echo htmlspecialchars($row['tipo_vehiculo']); ?></small>
                                </td>
                                <td><?php echo $row['espacio_numero']; ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($row['fecha_entrada'])); ?></td>
                                <td>
                                    <?php 
                                    if ($row['fecha_salida']) {
                                        echo date('d/m/Y H:i', strtotime($row['fecha_salida']));
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($row['estado'] == 'activo'): ?>
                                        <span class="badge bg-success">Activo</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Finalizado</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php 
                                    if ($row['costo']) {
                                        echo '$' . number_format($row['costo'], 2);
                                    } else {
                                        echo '<span class="text-muted">-</span>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if ($row['estado'] == 'activo'): ?>
                                        <a href="finalizar_registro.php?id=<?php echo $row['id']; ?>" 
                                           class="btn btn-sm btn-success" 
                                           title="Finalizar Registro">
                                            <i class="bi bi-check-circle"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>
</html>
<?php $conn->close(); ?> 