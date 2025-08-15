<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Obtener fecha de filtro (por defecto hoy)
$fecha_filtro = $_GET['fecha'] ?? date('Y-m-d');

// Validar y sanitizar formato de fecha
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_filtro) || !strtotime($fecha_filtro)) {
    $fecha_filtro = date('Y-m-d');
}

// Solo administradores pueden buscar en días anteriores
if ($_SESSION['user_role'] !== 'admin') {
    $fecha_filtro = date('Y-m-d');
} else {
    // Para administradores, verificar que no busquen fechas futuras
    if (strtotime($fecha_filtro) > strtotime(date('Y-m-d'))) {
        $fecha_filtro = date('Y-m-d');
    }
}

// Obtener pagos del día seleccionado
$sql_pagos = "SELECT p.*, 
    r.fecha_entrada, r.fecha_salida, r.tipo_estadia,
    v.placa, v.marca, v.modelo,
    c.nombre as cliente_nombre, c.telefono,
    e.numero as espacio_numero,
    tv.nombre as tipo_vehiculo
    FROM pagos p
    JOIN registros r ON p.registro_id = r.id
    JOIN vehiculos v ON r.vehiculo_id = v.id
    JOIN clientes c ON v.cliente_id = c.id
    JOIN espacios e ON r.espacio_id = e.id
    JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
    WHERE DATE(p.fecha) = ?
    ORDER BY p.fecha DESC";

$stmt = $conn->prepare($sql_pagos);
$stmt->bind_param("s", $fecha_filtro);
$stmt->execute();
$result_pagos = $stmt->get_result();
$pagos = $result_pagos->fetch_all(MYSQLI_ASSOC);

echo '<pre>';
print_r($pagos);
echo '</pre>';

// Calcular estadísticas del día
$sql_stats = "SELECT 
    COUNT(*) as total_pagos,
    COALESCE(SUM(monto), 0) as total_recaudado,
    COUNT(CASE WHEN tipo_pago = 'efectivo' THEN 1 END) as pagos_efectivo,
    COALESCE(SUM(CASE WHEN tipo_pago = 'efectivo' THEN monto ELSE 0 END), 0) as monto_efectivo,
    COUNT(CASE WHEN tipo_pago = 'tarjeta' THEN 1 END) as pagos_tarjeta,
    COALESCE(SUM(CASE WHEN tipo_pago = 'tarjeta' THEN monto ELSE 0 END), 0) as monto_tarjeta,
    COUNT(CASE WHEN tipo_pago = 'transferencia' THEN 1 END) as pagos_transferencia,
    COALESCE(SUM(CASE WHEN tipo_pago = 'transferencia' THEN monto ELSE 0 END), 0) as monto_transferencia
    FROM pagos 
    WHERE DATE(fecha) = ?";

$stmt_stats = $conn->prepare($sql_stats);
$stmt_stats->bind_param("s", $fecha_filtro);
$stmt_stats->execute();
$result_stats = $stmt_stats->get_result();
$stats = $result_stats->fetch_assoc();

// Obtener pagos por tipo de estadía
$sql_por_tipo = "SELECT 
    r.tipo_estadia,
    COUNT(*) as cantidad,
    SUM(p.monto) as total
    FROM pagos p
    JOIN registros r ON p.registro_id = r.id
    WHERE DATE(p.fecha) = ?
    GROUP BY r.tipo_estadia";

$stmt_tipo = $conn->prepare($sql_por_tipo);
$stmt_tipo->bind_param("s", $fecha_filtro);
$stmt_tipo->execute();
$result_tipo = $stmt_tipo->get_result();
$pagos_por_tipo = $result_tipo->fetch_all(MYSQLI_ASSOC);

// Obtener pagos por tipo de vehículo
$sql_por_vehiculo = "SELECT 
    tv.nombre as tipo_vehiculo,
    COUNT(*) as cantidad,
    SUM(p.monto) as total
    FROM pagos p
    JOIN registros r ON p.registro_id = r.id
    JOIN vehiculos v ON r.vehiculo_id = v.id
    JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
    WHERE DATE(p.fecha) = ?
    GROUP BY tv.id, tv.nombre
    ORDER BY total DESC";

