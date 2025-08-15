<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Procesar creación de cliente
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'create_client') {
        $nombre = trim($_POST['nombre']);
        $email = trim($_POST['email']);
        $telefono = trim($_POST['telefono']);
        $documento = trim($_POST['documento']);
        
        // Convertir campos vacíos a NULL para la base de datos
        $email = empty($email) ? null : $email;
        $documento = empty($documento) ? null : $documento;
        
        $stmt = $conn->prepare("INSERT INTO clientes (nombre, email, telefono, documento) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $nombre, $email, $telefono, $documento);
        
        if ($stmt->execute()) {
            $mensaje = "Cliente registrado exitosamente";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Error al registrar el cliente: " . $conn->error;
            $tipo_mensaje = "danger";
        }
    }
    // Procesar registro de vehículo
    elseif ($_POST['action'] == 'create_vehicle') {
        $cliente_id = $_POST['cliente_id'];
        $tipo_vehiculo_id = $_POST['tipo_vehiculo_id'];
        $placa = $_POST['placa'];
        $marca = $_POST['marca'];
        $modelo = $_POST['modelo'];
        
        $stmt = $conn->prepare("INSERT INTO vehiculos (cliente_id, tipo_vehiculo_id, placa, marca, modelo) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iisss", $cliente_id, $tipo_vehiculo_id, $placa, $marca, $modelo);
        
        if ($stmt->execute()) {
            $mensaje = "Vehículo registrado exitosamente";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Error al registrar el vehículo";
            $tipo_mensaje = "danger";
        }
    }
}

// Obtener tipos de vehículo para el formulario
$sql_tipos = "SELECT * FROM tipos_vehiculo ORDER BY nombre";
$result_tipos = $conn->query($sql_tipos);
$tipos_vehiculo = $result_tipos->fetch_all(MYSQLI_ASSOC);

// Obtener lista de clientes con sus vehículos
$sql = "SELECT c.*, 
        GROUP_CONCAT(
            CONCAT(v.id, ':', v.placa, ' (', tv.nombre, ')') 
            SEPARATOR '|'
        ) as vehiculos_info
        FROM clientes c
        LEFT JOIN vehiculos v ON c.id = v.cliente_id
        LEFT JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id
        GROUP BY c.id
        ORDER BY c.nombre";
$result = $conn->query($sql);
$clientes = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Clientes - Sistema de Estacionamiento</title>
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

        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="bi bi-people me-2"></i>Gestión de Clientes y Vehículos
                    </h4>
                    <div class="btn-group">
                        <a href="editar_cliente.php" class="btn btn-primary">
                            <i class="bi bi-pencil-square me-2"></i>Editar Clientes
                        </a>
                        <a href="editar_vehiculo.php" class="btn btn-primary">
                            <i class="bi bi-car-front me-2"></i>Editar Vehículos
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Formulario de registro de cliente -->
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-person-plus me-2"></i>Nuevo Cliente
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="create_client">
                            
                            <div class="mb-3">
                                <label for="nombre" class="form-label">Nombre Completo</label>
                                <input type="text" class="form-control" id="nombre" name="nombre" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Correo Electrónico</label>
                                <input type="email" class="form-control" id="email" name="email">
                            </div>
                            
                            <div class="mb-3">
                                <label for="telefono" class="form-label">Teléfono</label>
                                <input type="tel" class="form-control" id="telefono" name="telefono" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="documento" class="form-label">Documento de Identidad</label>
                                <input type="text" class="form-control" id="documento" name="documento">
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-person-plus me-2"></i>Registrar Cliente
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Formulario de registro de vehículo -->
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-car-front me-2"></i>Nuevo Vehículo
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="create_vehicle">
                            
                            <div class="mb-3">
                                <label for="cliente_id" class="form-label">Cliente</label>
                                <select class="form-select" id="cliente_id" name="cliente_id" required>
                                    <option value="">Seleccione un cliente</option>
                                    <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?php echo $cliente['id']; ?>">
                                        <?php echo htmlspecialchars($cliente['nombre']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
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
                                <label for="placa" class="form-label">Placa</label>
                                <input type="text" class="form-control" id="placa" name="placa" required style="text-transform: uppercase;" oninput="this.value = this.value.toUpperCase()">
                            </div>
                            
                            <div class="mb-3">
                                <label for="marca" class="form-label">Marca</label>
                                <input type="text" class="form-control" id="marca" name="marca" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="modelo" class="form-label">Modelo</label>
                                <input type="text" class="form-control" id="modelo" name="modelo" required>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-car-front me-2"></i>Registrar Vehículo
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <hr class="my-5">

        <!-- Lista de clientes -->
        <div class="row mt-5">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-people me-2"></i>Clientes Registrados
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Documento</th>
                                        <th>Contacto</th>
                                        <th>Vehículos</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clientes as $cliente): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($cliente['nombre']); ?></td>
                                        <td><?php echo htmlspecialchars($cliente['documento']); ?></td>
                                        <td>
                                            <small>
                                                <i class="bi bi-envelope me-1"></i><?php echo htmlspecialchars($cliente['email']); ?><br>
                                                <i class="bi bi-telephone me-1"></i><?php echo htmlspecialchars($cliente['telefono']); ?>
                                            </small>
                                        </td>
                                        <td>
                                            <small>
                                                <?php 
                                                if ($cliente['vehiculos_info']) {
                                                    $vehiculos = explode('|', $cliente['vehiculos_info']);
                                                    foreach ($vehiculos as $vehiculo) {
                                                        list($id, $info) = explode(':', $vehiculo);
                                                        echo '<div class="mb-1">';
                                                        echo htmlspecialchars($info);
                                                        echo ' <a href="editar_vehiculo.php?id=' . $id . '" class="btn btn-sm btn-outline-primary">';
                                                        echo '<i class="bi bi-pencil"></i>';
                                                        echo '</a>';
                                                        echo '</div>';
                                                    }
                                                } else {
                                                    echo 'Sin vehículos';
                                                }
                                                ?>
                                            </small>
                                        </td>
                                        <td>
                                            <a href="editar_cliente.php?id=<?php echo $cliente['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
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
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>
</html>
<?php $conn->close(); ?> 