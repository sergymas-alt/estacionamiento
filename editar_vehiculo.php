<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Obtener el ID del vehículo
$vehiculo_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Si no hay ID específico, mostrar lista de vehículos
if ($vehiculo_id === 0) {
    // Obtener todos los vehículos con información del cliente y tipo
    $sql = "SELECT v.*, c.nombre as cliente_nombre, tv.nombre as tipo_vehiculo 
            FROM vehiculos v 
            JOIN clientes c ON v.cliente_id = c.id 
            JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id 
            ORDER BY c.nombre, v.placa";
    $result = $conn->query($sql);
    $vehiculos = $result->fetch_all(MYSQLI_ASSOC);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Editar Vehículos - Sistema de Estacionamiento</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
        <link href="assets/css/style.css" rel="stylesheet">
    </head>
    <body>
        <?php include 'includes/navbar.php'; ?>

        <div class="container mt-4">
            <div class="row mb-4">
                <div class="col-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <h4 class="mb-0">
                            <i class="bi bi-car-front me-2"></i>Editar Vehículos
                        </h4>
                        <a href="clientes.php" class="btn btn-secondary">
                            <i class="bi bi-arrow-left me-2"></i>Volver a Clientes
                        </a>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Placa</th>
                                    <th>Marca</th>
                                    <th>Modelo</th>
                                    <th>Tipo</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vehiculos as $vehiculo): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($vehiculo['cliente_nombre']); ?></td>
                                    <td><?php echo htmlspecialchars($vehiculo['placa']); ?></td>
                                    <td><?php echo htmlspecialchars($vehiculo['marca']); ?></td>
                                    <td><?php echo htmlspecialchars($vehiculo['modelo']); ?></td>
                                    <td><?php echo htmlspecialchars($vehiculo['tipo_vehiculo']); ?></td>
                                    <td>
                                        <a href="editar_vehiculo.php?id=<?php echo $vehiculo['id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <?php include 'includes/footer.php'; ?>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </body>
    </html>
    <?php
    $conn->close();
    exit();
}

// Obtener datos del vehículo específico
$stmt = $conn->prepare("SELECT v.*, c.nombre as cliente_nombre 
                       FROM vehiculos v 
                       JOIN clientes c ON v.cliente_id = c.id 
                       WHERE v.id = ?");
$stmt->bind_param("i", $vehiculo_id);
$stmt->execute();
$result = $stmt->get_result();
$vehiculo = $result->fetch_assoc();

if (!$vehiculo) {
    header("Location: editar_vehiculo.php");
    exit();
}

// Obtener tipos de vehículo
$sql_tipos = "SELECT * FROM tipos_vehiculo ORDER BY nombre";
$result_tipos = $conn->query($sql_tipos);
$tipos_vehiculo = $result_tipos->fetch_all(MYSQLI_ASSOC);

// Obtener clientes
$sql_clientes = "SELECT * FROM clientes ORDER BY nombre";
$result_clientes = $conn->query($sql_clientes);
$clientes = $result_clientes->fetch_all(MYSQLI_ASSOC);

// Procesar el formulario
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $placa = trim($_POST['placa']);
    $marca = trim($_POST['marca']);
    $modelo = trim($_POST['modelo']);
    $cliente_id = (int)$_POST['cliente_id'];
    $tipo_vehiculo_id = (int)$_POST['tipo_vehiculo_id'];
    
    $stmt = $conn->prepare("UPDATE vehiculos SET placa = ?, marca = ?, modelo = ?, 
                           cliente_id = ?, tipo_vehiculo_id = ? WHERE id = ?");
    $stmt->bind_param("sssiii", $placa, $marca, $modelo, $cliente_id, $tipo_vehiculo_id, $vehiculo_id);
    
    if ($stmt->execute()) {
        $mensaje = "Vehículo actualizado exitosamente";
        $tipo_mensaje = "success";
    } else {
        $mensaje = "Error al actualizar el vehículo";
        $tipo_mensaje = "danger";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Vehículo - Sistema de Estacionamiento</title>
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
                            <i class="bi bi-pencil-square me-2"></i>Editar Vehículo
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="placa" class="form-label">Placa</label>
                                <input type="text" class="form-control" id="placa" name="placa" 
                                       value="<?php echo htmlspecialchars($vehiculo['placa']); ?>" required style="text-transform: uppercase;" oninput="this.value = this.value.toUpperCase()">
                            </div>
                            
                            <div class="mb-3">
                                <label for="marca" class="form-label">Marca</label>
                                <input type="text" class="form-control" id="marca" name="marca" 
                                       value="<?php echo htmlspecialchars($vehiculo['marca']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="modelo" class="form-label">Modelo</label>
                                <input type="text" class="form-control" id="modelo" name="modelo" 
                                       value="<?php echo htmlspecialchars($vehiculo['modelo']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="cliente_id" class="form-label">Cliente</label>
                                <select class="form-select" id="cliente_id" name="cliente_id" required>
                                    <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?php echo $cliente['id']; ?>" 
                                            <?php echo ($cliente['id'] == $vehiculo['cliente_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($cliente['nombre']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="mb-3">
                                <label for="tipo_vehiculo_id" class="form-label">Tipo de Vehículo</label>
                                <select class="form-select" id="tipo_vehiculo_id" name="tipo_vehiculo_id" required>
                                    <?php foreach ($tipos_vehiculo as $tipo): ?>
                                    <option value="<?php echo $tipo['id']; ?>" 
                                            <?php echo ($tipo['id'] == $vehiculo['tipo_vehiculo_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($tipo['nombre']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Guardar Cambios
                                </button>
                                <a href="editar_vehiculo.php" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-2"></i>Volver a la Lista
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