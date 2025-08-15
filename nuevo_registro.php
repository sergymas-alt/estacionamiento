<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Obtener espacios disponibles
$sql_espacios = "SELECT * FROM espacios WHERE estado = 'libre' ORDER BY CAST(numero AS UNSIGNED)";
$result_espacios = $conn->query($sql_espacios);
$espacios = $result_espacios->fetch_all(MYSQLI_ASSOC);

// Obtener vehículos
$sql_vehiculos = "SELECT v.*, c.nombre as cliente_nombre, tv.nombre as tipo_vehiculo, tv.id as tipo_vehiculo_id
                 FROM vehiculos v 
                 JOIN clientes c ON v.cliente_id = c.id 
                 JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id 
                 ORDER BY c.nombre, v.placa";
$result_vehiculos = $conn->query($sql_vehiculos);

if (!$result_vehiculos) {
    die("Error en la consulta de vehículos: " . $conn->error);
}

$vehiculos = $result_vehiculos->fetch_all(MYSQLI_ASSOC);

// Obtener tarifas para el cálculo
$sql_tarifas = "SELECT * FROM tarifas WHERE tipo_estadia = 'diario'";
$result_tarifas = $conn->query($sql_tarifas);
$tarifas = [];
if ($result_tarifas) {
    while ($row = $result_tarifas->fetch_assoc()) {
        $tarifas[$row['tipo_vehiculo_id']] = $row['precio'];
    }
}

// Verificar si hay vehículos
if (empty($vehiculos)) {
    $mensaje = "No hay vehículos registrados. Por favor, registre un vehículo primero.";
    $tipo_mensaje = "warning";
}

// Procesar el registro
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $vehiculo_id = $_POST['vehiculo_id'];
    $espacio_id = $_POST['espacio_id'];
    $tipo_estadia = $_POST['tipo_estadia'];
    $fecha_salida = isset($_POST['fecha_salida']) ? $_POST['fecha_salida'] : null;
    $costo_calculado = isset($_POST['costo_calculado']) ? $_POST['costo_calculado'] : null;
    $pago_inicial = isset($_POST['pago_inicial']) ? $_POST['pago_inicial'] : (isset($_POST['pago_inicial_mensual']) ? $_POST['pago_inicial_mensual'] : 0);
    $tipo_pago_inicial = isset($_POST['tipo_pago_inicial']) ? $_POST['tipo_pago_inicial'] : (isset($_POST['tipo_pago_inicial_mensual']) ? $_POST['tipo_pago_inicial_mensual'] : '');
    
    // Iniciar transacción
    $conn->begin_transaction();
    
    try {
        // Actualizar estado del espacio
        $stmt = $conn->prepare("UPDATE espacios SET estado = 'ocupado' WHERE id = ?");
        $stmt->bind_param("i", $espacio_id);
        $stmt->execute();
        
        // Crear registro con fecha de salida y costo si es diario
        if ($tipo_estadia == 'diario' && $fecha_salida && $costo_calculado) {
            $stmt = $conn->prepare("INSERT INTO registros (vehiculo_id, espacio_id, tipo_estadia, estado, fecha_entrada, fecha_salida, costo, pago) VALUES (?, ?, ?, 'activo', NOW(), ?, ?, ?)");
            $stmt->bind_param("iissdd", $vehiculo_id, $espacio_id, $tipo_estadia, $fecha_salida, $costo_calculado, $pago_inicial);
        } else {
            $stmt = $conn->prepare("INSERT INTO registros (vehiculo_id, espacio_id, tipo_estadia, estado, fecha_entrada, pago) VALUES (?, ?, ?, 'activo', NOW(), ?)");
            $stmt->bind_param("iisd", $vehiculo_id, $espacio_id, $tipo_estadia, $pago_inicial);
        }
        $stmt->execute();
        $registro_id = $conn->insert_id;
        
        // Si hay pago inicial, registrar el pago en la tabla de pagos
        if ($pago_inicial > 0 && $tipo_pago_inicial) {
            $stmt = $conn->prepare("INSERT INTO pagos (registro_id, monto, tipo_pago, fecha_pago) VALUES (?, ?, ?, NOW())");
            $stmt->bind_param("ids", $registro_id, $pago_inicial, $tipo_pago_inicial);
            $stmt->execute();
        }
        
        $conn->commit();
        $mensaje = "Registro creado exitosamente" . ($pago_inicial > 0 ? " con pago inicial de $" . number_format($pago_inicial, 2) : "");
        $tipo_mensaje = "success";
        
        // Redirigir al dashboard
        header("Location: dashboard.php");
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $mensaje = "Error al crear el registro";
        $tipo_mensaje = "danger";
    }
}

