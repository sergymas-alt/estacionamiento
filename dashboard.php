<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Limpiar inconsistencias en estados de espacios
$sql_limpieza = "UPDATE espacios e 
                 SET estado = 'libre' 
                 WHERE e.estado = 'ocupado' 
                 AND NOT EXISTS (
                     SELECT 1 FROM registros r 
                     WHERE r.espacio_id = e.id 
                     AND r.estado = 'activo'
                 )";
$conn->query($sql_limpieza);

// Obtener estadísticas
$sql_stats = "SELECT 
    (SELECT COUNT(*) FROM espacios) as total_espacios,
    (SELECT COUNT(*) FROM espacios WHERE estado = 'libre') as espacios_libres,
    (SELECT COUNT(*) FROM espacios WHERE estado = 'ocupado') as espacios_ocupados,
    (SELECT COUNT(*) FROM tarifas) as total_tarifas";

// Obtener estadísticas de pagos del día
$sql_pagos_hoy = "SELECT 
    COUNT(*) as pagos_hoy,
    SUM(monto) as recaudado_hoy
    FROM pagos 
    WHERE DATE(fecha) = CURDATE()";

$result_pagos_hoy = $conn->query($sql_pagos_hoy);
$pagos_hoy = $result_pagos_hoy->fetch_assoc();

$result_stats = $conn->query($sql_stats);
if (!$result_stats) {
    die("Error en la consulta de estadísticas: " . $conn->error);
}
$stats = $result_stats->fetch_assoc();

// Obtener espacios y sus registros
    // Actualizar la sentencia SQL para usar tabla de control de pagos mensuales
    $sql_espacios = "SELECT e.*, 
        r.id as registro_id, r.estado as registro_estado, r.fecha_entrada, r.fecha_salida, r.costo, r.pago,
        r.tipo_estadia,
        v.placa, v.marca, v.modelo,
        c.nombre as cliente_nombre,
        tv.nombre as tipo_vehiculo,
        t.precio as tarifa_costo,
        ultimo_pago.mes as mes_ultimo_pago,
        ultimo_pago.fecha_pago as fecha_ultimo_pago,
        ultimo_pago.valor_mes as monto_ultimo_pago
        FROM espacios e
        LEFT JOIN (
            SELECT r.* 
            FROM registros r 
            WHERE r.estado = 'activo' 
            AND r.id = (
                SELECT MAX(r2.id) 
                FROM registros r2 
                WHERE r2.espacio_id = r.espacio_id 
                AND r2.estado = 'activo'
            )
        ) r ON e.id = r.espacio_id
        LEFT JOIN vehiculos v ON r.vehiculo_id = v.id
        LEFT JOIN clientes c ON v.cliente_id = c.id
        LEFT JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
        LEFT JOIN tarifas t ON v.tipo_vehiculo_id = t.tipo_vehiculo_id AND r.tipo_estadia = t.tipo_estadia
        LEFT JOIN (
            SELECT pm.registro_id, pm.mes, pm.fecha_pago, pm.valor_mes
            FROM pagos_mensuales pm
            INNER JOIN (
                SELECT registro_id, MAX(mes) as max_mes
                FROM pagos_mensuales
                GROUP BY registro_id
            ) pmm ON pm.registro_id = pmm.registro_id AND pm.mes = pmm.max_mes
        ) ultimo_pago ON r.id = ultimo_pago.registro_id
        ORDER BY CAST(e.numero AS UNSIGNED)";

$result_espacios = $conn->query($sql_espacios);
if (!$result_espacios) {
    die("Error en la consulta de espacios: " . $conn->error);
}
$espacios = $result_espacios->fetch_all(MYSQLI_ASSOC);

