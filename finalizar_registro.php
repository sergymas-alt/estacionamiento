<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Obtener el ID del registro
$registro_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Obtener datos del registro
$stmt = $conn->prepare("SELECT r.*, v.placa, v.marca, v.modelo, c.nombre as cliente_nombre, e.numero as espacio_numero,
                       t.precio as tarifa_costo
                       FROM registros r
                       JOIN vehiculos v ON r.vehiculo_id = v.id
                       JOIN clientes c ON v.cliente_id = c.id
                       JOIN espacios e ON r.espacio_id = e.id
                       LEFT JOIN tarifas t ON v.tipo_vehiculo_id = t.tipo_vehiculo_id AND r.tipo_estadia = t.tipo_estadia
                       WHERE r.id = ? AND r.estado = 'activo'");
$stmt->bind_param("i", $registro_id);
$stmt->execute();
$result = $stmt->get_result();
$registro = $result->fetch_assoc();

if (!$registro) {
    header("Location: dashboard.php");
    exit();
}

// Calcular el costo
$fecha_entrada = new DateTime($registro['fecha_entrada']);
$fecha_salida = new DateTime();
$intervalo = $fecha_entrada->diff($fecha_salida);

$costo = 0;
if ($registro['tipo_estadia'] == 'diario') {
    // Calcular días completos
    $dias = $intervalo->days;
    if ($intervalo->h > 0 || $intervalo->i > 0) {
        $dias++; // Si hay horas o minutos adicionales, contar como un día más
    }
    $costo = $dias * $registro['tarifa_costo'];
} else { // mensual
    // Usar la función helper para calcular meses según el nuevo concepto
    $fechaActual = date("Y-m-d"); // formato: 2025-08-07
    $meses = calcularMesesEstadia($registro['fecha_entrada'],$fechaActual);
    $costo = $meses * $registro['tarifa_costo'];
}

// Procesar el formulario
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pago = (float)$_POST['pago'];
    
    // Iniciar transacción
    $conn->begin_transaction();
    
    try {
        // Actualizar el registro
        $stmt = $conn->prepare("UPDATE registros SET 
                               estado = 'finalizado', 
                               fecha_salida = NOW(),
                               costo = ?,
                               pago = ?
                               WHERE id = ?");
        $stmt->bind_param("ddi", $costo, $pago, $registro_id);
        $stmt->execute();
        
        // Liberar el espacio
        $stmt = $conn->prepare("UPDATE espacios SET estado = 'libre' WHERE id = ?");
        $stmt->bind_param("i", $registro['espacio_id']);
        $stmt->execute();
        
        $conn->commit();
        header("Location: dashboard.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $mensaje = "Error al finalizar el registro";
        $tipo_mensaje = "danger";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finalizar Registro - Sistema de Estacionamiento</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container mt-4">
        <?php if (isset($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?php echo $tipo_mensaje == 'success' ? 'check-circle' : 'exclamation-triangle'; ?>-fill me-2"></i>
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-check-circle me-2"></i>Finalizar Registro _ OJO||| SOLO SI SE VA
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h6>Información del Cliente</h6>
                                <p class="mb-1">
                                    <strong>Cliente:</strong> <?php echo htmlspecialchars($registro['cliente_nombre']); ?>
                                </p>
                                <p class="mb-1">
                                    <strong>Vehículo:</strong> <?php echo htmlspecialchars($registro['placa']); ?>
                                    (<?php echo htmlspecialchars($registro['marca'] . ' ' . $registro['modelo']); ?>)
                                </p>
                                <p class="mb-1">
                                    <strong>Espacio:</strong> <?php echo htmlspecialchars($registro['espacio_numero']); ?>
                                </p>
                            </div>
                            <div class="col-md-6">
                                <h6>Detalles de la Estadía</h6>
                                <p class="mb-1">
                                    <strong>Entrada:</strong> <?php echo date('d/m/Y H:i', strtotime($registro['fecha_entrada'])); ?>
                                </p>
                                <p class="mb-1">
                                    <strong>Salida:</strong> <?php echo date('d/m/Y H:i'); ?>
                                </p>
                                <p class="mb-1">
                                    <strong>Tipo:</strong> <?php echo ucfirst($registro['tipo_estadia']); ?>
                                </p>
                            </div>
                        </div>

                        <form method="POST" action="">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="card-title">Costo Calculado</h6>
                                            <h3 class="text-danger mb-0">$<?php echo number_format($costo, 2); ?></h3>
                                            <small class="text-muted">
                                                <?php 
                                                if ($registro['tipo_estadia'] == 'diario') {
                                                    echo "Tarifa diaria: $" . number_format($registro['tarifa_costo'], 2);
                                                } else {
                                                    echo "Tarifa mensual: $" . number_format($registro['tarifa_costo'], 2);
                                                }
                                                ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="pago" class="form-label">Monto a Pagar</label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" class="form-control" id="pago" name="pago" 
                                                   value="<?php echo $costo; ?>" step="0.01" min="0" required>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success">
                                    <i class="bi bi-check-circle me-2"></i>Confirmar Pago y Finalizar
                                </button>
                                <a href="dashboard.php" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-2"></i>Volver al Dashboard
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $conn->close(); ?> 