$stmt_vehiculo = $conn->prepare($sql_por_vehiculo);
$stmt_vehiculo->bind_param("s", $fecha_filtro);
$stmt_vehiculo->execute();
$result_vehiculo = $stmt_vehiculo->get_result();
$pagos_por_vehiculo = $result_vehiculo->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte Diario de Pagos - Sistema de Estacionamiento</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .stats-card {
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .table-responsive {
            max-height: 600px;
            overflow-y: auto;
        }
    </style>
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container mt-4">
        <!-- Header con filtro de fecha -->
        <div class="row mb-4">
            <div class="col-md-8">
                <h2 class="mb-0">
                    <i class="bi bi-calendar-check me-2"></i>
                    Reporte Diario de Pagos
                </h2>
                <p class="text-muted mb-0">
                    <?php echo date('l, j \d\e F Y', strtotime($fecha_filtro)); ?>
                    <?php if ($_SESSION['user_role'] !== 'admin'): ?>
                        <span class="badge bg-info ms-2">Solo día actual</span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="col-md-4">
                <?php if ($_SESSION['user_role'] == 'admin'): ?>
                    <form class="d-flex" id="formFiltroFecha">
                        <input type="date" class="form-control me-2" name="fecha" id="inputFechaFiltro" value="<?php echo $fecha_filtro; ?>" max="<?php echo date('Y-m-d'); ?>">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search"></i>
                        </button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-info mb-0">
                        <i class="bi bi-info-circle me-2"></i>
                        <small>Solo administradores pueden consultar fechas anteriores</small>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Estadísticas principales -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h6 class="card-title">Total Pagos</h6>
                                <h3 class="mb-0"><?php echo $stats['total_pagos']; ?></h3>
                            </div>
                            <div class="align-self-center">
                                <i class="bi bi-receipt fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h6 class="card-title">Total Recaudado</h6>
                                <h3 class="mb-0">$<?php echo number_format($stats['total_recaudado'], 2); ?></h3>
                            </div>
                            <div class="align-self-center">
                                <i class="bi bi-cash-stack fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h6 class="card-title">Promedio por Pago</h6>
                                <h3 class="mb-0">
                                    <?php echo $stats['total_pagos'] > 0 ? '$' . number_format($stats['total_recaudado'] / $stats['total_pagos'], 2) : '$0.00'; ?>
                                </h3>
                            </div>
                            <div class="align-self-center">
                                <i class="bi bi-graph-up fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-dark stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h6 class="card-title">Hoy</h6>
                                <h3 class="mb-0"><?php echo date('d/m/Y'); ?></h3>
                            </div>
                            <div class="align-self-center">
                                <i class="bi bi-calendar-day fs-1"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Métodos de pago -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card border-success">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0"><i class="bi bi-cash me-2"></i>Efectivo</h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6">
                                <h4 class="text-success"><?php echo $stats['pagos_efectivo']; ?></h4>
                                <small class="text-muted">Pagos</small>
                            </div>
                            <div class="col-6">
                                <h4 class="text-success">$<?php echo number_format($stats['monto_efectivo'], 2); ?></h4>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-primary">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0"><i class="bi bi-credit-card me-2"></i>Tarjeta</h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6">
                                <h4 class="text-primary"><?php echo $stats['pagos_tarjeta']; ?></h4>
                                <small class="text-muted">Pagos</small>
                            </div>
                            <div class="col-6">
                                <h4 class="text-primary">$<?php echo number_format($stats['monto_tarjeta'], 2); ?></h4>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-info">
                    <div class="card-header bg-info text-white">
                        <h6 class="mb-0"><i class="bi bi-bank me-2"></i>Transferencia</h6>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-6">
                                <h4 class="text-info"><?php echo $stats['pagos_transferencia']; ?></h4>
                                <small class="text-muted">Pagos</small>
                            </div>
                            <div class="col-6">
                                <h4 class="text-info">$<?php echo number_format($stats['monto_transferencia'], 2); ?></h4>
                                <small class="text-muted">Total</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detalle de pagos -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-list-ul me-2"></i>Detalle de Pagos
                        </h5>
                        <div>
                            <button class="btn btn-outline-primary btn-sm" onclick="window.print()">
                                <i class="bi bi-printer me-1"></i>Imprimir
                            </button>
                            <button class="btn btn-outline-success btn-sm" onclick="exportarCSV()">
                                <i class="bi bi-download me-1"></i>Exportar CSV
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pagos)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-inbox fs-1 text-muted"></i>
                                <h5 class="text-muted mt-3">No hay pagos registrados para esta fecha</h5>
                                <p class="text-muted">Selecciona otra fecha para ver los pagos</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover" id="tablaPagos">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Hora</th>
                                            <th>Cliente</th>
                                            <th>Vehículo</th>
                                            <th>Espacio</th>
                                            <th>Tipo</th>
                                            <th>Método</th>
                                            <th>Monto</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pagos as $pago): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo date('H:i', strtotime($pago['fecha'])); ?></strong>
                                                <small class="text-muted d-block"><?php echo date('d/m/Y', strtotime($pago['fecha'])); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($pago['cliente_nombre']); ?></strong>
                                                <?php if ($pago['telefono']): ?>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($pago['telefono']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary"><?php echo htmlspecialchars($pago['placa']); ?></span>
                                                <small class="text-muted d-block">
                                                    <?php echo htmlspecialchars($pago['marca'] . ' ' . $pago['modelo']); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <span class="badge bg-info">Espacio <?php echo $pago['espacio_numero']; ?></span>
                                            </td>
                                            <td>
                                                <?php if ($pago['tipo_estadia'] == 'mensual'): ?>
                                                    <span class="badge bg-warning text-dark">Mensual</span>
                                                <?php else: ?>
                                                    <span class="badge bg-primary">Diario</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $iconos_metodo = [
                                                    'efectivo' => 'bi-cash text-success',
                                                    'tarjeta' => 'bi-credit-card text-primary',
                                                    'transferencia' => 'bi-bank text-info'
                                                ];
                                                $clases_badge = [
                                                    'efectivo' => 'bg-success',
                                                    'tarjeta' => 'bg-primary',
                                                    'transferencia' => 'bg-info'
                                                ];
                                                ?>
                                                <span class="badge <?php echo $clases_badge[$pago['tipo_pago']]; ?>">
                                                    <i class="bi <?php echo $iconos_metodo[$pago['tipo_pago']]; ?> me-1"></i>
                                                    <?php echo ucfirst($pago['tipo_pago']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <strong class="text-success">$<?php echo number_format($pago['monto'], 2); ?></strong>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-outline-info btn-sm" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#modalDetallePago"
                                                        data-pago='<?php echo json_encode($pago); ?>'>
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Resumen por tipo -->
        <?php if (!empty($pagos_por_tipo) || !empty($pagos_por_vehiculo)): ?>
        <div class="row mt-4">
            <?php if (!empty($pagos_por_tipo)): ?>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="bi bi-pie-chart me-2"></i>Pagos por Tipo de Estadía</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Tipo</th>
                                        <th>Cantidad</th>
                                        <th>Total</th>
                                        <th>%</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pagos_por_tipo as $tipo): ?>
                                    <tr>
                                        <td>
                                            <?php if ($tipo['tipo_estadia'] == 'mensual'): ?>
                                                <span class="badge bg-warning text-dark">Mensual</span>
                                            <?php else: ?>
                                                <span class="badge bg-primary">Diario</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $tipo['cantidad']; ?></td>
                                        <td>$<?php echo number_format($tipo['total'], 2); ?></td>
                                        <td><?php echo number_format(($tipo['total'] / $stats['total_recaudado']) * 100, 1); ?>%</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($pagos_por_vehiculo)): ?>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="bi bi-car-front me-2"></i>Pagos por Tipo de Vehículo</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Tipo</th>
                                        <th>Cantidad</th>
                                        <th>Total</th>
                                        <th>%</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pagos_por_vehiculo as $vehiculo): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($vehiculo['tipo_vehiculo']); ?></td>
                                        <td><?php echo $vehiculo['cantidad']; ?></td>
                                        <td>$<?php echo number_format($vehiculo['total'], 2); ?></td>
                                        <td><?php echo number_format(($vehiculo['total'] / $stats['total_recaudado']) * 100, 1); ?>%</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Modal de Detalle de Pago -->
    <div class="modal fade" id="modalDetallePago" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detalle del Pago</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modalDetallePagoBody">
                    <!-- Contenido dinámico -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        console.log('Script cargado'); // Log para saber si el script se ejecuta
        // Loader global
        let loader = document.createElement('div');
        loader.id = 'globalLoader';
        loader.style.position = 'fixed';
        loader.style.top = 0;
        loader.style.left = 0;
        loader.style.width = '100vw';
        loader.style.height = '100vh';
        loader.style.background = 'rgba(255,255,255,0.6)';
        loader.style.display = 'flex';
        loader.style.alignItems = 'center';
        loader.style.justifyContent = 'center';
        loader.style.zIndex = 2000;
        loader.innerHTML = '<div class="spinner-border text-primary" style="width: 4rem; height: 4rem;" role="status"><span class="visually-hidden">Cargando...</span></div>';
        function showLoader() { document.body.appendChild(loader); }
        function hideLoader() { if(document.getElementById('globalLoader')) document.body.removeChild(loader); }

        // Configurar modal de detalle de pago
        document.getElementById('modalDetallePago').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const pagoData = JSON.parse(button.getAttribute('data-pago'));
            
            const modalBody = document.getElementById('modalDetallePagoBody');
            modalBody.innerHTML = `
                <div class="row">
                    <div class="col-md-6">
                        <h6>Información del Cliente</h6>
                        <p><strong>Nombre:</strong> ${pagoData.cliente_nombre}</p>
                        <p><strong>Teléfono:</strong> ${pagoData.telefono || 'No registrado'}</p>
                        <p><strong>Vehículo:</strong> ${pagoData.placa}</p>
                        <p><strong>Marca/Modelo:</strong> ${pagoData.marca} ${pagoData.modelo}</p>
                        <p><strong>Tipo:</strong> ${pagoData.tipo_vehiculo}</p>
                    </div>
                    <div class="col-md-6">
                        <h6>Información del Pago</h6>
                        <p><strong>Fecha:</strong> ${new Date(pagoData.fecha).toLocaleString('es-ES')}</p>
                        <p><strong>Monto:</strong> $${parseFloat(pagoData.monto).toFixed(2)}</p>
                        <p><strong>Método:</strong> ${pagoData.tipo_pago.charAt(0).toUpperCase() + pagoData.tipo_pago.slice(1)}</p>
                        <p><strong>Espacio:</strong> ${pagoData.espacio_numero}</p>
                        <p><strong>Tipo de Estadía:</strong> ${pagoData.tipo_estadia.charAt(0).toUpperCase() + pagoData.tipo_estadia.slice(1)}</p>
                    </div>
                </div>
            `;
        });

        // Función para exportar a CSV
        function exportarCSV() {
            const tabla = document.getElementById('tablaPagos');
            const filas = tabla.querySelectorAll('tbody tr');
            let csv = 'Hora,Cliente,Vehículo,Espacio,Tipo,Método,Monto\n';
            
            filas.forEach(fila => {
                const celdas = fila.querySelectorAll('td');
                const hora = celdas[0].textContent.trim().split('\n')[0];
                const cliente = celdas[1].textContent.trim().split('\n')[0];
                const vehiculo = celdas[2].textContent.trim().split('\n')[0];
                const espacio = celdas[3].textContent.trim();
                const tipo = celdas[4].textContent.trim();
                const metodo = celdas[5].textContent.trim();
                const monto = celdas[6].textContent.trim();
                
                csv += `"${hora}","${cliente}","${vehiculo}","${espacio}","${tipo}","${metodo}","${monto}"\n`;
            });
            
            const fechaInput = document.querySelector('input[name="fecha"]');
            const fecha = fechaInput ? fechaInput.value : '<?php echo date('Y-m-d'); ?>';
            
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            const url = URL.createObjectURL(blob);
            link.setAttribute('href', url);
            link.setAttribute('download', `reporte_pagos_${fecha}.csv`);
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }

        // AJAX para filtro de fecha (solo admin)
        <?php if ($_SESSION['user_role'] == 'admin'): ?>
        document.getElementById('formFiltroFecha').addEventListener('submit', function(e) {
            console.log('Submit del filtro de fecha'); // Log para saber si el evento submit se dispara
            e.preventDefault(); // Prevenir recarga
            const fecha = document.getElementById('inputFechaFiltro').value;
            if (fecha) {
                actualizarReporte(fecha);
            } else {
                alert('Selecciona una fecha válida');
            }
        });
        document.getElementById('inputFechaFiltro').addEventListener('change', function() {
            actualizarReporte(this.value);
        });

        function actualizarReporte(fecha) {
            showLoader();
            fetch('/estacionamiento/api/reporte_diario.php?fecha=' + fecha)
                .then(res => {
                    console.log('Status:', res.status);
                    return res.text(); // Usamos text para ver la respuesta cruda
                })
                .then(text => {
                    console.log('Respuesta cruda:', text);
                    let data;
                    try {
                        data = JSON.parse(text);
                    } catch (e) {
                        console.error('Error al parsear JSON:', e);
                        alert('La respuesta no es JSON válido');
                        hideLoader();
                        return;
                    }
                    console.log('Respuesta parseada:', data);
                    console.log('Datos de estadísticas:', data.stats);
                    console.log('Monto efectivo:', data.stats.monto_efectivo);
                    console.log('Monto transferencia:', data.stats.monto_transferencia);
                    // Actualizar estadísticas
                    const totalPagosElem = document.querySelector('.stats-card.bg-primary h3');
                    if (totalPagosElem) totalPagosElem.textContent = data.stats.total_pagos;
                    const totalRecaudadoElem = document.querySelector('.stats-card.bg-success h3');
                    if (totalRecaudadoElem) {
                        let monto = parseFloat(data.stats.total_recaudado);
                        totalRecaudadoElem.textContent = '$' + monto.toLocaleString('es-MX', {minimumFractionDigits:2});
                    }
                    const promedioElem = document.querySelector('.stats-card.bg-info h3');
                    if (promedioElem) promedioElem.textContent = (data.stats.total_pagos > 0 ? '$' + (parseFloat(data.stats.total_recaudado)/data.stats.total_pagos).toFixed(2) : '$0.00');
                    const hoyElem = document.querySelector('.stats-card.bg-warning h3');
                    if (hoyElem) hoyElem.textContent = new Date(data.fecha).toLocaleDateString('es-MX');

                    // Métodos de pago
                    // Efectivo
                    const h4sEfectivo = document.querySelectorAll('.card.border-success h4.text-success');
                    if (h4sEfectivo.length > 1) {
                        h4sEfectivo[0].textContent = data.stats.pagos_efectivo;
                        let monto = parseFloat(data.stats.monto_efectivo);
                        h4sEfectivo[1].textContent = '$' + monto.toLocaleString('es-MX', {minimumFractionDigits:2});
                    }
                    // Tarjeta
                    const h4sTarjeta = document.querySelectorAll('.card.border-primary h4.text-primary');
                    if (h4sTarjeta.length > 1) {
                        h4sTarjeta[0].textContent = data.stats.pagos_tarjeta;
                        let monto = parseFloat(data.stats.monto_tarjeta);
                        h4sTarjeta[1].textContent = '$' + monto.toLocaleString('es-MX', {minimumFractionDigits:2});
                    }
                    // Transferencia
                    const h4sTransf = document.querySelectorAll('.card.border-info h4.text-info');
                    if (h4sTransf.length > 1) {
                        h4sTransf[0].textContent = data.stats.pagos_transferencia;
                        let monto = parseFloat(data.stats.monto_transferencia);
                        h4sTransf[1].textContent = '$' + monto.toLocaleString('es-MX', {minimumFractionDigits:2});
                    }

                    // Actualizar tabla de pagos
                    const tbody = document.querySelector('#tablaPagos tbody');
                    const tablaPagosCardBody = document.querySelector('#tablaPagos')?.closest('.card-body');
                    // Eliminar mensaje previo si existe
                    let alertaNoPagos = document.getElementById('alertaNoPagos');
                    if (alertaNoPagos) alertaNoPagos.remove();
                    if (tbody) {
                        tbody.innerHTML = '';
                        if (data.pagos.length === 0) {
                            // Mensaje visual arriba de la tabla
                            if (tablaPagosCardBody) {
                                const alerta = document.createElement('div');
                                alerta.className = 'alert alert-info text-center';
                                alerta.id = 'alertaNoPagos';
                                alerta.innerHTML = '<i class="bi bi-info-circle me-2"></i>No hay pagos registrados para esta fecha. Selecciona otra fecha para ver los pagos.';
                                tablaPagosCardBody.prepend(alerta);
                            }
                            tbody.innerHTML = `<tr><td colspan=\"8\" class=\"text-center py-5\"><i class=\"bi bi-inbox fs-1 text-muted\"></i><h5 class=\"text-muted mt-3\">No hay pagos registrados para esta fecha</h5><p class=\"text-muted\">Selecciona otra fecha para ver los pagos</p></td></tr>`;
                        } else {
                            data.pagos.forEach(pago => {
                                tbody.innerHTML += `
                                    <tr>
                                        <td><strong>${new Date(pago.fecha).toLocaleTimeString('es-MX', {hour:'2-digit',minute:'2-digit'})}</strong><small class="text-muted d-block">${new Date(pago.fecha).toLocaleDateString('es-MX')}</small></td>
                                        <td><strong>${pago.cliente_nombre}</strong>${pago.telefono ? `<small class="text-muted d-block">${pago.telefono}</small>` : ''}</td>
                                        <td><span class="badge bg-secondary">${pago.placa}</span><small class="text-muted d-block">${pago.marca} ${pago.modelo}</small></td>
                                        <td><span class="badge bg-info">Espacio ${pago.espacio_numero}</span></td>
                                        <td>${pago.tipo_estadia === 'mensual' ? '<span class="badge bg-warning text-dark">Mensual</span>' : '<span class="badge bg-primary">Diario</span>'}</td>
                                        <td><span class="badge ${pago.tipo_pago === 'efectivo' ? 'bg-success' : pago.tipo_pago === 'tarjeta' ? 'bg-primary' : 'bg-info'}"><i class="bi ${pago.tipo_pago === 'efectivo' ? 'bi-cash text-success' : pago.tipo_pago === 'tarjeta' ? 'bi-credit-card text-primary' : 'bi-bank text-info'} me-1"></i>${pago.tipo_pago.charAt(0).toUpperCase() + pago.tipo_pago.slice(1)}</span></td>
                                        <td><strong class="text-success">$${parseFloat(pago.monto).toFixed(2)}</strong></td>
                                        <td><button type="button" class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#modalDetallePago" data-pago='${JSON.stringify(pago)}'><i class="bi bi-eye"></i></button></td>
                                    </tr>
                                `;
                            });
                        }
                    }

                    // Actualizar resumen por tipo de estadía
                    const tbodyTipo = document.querySelector('.card-header i.bi-pie-chart')?.closest('.card')?.querySelector('tbody');
                    if (tbodyTipo) {
                        tbodyTipo.innerHTML = '';
                        data.pagos_por_tipo.forEach(tipo => {
                            tbodyTipo.innerHTML += `
                                <tr>
                                    <td>${tipo.tipo_estadia === 'mensual' ? '<span class="badge bg-warning text-dark">Mensual</span>' : '<span class="badge bg-primary">Diario</span>'}</td>
                                    <td>${tipo.cantidad}</td>
                                    <td>$${parseFloat(tipo.total).toFixed(2)}</td>
                                    <td>${data.stats.total_recaudado > 0 ? ((tipo.total / data.stats.total_recaudado) * 100).toFixed(1) : '0.0'}%</td>
                                </tr>
                            `;
                        });
                    }

                    // Actualizar resumen por tipo de vehículo
                    const tbodyVehiculo = document.querySelector('.bi-car-front')?.closest('.card')?.querySelector('tbody');
                    if (tbodyVehiculo) {
                        tbodyVehiculo.innerHTML = '';
                        data.pagos_por_vehiculo.forEach(vehiculo => {
                            tbodyVehiculo.innerHTML += `
                                <tr>
                                    <td>${vehiculo.tipo_vehiculo}</td>
                                    <td>${vehiculo.cantidad}</td>
                                    <td>$${parseFloat(vehiculo.total).toFixed(2)}</td>
                                    <td>${data.stats.total_recaudado > 0 ? ((vehiculo.total / data.stats.total_recaudado) * 100).toFixed(1) : '0.0'}%</td>
                                </tr>
                            `;
                        });
                    }

                    // Actualizar gráfica de métodos de pago
                })
                .catch(err => {
                    console.error('Error AJAX:', err);
                    alert('Error al cargar el reporte.');
                })
                .finally(() => {
                    hideLoader();
                });
        }
        <?php endif; ?>

        // Prevenir que operadores cambien la fecha manualmente
        <?php if ($_SESSION['user_role'] !== 'admin'): ?>
        document.addEventListener('DOMContentLoaded', function() {
            // Remover cualquier parámetro de fecha de la URL si no es admin
            if (window.location.search.includes('fecha=')) {
                const url = new URL(window.location);
                url.searchParams.delete('fecha');
                window.history.replaceState({}, '', url);
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>
<?php $conn->close(); ?> 