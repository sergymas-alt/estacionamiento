<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Procesar nuevo pago
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $registro_id = $_POST['registro_id'];
    $monto = $_POST['monto'];
    $tipo_pago = $_POST['tipo_pago'];
    
    // Iniciar transacción
    $conn->begin_transaction();
    
    try {
        // Actualizar el registro con el pago
        $stmt = $conn->prepare("UPDATE registros SET pago = COALESCE(pago, 0) + ? WHERE id = ?");
        $stmt->bind_param("di", $monto, $registro_id);
        $stmt->execute();
        
        // Registrar el pago en la tabla de pagos
        $stmt = $conn->prepare("INSERT INTO pagos (registro_id, monto, tipo_pago, fecha) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("ids", $registro_id, $monto, $tipo_pago);
        $stmt->execute();
        
        $conn->commit();
        $mensaje = "Pago registrado exitosamente";
        $tipo_mensaje = "success";
    } catch (Exception $e) {
        $conn->rollback();
        $mensaje = "Error al registrar el pago: " . $e->getMessage();
        $tipo_mensaje = "danger";
    }
}

// Obtener clientes mensuales activos
$sql_clientes_mensuales = "SELECT 
    c.id as cliente_id,
    c.nombre as cliente_nombre,
    c.email,
    c.telefono,
    v.id as vehiculo_id,
    v.placa,
    v.marca,
    v.modelo,
    tv.nombre as tipo_vehiculo,
    r.id as registro_id,
    r.fecha_entrada,
    r.pago,
    t.precio as tarifa_mensual,
    e.numero as espacio_numero
    FROM clientes c
    JOIN vehiculos v ON c.id = v.cliente_id
    JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
    JOIN registros r ON v.id = r.vehiculo_id AND r.estado = 'activo'
    JOIN espacios e ON r.espacio_id = e.id
    JOIN tarifas t ON v.tipo_vehiculo_id = t.tipo_vehiculo_id AND r.tipo_estadia = t.tipo_estadia
    WHERE r.tipo_estadia = 'mensual'
    ORDER BY c.nombre, v.placa";

$result_clientes = $conn->query($sql_clientes_mensuales);
if (!$result_clientes) {
    die("Error en la consulta de clientes mensuales: " . $conn->error);
}
$clientes_mensuales = $result_clientes->fetch_all(MYSQLI_ASSOC);

// Calcular deudas usando las funciones PHP
foreach ($clientes_mensuales as &$cliente) {
    $cliente['deuda'] = calcularDeudaMensual($cliente['fecha_entrada'], $cliente['tarifa_mensual'], $cliente['pago']);
}

// Obtener estadísticas
$total_clientes = count($clientes_mensuales);
$clientes_con_deuda = 0;
$total_deuda = 0;
$total_pagado = 0;

