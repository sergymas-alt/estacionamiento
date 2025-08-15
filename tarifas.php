<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'admin') {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Procesar creación/actualización de tarifa
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tipo_vehiculo_id = $_POST['tipo_vehiculo_id'];
    $tipo_estadia = $_POST['tipo_estadia'];
    $precio = $_POST['precio'];
    
    // Verificar si ya existe una tarifa para este tipo y estadía
    $stmt = $conn->prepare("SELECT id FROM tarifas WHERE tipo_vehiculo_id = ? AND tipo_estadia = ?");
    $stmt->bind_param("is", $tipo_vehiculo_id, $tipo_estadia);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Actualizar tarifa existente
        $tarifa = $result->fetch_assoc();
        $stmt = $conn->prepare("UPDATE tarifas SET precio = ? WHERE id = ?");
        $stmt->bind_param("di", $precio, $tarifa['id']);
        
        if ($stmt->execute()) {
            $mensaje = "Tarifa actualizada exitosamente";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Error al actualizar la tarifa";
            $tipo_mensaje = "danger";
        }
    } else {
        // Crear nueva tarifa
        $stmt = $conn->prepare("INSERT INTO tarifas (tipo_vehiculo_id, tipo_estadia, precio) VALUES (?, ?, ?)");
        $stmt->bind_param("isd", $tipo_vehiculo_id, $tipo_estadia, $precio);
        
        if ($stmt->execute()) {
            $mensaje = "Tarifa creada exitosamente";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Error al crear la tarifa";
            $tipo_mensaje = "danger";
        }
    }
}

// Obtener tipos de vehículo
$sql_tipos = "SELECT * FROM tipos_vehiculo ORDER BY nombre";
$result_tipos = $conn->query($sql_tipos);
$tipos_vehiculo = $result_tipos->fetch_all(MYSQLI_ASSOC);

// Obtener tarifas actuales
$sql = "SELECT t.*, tv.nombre as tipo_vehiculo 
        FROM tarifas t 
        JOIN tipos_vehiculo tv ON t.tipo_vehiculo_id = tv.id 
        ORDER BY tv.nombre, t.tipo_estadia";
$result = $conn->query($sql);
$tarifas = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Tarifas - Sistema de Estacionamiento</title>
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

        <div class="row">
            <!-- Formulario de tarifas -->
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-currency-dollar me-2"></i>Configurar Tarifa
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="tipo_vehiculo_id" class="form-label">Tipo de Vehículo</label>
                                <select class="form-select" id="tipo_vehiculo_id" name="tipo_vehiculo_id" required>
                                    <option value="">Seleccione un tipo</option>
                                    <?php foreach ($tipos_vehiculo as $tipo): ?>
                                    <option value="<?php echo $tipo['id']; ?>">
                                        <?php echo htmlspecialchars($tipo['nombre']); ?>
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
                            
                            <div class="mb-3">
                                <label for="precio" class="form-label">Precio</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" id="precio" name="precio" step="0.01" min="0" required>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-save me-2"></i>Guardar Tarifa
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Lista de tarifas -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-list-ul me-2"></i>Tarifas Actuales
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Tipo de Vehículo</th>
                                        <th>Tipo de Estadía</th>
                                        <th>Precio</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tarifas as $tarifa): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($tarifa['tipo_vehiculo']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $tarifa['tipo_estadia'] == 'diario' ? 'info' : 'primary'; ?>">
                                                <?php echo ucfirst($tarifa['tipo_estadia']); ?>
                                            </span>
                                        </td>
                                        <td>$<?php echo number_format($tarifa['precio'], 2); ?></td>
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

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $conn->close(); ?> 