// Si se proporciona un espacio específico, obtener sus detalles
$espacio_seleccionado = null;
if (isset($_GET['espacio'])) {
    $stmt = $conn->prepare("SELECT * FROM espacios WHERE id = ?");
    $stmt->bind_param("i", $_GET['espacio']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $espacio_seleccionado = $result->fetch_assoc();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nuevo Registro - Sistema de Estacionamiento</title>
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
                            <i class="bi bi-plus-circle me-2"></i>Nuevo Registro de Estacionamiento
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="vehiculo_id" class="form-label">Vehículo</label>
                                <select class="form-select" id="vehiculo_id" name="vehiculo_id" required>
                                    <option value="">Seleccione un vehículo</option>
                                    <?php foreach ($vehiculos as $vehiculo): ?>
                                    <option value="<?php echo $vehiculo['id']; ?>" data-tipo="<?php echo $vehiculo['tipo_vehiculo_id']; ?>">
                                        <?php echo htmlspecialchars($vehiculo['cliente_nombre'] . ' - ' . $vehiculo['placa'] . ' (' . $vehiculo['tipo_vehiculo'] . ')'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="espacio_id" class="form-label">Espacio de Estacionamiento</label>
                                <select class="form-select" id="espacio_id" name="espacio_id" required>
                                    <option value="">Seleccione un espacio</option>
                                    <?php foreach ($espacios as $espacio): ?>
                                    <option value="<?php echo $espacio['id']; ?>" <?php echo ($espacio_seleccionado && $espacio_seleccionado['id'] == $espacio['id']) ? 'selected' : ''; ?>>
                                        Espacio <?php echo $espacio['numero']; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="tipo_estadia" class="form-label">Tipo de Estadía</label>
                                <select class="form-select" id="tipo_estadia" name="tipo_estadia" required>
                                    <option value="diario">Diario</option>
                                    <option value="mensual">Mensual</option>
                                </select>
                            </div>
                            
                            <!-- Campos adicionales para estadía diaria -->
                            <div id="campos_diarios" style="display: none;">
                                <div class="mb-3">
                                    <label for="fecha_salida" class="form-label">Fecha de Salida</label>
                                    <input type="datetime-local" class="form-control" id="fecha_salida" name="fecha_salida">
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">Costo Calculado</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input type="text" class="form-control" id="costo_calculado" name="costo_calculado" readonly>
                                    </div>
                                    <small class="text-muted">El costo se calcula automáticamente según la tarifa diaria del tipo de vehículo</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="pago_inicial" class="form-label">Pago Inicial (Opcional)</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control" id="pago_inicial" name="pago_inicial" step="0.01" min="0" placeholder="0.00">
                                    </div>
                                    <small class="text-muted">Pago por adelantado o en el momento del ingreso</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="tipo_pago_inicial" class="form-label">Método de Pago</label>
                                    <select class="form-select" id="tipo_pago_inicial" name="tipo_pago_inicial">
                                        <option value="">Seleccione método de pago</option>
                                        <option value="efectivo">Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                        <option value="transferencia">Transferencia</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- Campo de pago inicial para estadía mensual -->
                            <div id="campos_mensuales" style="display: none;">
                                <div class="mb-3">
                                    <label for="pago_inicial_mensual" class="form-label">Pago Inicial (Opcional)</label>
                                    <div class="input-group">
                                        <span class="input-group-text">$</span>
                                        <input type="number" class="form-control" id="pago_inicial_mensual" name="pago_inicial_mensual" step="0.01" min="0" placeholder="0.00">
                                    </div>
                                    <small class="text-muted">Pago por adelantado o en el momento del ingreso</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="tipo_pago_inicial_mensual" class="form-label">Método de Pago</label>
                                    <select class="form-select" id="tipo_pago_inicial_mensual" name="tipo_pago_inicial_mensual">
                                        <option value="">Seleccione método de pago</option>
                                        <option value="efectivo">Efectivo</option>
                                        <option value="tarjeta">Tarjeta</option>
                                        <option value="transferencia">Transferencia</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-plus-circle me-2"></i>Registrar Estacionamiento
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Tarifas desde PHP
        const tarifas = <?php echo json_encode($tarifas); ?>;
        
        // Elementos del DOM
        const tipoEstadiaSelect = document.getElementById('tipo_estadia');
        const vehiculoSelect = document.getElementById('vehiculo_id');
        const camposDiarios = document.getElementById('campos_diarios');
        const camposMensuales = document.getElementById('campos_mensuales');
        const fechaSalida = document.getElementById('fecha_salida');
        const costoCalculado = document.getElementById('costo_calculado');
        
        // Función para mostrar/ocultar campos según tipo de estadía
        function toggleCamposEstadia() {
            if (tipoEstadiaSelect.value === 'diario') {
                camposDiarios.style.display = 'block';
                camposMensuales.style.display = 'none';
            } else if (tipoEstadiaSelect.value === 'mensual') {
                camposDiarios.style.display = 'none';
                camposMensuales.style.display = 'block';
            } else {
                camposDiarios.style.display = 'none';
                camposMensuales.style.display = 'none';
            }
        }
        
        // Función para calcular el costo
        function calcularCosto() {
            if (tipoEstadiaSelect.value === 'diario' && vehiculoSelect.value && fechaSalida.value) {
                const vehiculoOption = vehiculoSelect.options[vehiculoSelect.selectedIndex];
                const tipoVehiculoId = vehiculoOption.getAttribute('data-tipo');
                const tarifa = tarifas[tipoVehiculoId];
                
                if (tarifa) {
                    const fechaEntrada = new Date();
                    const fechaSalidaValue = new Date(fechaSalida.value);
                    const diferenciaMs = fechaSalidaValue - fechaEntrada;
                    const diferenciaDias = Math.ceil(diferenciaMs / (1000 * 60 * 60 * 24));
                    
                    if (diferenciaDias > 0) {
                        const costo = tarifa * diferenciaDias;
                        costoCalculado.value = costo.toFixed(2);
                    } else {
                        costoCalculado.value = tarifa.toFixed(2);
                    }
                } else {
                    costoCalculado.value = 'Tarifa no configurada';
                }
            }
        }
        
        // Event listeners
        tipoEstadiaSelect.addEventListener('change', toggleCamposEstadia);
        vehiculoSelect.addEventListener('change', calcularCosto);
        fechaSalida.addEventListener('change', calcularCosto);
        
        // Inicializar
        toggleCamposEstadia();
    </script>
</body>
</html>
<?php $conn->close(); ?> 