foreach ($clientes_mensuales as $cliente) {
    if ($cliente['deuda'] > 0) {
        $clientes_con_deuda++;
        $total_deuda += $cliente['deuda'];
    }
    $total_pagado += $cliente['pago'] ?: 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes Mensuales - Sistema de Estacionamiento</title>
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

        <!-- Estadísticas -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Clientes</h6>
                        <h2 class="mb-0"><?php echo $total_clientes; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <h6 class="card-title">Con Deuda</h6>
                        <h2 class="mb-0"><?php echo $clientes_con_deuda; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Deuda</h6>
                        <h2 class="mb-0">$<?php echo number_format($total_deuda, 2); ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Pagado</h6>
                        <h2 class="mb-0">$<?php echo number_format($total_pagado, 2); ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lista de Clientes Mensuales -->
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="bi bi-people-fill me-2"></i>Clientes Mensuales
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Cliente</th>
                                <th>Contacto</th>
                                <th>Vehículo</th>
                                <th>Espacio</th>
                                <th>Entrada</th>
                                <th>Tarifa Mensual</th>
                                <th>Pagado</th>
                                <th>Deuda</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clientes_mensuales as $cliente): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($cliente['cliente_nombre']); ?></strong>
                                </td>
                                <td>
                                    <?php if ($cliente['telefono']): ?>
                                        <small class="text-muted d-block"><?php echo htmlspecialchars($cliente['telefono']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($cliente['placa']); ?>
                                    <small class="text-muted d-block">
                                        <?php echo htmlspecialchars($cliente['marca']); ?>
                                    </small>
                                </td>
                                <td>Espacio <?php echo $cliente['espacio_numero']; ?></td>
                                <td><?php echo date('d/m/Y H:i', strtotime($cliente['fecha_entrada'])); ?></td>
                                <td>$<?php echo number_format($cliente['tarifa_mensual'], 2); ?></td>
                                <td>
                                    <?php if ($cliente['pago']): ?>
                                        $<?php echo number_format($cliente['pago'], 2); ?>
                                    <?php else: ?>
                                        <span class="text-muted">$0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cliente['deuda'] > 0): ?>
                                        <span class="badge bg-danger">$<?php echo number_format($cliente['deuda'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Pagado</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cliente['deuda'] > 0): ?>
                                        <span class="badge bg-warning">Pendiente</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Al día</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cliente['deuda'] > 0): ?>
                                        <button type="button" class="btn btn-primary btn-sm" 
                                                data-bs-toggle="modal" 
                                                data-bs-target="#modalPago"
                                                data-registro-id="<?php echo $cliente['registro_id']; ?>"
                                                data-cliente="<?php echo htmlspecialchars($cliente['cliente_nombre']); ?>"
                                                data-vehiculo="<?php echo htmlspecialchars($cliente['placa']); ?>"
                                                data-costo="<?php echo $cliente['tarifa_mensual']; ?>"
                                                data-pagado="<?php echo $cliente['pago'] ?: 0; ?>"
                                                data-deuda="<?php echo $cliente['deuda']; ?>"
                                                data-tipo-estadia="mensual">
                                            <i class="bi bi-cash"></i> Pagar
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted">Sin deuda</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Pago -->
    <div class="modal fade" id="modalPago" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Registrar Pago Mensual</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="formPago">
                        <input type="hidden" name="registro_id" id="registro_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Cliente</label>
                            <input type="text" class="form-control" id="cliente" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Vehículo</label>
                            <input type="text" class="form-control" id="vehiculo" readonly>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col">
                                <label class="form-label">Tarifa Mensual</label>
                                <input type="text" class="form-control" id="costo" readonly>
                            </div>
                            <div class="col">
                                <label class="form-label">Pagado</label>
                                <input type="text" class="form-control" id="pagado" readonly>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Deuda Pendiente</label>
                            <input type="text" class="form-control" id="deuda" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label for="monto" class="form-label">Monto a Pagar</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="monto" name="monto" step="0.01" min="0" required>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="tipo_pago" class="form-label">Método de Pago</label>
                            <select class="form-select" id="tipo_pago" name="tipo_pago" required>
                                <option value="efectivo">Efectivo</option>
                                <option value="tarjeta">Tarjeta</option>
                                <option value="transferencia">Transferencia</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" form="formPago" class="btn btn-primary">Registrar Pago</button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Configurar modal de pago
        document.getElementById('modalPago').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const registroId = button.getAttribute('data-registro-id');
            const cliente = button.getAttribute('data-cliente');
            const vehiculo = button.getAttribute('data-vehiculo');
            const costo = button.getAttribute('data-costo');
            const pagado = button.getAttribute('data-pagado');
            const deuda = button.getAttribute('data-deuda');
            const tipoEstadia = button.getAttribute('data-tipo-estadia');
            
            document.getElementById('registro_id').value = registroId;
            document.getElementById('cliente').value = cliente;
            document.getElementById('vehiculo').value = vehiculo;
            document.getElementById('costo').value = '$' + parseFloat(costo).toFixed(2);
            document.getElementById('pagado').value = '$' + parseFloat(pagado).toFixed(2);
            document.getElementById('deuda').value = '$' + parseFloat(deuda).toFixed(2);
            
            // Establecer el monto máximo a pagar
            document.getElementById('monto').max = deuda;
            document.getElementById('monto').value = deuda;
        });
    </script>
</body>
</html>
<?php $conn->close(); ?> 