// Calcular deudas usando las funciones PHP
foreach ($espacios as &$espacio) {
    if ($espacio['estado'] == 'ocupado') {
        if ($espacio['tipo_estadia'] == 'mensual') {
            $espacio['deuda'] = calcularDeudaMensual($espacio['fecha_entrada'], $espacio['tarifa_costo'], $espacio['pago']);
        } else {
            // Para estadías diarias
            if ($espacio['costo'] !== null) {
                $espacio['deuda'] = max(0, $espacio['costo'] - ($espacio['pago'] ?: 0));
            } else {
                $espacio['deuda'] = 0;
            }
        }
    } else {
        $espacio['deuda'] = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistema de Estacionamiento</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container mt-4">
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total de Espacios</h6>
                        <h2 class="mb-0"><?php echo $stats['total_espacios']; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title">Espacios Libres</h6>
                        <h2 class="mb-0"><?php echo $stats['espacios_libres']; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <h6 class="card-title">Ocupados</h6>
                        <h2 class="mb-0"><?php echo $stats['espacios_ocupados']; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h6 class="card-title">Tipo de Tarifas</h6>
                        <h2 class="mb-0"><?php echo $stats['total_tarifas']; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title">Pagos Hoy</h6>
                        <h2 class="mb-0"><?php echo $pagos_hoy['pagos_hoy'] ?: 0; ?></h2>
                        <small class="text-white-50">$<?php echo number_format($pagos_hoy['recaudado_hoy'] ?: 0, 2); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card bg-warning text-dark">
                    <div class="card-body">
                        <h6 class="card-title">Promedio</h6>
                        <h2 class="mb-0">
                            <?php echo $pagos_hoy['pagos_hoy'] > 0 ? '$' . number_format($pagos_hoy['recaudado_hoy'] / $pagos_hoy['pagos_hoy'], 2) : '$0.00'; ?>
                        </h2>
                        <small class="text-muted">Por pago</small>
                    </div>
                </div>
            </div>
        </div>

        <hr class="my-4 border-2 border-secondary">

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-p-square me-2"></i>Estado de Espacios
                        </h5>
                        <div>
                            <button id="btnFiltrarDisponibles" class="btn btn-dark btn-sm me-2 text-white fw-bold shadow" type="button">
                                <i class="bi bi-filter"></i> Ver solo disponibles
                            </button>
                            <a href="reporte_diario.php" class="btn btn-success btn-sm me-2">
                                <i class="bi bi-calendar-check me-2"></i>Reporte Diario
                            </a>
                            <a href="nuevo_registro.php" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-circle me-2"></i>Nuevo Registro
                            </a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Espacio</th>
                                        <th>Estado</th>
                                        <th>Vehículo</th>
                                        <th>Cliente</th>
                                        <th>Entrada</th>
                                        <th>Tipo</th>
                                        <th>Costo</th>
                                        <th>Pagado</th>
                                        <th>Deuda</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($espacios as $espacio): ?>
                                    <tr class="<?php echo ($espacio['numero'] <= 4 || $espacio['numero'] >= 28) ? 'table-secondary' : ''; ?> <?php echo ($espacio['numero'] == 4 || $espacio['numero'] == 8 || $espacio['numero'] == 13 || $espacio['numero'] == 18 || $espacio['numero'] == 27) ? 'border-bottom border-dark' : ''; ?>">
                                        <td>Espacio <?php echo $espacio['numero']; ?></td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'libre'): ?>
                                                <span class="badge bg-success">Libre</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Ocupado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php echo htmlspecialchars($espacio['placa']); ?>
                                                <small class="text-muted d-block">
                                                    <?php echo htmlspecialchars($espacio['marca'] . ' ' . $espacio['modelo']); ?>
                                                </small>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php echo htmlspecialchars($espacio['cliente_nombre']); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php echo date('d/m H:i', strtotime($espacio['fecha_entrada'])); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php echo ucfirst($espacio['tipo_estadia']); ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php if ($espacio['tipo_estadia'] == 'mensual'): ?>
                                                    $<?php echo number_format($espacio['tarifa_costo'], 2); ?>
                                                <?php else: ?>
                                                    <?php if ($espacio['costo']): ?>
                                                        $<?php echo number_format($espacio['costo'], 2); ?>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
<?php if ($espacio['pago'] > 0 && $espacio['fecha_ultimo_pago']): ?>
    <?php 
    $fecha_ultimo_pago = new DateTime($espacio['fecha_ultimo_pago']);
    $hoy = new DateTime();
    $es_mismo_mes = $fecha_ultimo_pago->format('Y-m') === $hoy->format('Y-m');
    ?>
    <?php if ($es_mismo_mes): ?>
        $<?php echo number_format($espacio['monto_ultimo_pago'], 2); ?>
    <?php else: ?>
        <span class="text-muted">-</span>
    <?php endif; ?>
<?php else: ?>
    <span class="text-muted">-</span>
<?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php if ($espacio['deuda'] > 0): ?>
                                                    <span class="text-danger fw-bold">$<?php echo number_format($espacio['deuda'], 2); ?></span>
                                                <?php else: ?>
                                                    <span class="text-success">$0.00</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($espacio['estado'] == 'ocupado'): ?>
                                                <?php if ($espacio['deuda'] > 0): ?>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-warning btn-sm" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#modalPago"
                                                                data-registro-id="<?php echo $espacio['registro_id']; ?>"
                                                                data-cliente="<?php echo htmlspecialchars($espacio['cliente_nombre']); ?>"
                                                                data-vehiculo="<?php echo htmlspecialchars($espacio['placa']); ?>"
                                                                data-costo="<?php echo $espacio['tipo_estadia'] == 'mensual' ? $espacio['tarifa_costo'] : $espacio['costo']; ?>"
                                                                data-pagado="<?php echo $espacio['pago'] ?: 0; ?>"
                                                                data-deuda="<?php echo $espacio['deuda']; ?>"
                                                                data-tipo-estadia="<?php echo $espacio['tipo_estadia']; ?>">
                                                            <i class="bi bi-cash"></i>
                                                        </button>
                                                        <a href="finalizar_registro.php?id=<?php echo $espacio['registro_id']; ?>" 
                                                           class="btn btn-danger btn-sm">
                                                            <i class="bi bi-check-circle"></i>
                                                        </a>
                                                        <button type="button" class="btn btn-info btn-sm" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#modalEditarEstadia"
                                                                data-registro-id="<?php echo $espacio['registro_id']; ?>"
                                                                data-tipo-estadia="<?php echo $espacio['tipo_estadia']; ?>">
                                                            <i class="bi bi-pencil-square"></i>
                                                        </button>
                                                    </div>
                                                <?php else: ?>
                                                    <a href="finalizar_registro.php?id=<?php echo $espacio['registro_id']; ?>" 
                                                       class="btn btn-warning btn-sm">
                                                        <i class="bi bi-check-circle"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-info btn-sm" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#modalEditarEstadia"
                                                            data-registro-id="<?php echo $espacio['registro_id']; ?>"
                                                            data-tipo-estadia="<?php echo $espacio['tipo_estadia']; ?>">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <a href="nuevo_registro.php?espacio=<?php echo $espacio['id']; ?>" 
                                                   class="btn btn-success btn-sm">
                                                    <i class="bi bi-plus-circle"></i>
                                                </a>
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
        </div>
    </div>

    <!-- Modal de Pago -->
    <div class="modal fade" id="modalPago" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Registrar Pago</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="pagos.php" id="formPago">
                        <input type="hidden" name="registro_id" id="registro_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Cliente</label>
                            <input type="text" class="form-control" id="cliente" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Vehículo</label>
                            <input type="text" class="form-control" id="vehiculo" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Tipo de Estadía</label>
                            <input type="text" class="form-control" id="tipo_estadia" readonly>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col">
                                <label class="form-label">Costo Total</label>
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

   <!-- Modal Editar Tipo de Estadía -->
<div class="modal fade" id="modalEditarEstadia" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Editar Tipo de Estadía ppp</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="editar_estadia.php" id="formEditarEstadia">
                <!-- Agregar input hidden con la fecha de salida actual -->
                <input type="hidden" name="fecha_salida_actual" value="<?php echo date('Y-m-d'); ?>">

                 <input type="hidden" name="registro_id" id="editar_registro_id">

                <div class="modal-body">
                    <label for="editar_tipo_estadia" class="form-label">Tipo de Estadía</label>
                    <select class="form-select" id="editar_tipo_estadia" name="tipo_estadia" required>
                        <option value="diario">Diario</option>
                        <option value="mensual">Mensual</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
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
            document.getElementById('tipo_estadia').value = tipoEstadia.charAt(0).toUpperCase() + tipoEstadia.slice(1);
            document.getElementById('costo').value = '$' + parseFloat(costo).toFixed(2);
            document.getElementById('pagado').value = '$' + parseFloat(pagado).toFixed(2);
            document.getElementById('deuda').value = '$' + parseFloat(deuda).toFixed(2);
            
            // Establecer el monto máximo a pagar
            document.getElementById('monto').max = deuda;
            document.getElementById('monto').value = deuda;
        });

        // Configurar modal de editar estadía
        document.getElementById('modalEditarEstadia').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const registroId = button.getAttribute('data-registro-id');
            const tipoEstadia = button.getAttribute('data-tipo-estadia');
            document.getElementById('editar_registro_id').value = registroId;
            document.getElementById('editar_tipo_estadia').value = tipoEstadia;
        });

        // Filtro de espacios disponibles
        const btnFiltrar = document.getElementById('btnFiltrarDisponibles');
        let mostrandoSoloDisponibles = false;
        btnFiltrar.addEventListener('click', function() {
            const filas = document.querySelectorAll('table tbody tr');
            mostrandoSoloDisponibles = !mostrandoSoloDisponibles;
            if (mostrandoSoloDisponibles) {
                btnFiltrar.innerHTML = '<i class="bi bi-x-circle"></i> Ver todos';
                btnFiltrar.classList.remove('btn-dark');
                btnFiltrar.classList.add('btn-secondary');
                filas.forEach(fila => {
                    const estado = fila.querySelector('td:nth-child(2) .badge');
                    if (!estado || !estado.classList.contains('bg-success')) {
                        fila.style.display = 'none';
                    } else {
                        fila.style.display = '';
                    }
                });
            } else {
                btnFiltrar.innerHTML = '<i class="bi bi-filter"></i> Ver solo disponibles';
                btnFiltrar.classList.remove('btn-secondary');
                btnFiltrar.classList.add('btn-dark');
                filas.forEach(fila => {
                    fila.style.display = '';
                });
            }
        });
    </script>
</body>
</html>
<?php $conn->close(); ?> 