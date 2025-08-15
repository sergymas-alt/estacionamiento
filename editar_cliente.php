<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Obtener el ID del cliente
$cliente_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Si no hay ID específico, mostrar lista de clientes
if ($cliente_id === 0) {
    // Obtener todos los clientes
    $sql = "SELECT * FROM clientes ORDER BY nombre";
    $result = $conn->query($sql);
    $clientes = $result->fetch_all(MYSQLI_ASSOC);
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Editar Clientes - Sistema de Estacionamiento</title>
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
                            <i class="bi bi-people me-2"></i>Editar Clientes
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
                                    <th>Nombre</th>
                                    <th>Documento</th>
                                    <th>Email</th>
                                    <th>Teléfono</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clientes as $cliente): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($cliente['nombre']); ?></td>
                                    <td><?php echo $cliente['documento'] ? htmlspecialchars($cliente['documento']) : '<span class="text-muted">-</span>'; ?></td>
                                    <td><?php echo $cliente['email'] ? htmlspecialchars($cliente['email']) : '<span class="text-muted">-</span>'; ?></td>
                                    <td><?php echo $cliente['telefono'] ? htmlspecialchars($cliente['telefono']) : '<span class="text-muted">-</span>'; ?></td>
                                    <td>
                                        <a href="editar_cliente.php?id=<?php echo $cliente['id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="bi bi-pencil me-1"></i>Editar
                                        </a>
                                        <button type="button" class="btn btn-sm btn-danger btn-eliminar" 
                                                data-cliente-id="<?php echo $cliente['id']; ?>"
                                                data-cliente-nombre="<?php echo htmlspecialchars($cliente['nombre']); ?>">
                                            <i class="bi bi-trash me-1"></i>Eliminar
                                        </button>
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
        <script>
            // Agregar event listeners a todos los botones de eliminar
            document.addEventListener('DOMContentLoaded', function() {
                const botonesEliminar = document.querySelectorAll('.btn-eliminar');
                
                botonesEliminar.forEach(function(boton) {
                    boton.addEventListener('click', function() {
                        const clienteId = this.getAttribute('data-cliente-id');
                        const clienteNombre = this.getAttribute('data-cliente-nombre');
                        
                        if (confirm('¿Está seguro de que desea eliminar al cliente "' + clienteNombre + '"?\n\nEsta acción no se puede deshacer.')) {
                            // Crear un formulario temporal para la eliminación
                            const form = document.createElement('form');
                            form.method = 'POST';
                            form.action = 'editar_cliente.php?id=' + clienteId;
                            
                            const actionInput = document.createElement('input');
                            actionInput.type = 'hidden';
                            actionInput.name = 'action';
                            actionInput.value = 'delete';
                            
                            form.appendChild(actionInput);
                            document.body.appendChild(form);
                            form.submit();
                        }
                    });
                });
            });
        </script>
    </body>
    </html>
    <?php
    $conn->close();
    exit();
}

// Obtener datos del cliente específico
$stmt = $conn->prepare("SELECT * FROM clientes WHERE id = ?");
$stmt->bind_param("i", $cliente_id);
$stmt->execute();
$result = $stmt->get_result();
$cliente = $result->fetch_assoc();

if (!$cliente) {
    header("Location: editar_cliente.php");
    exit();
}

// Obtener vehículos del cliente
$stmt = $conn->prepare("SELECT v.*, tv.nombre as tipo_vehiculo FROM vehiculos v 
                       JOIN tipos_vehiculo tv ON v.tipo_vehiculo_id = tv.id 
                       WHERE v.cliente_id = ?");
$stmt->bind_param("i", $cliente_id);
$stmt->execute();
$result = $stmt->get_result();
$vehiculos = $result->fetch_all(MYSQLI_ASSOC);

// Procesar el formulario
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action']) && $_POST['action'] == 'delete') {
        // Verificar si el cliente tiene vehículos registrados
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM vehiculos WHERE cliente_id = ?");
        $stmt->bind_param("i", $cliente_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $vehiculos_count = $result->fetch_assoc()['total'];
        
        if ($vehiculos_count > 0) {
            $mensaje = "No se puede eliminar el cliente porque tiene " . $vehiculos_count . " vehículo(s) registrado(s). Elimine los vehículos primero.";
            $tipo_mensaje = "warning";
        } else {
            // Eliminar el cliente
            $stmt = $conn->prepare("DELETE FROM clientes WHERE id = ?");
            $stmt->bind_param("i", $cliente_id);
            
            if ($stmt->execute()) {
                $mensaje = "Cliente eliminado exitosamente";
                $tipo_mensaje = "success";
                // Redirigir a la lista de clientes
                header("Location: editar_cliente.php");
                exit();
            } else {
                $mensaje = "Error al eliminar el cliente: " . $conn->error;
                $tipo_mensaje = "danger";
            }
        }
    } else {
        // Actualizar cliente (código existente)
        $nombre = trim($_POST['nombre']);
        $telefono = trim($_POST['telefono']);
        $email = trim($_POST['email']);
        $documento = trim($_POST['documento']);
        
        // Convertir campos vacíos a NULL para la base de datos
        $email = empty($email) ? null : $email;
        $documento = empty($documento) ? null : $documento;
        
        $stmt = $conn->prepare("UPDATE clientes SET nombre = ?, telefono = ?, email = ?, documento = ? WHERE id = ?");
        $stmt->bind_param("ssssi", $nombre, $telefono, $email, $documento, $cliente_id);
        
        if ($stmt->execute()) {
            $mensaje = "Cliente actualizado exitosamente";
            $tipo_mensaje = "success";
        } else {
            $mensaje = "Error al actualizar el cliente: " . $conn->error;
            $tipo_mensaje = "danger";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Cliente - Sistema de Estacionamiento</title>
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
                            <i class="bi bi-pencil-square me-2"></i>Editar Cliente
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="nombre" class="form-label">Nombre</label>
                                <input type="text" class="form-control" id="nombre" name="nombre" 
                                       value="<?php echo htmlspecialchars($cliente['nombre']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="documento" class="form-label">Documento</label>
                                <input type="text" class="form-control" id="documento" name="documento" 
                                       value="<?php echo $cliente['documento'] ? htmlspecialchars($cliente['documento']) : ''; ?>">
                            </div>
                            
                            <div class="mb-3">
                                <label for="telefono" class="form-label">Teléfono</label>
                                <input type="tel" class="form-control" id="telefono" name="telefono" 
                                       value="<?php echo $cliente['telefono'] ? htmlspecialchars($cliente['telefono']) : ''; ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Email</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       value="<?php echo $cliente['email'] ? htmlspecialchars($cliente['email']) : ''; ?>">
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Guardar Cambios
                                </button>
                                <button type="button" class="btn btn-danger btn-eliminar" 
                                        data-cliente-id="<?php echo $cliente['id']; ?>"
                                        data-cliente-nombre="<?php echo htmlspecialchars($cliente['nombre']); ?>">
                                    <i class="bi bi-trash me-2"></i>Eliminar Cliente
                                </button>
                                <a href="editar_cliente.php" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-2"></i>Volver a la Lista
                                </a>
                            </div>
                        </form>
                        
                        <!-- Formulario oculto para eliminación -->
                        <form id="formEliminar" method="POST" action="" style="display: none;">
                            <input type="hidden" name="action" value="delete">
                        </form>
                    </div>
                </div>
                
                <!-- Sección de vehículos del cliente -->
                <?php if (!empty($vehiculos)): ?>
                <div class="card mt-4">
                    <div class="card-header">
                        <h6 class="card-title mb-0">
                            <i class="bi bi-car-front me-2"></i>Vehículos del Cliente
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle me-2"></i>
                            <strong>Importante:</strong> Para eliminar este cliente, primero debe eliminar todos sus vehículos.
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Placa</th>
                                        <th>Tipo</th>
                                        <th>Marca</th>
                                        <th>Modelo</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($vehiculos as $vehiculo): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($vehiculo['placa']); ?></td>
                                        <td><?php echo htmlspecialchars($vehiculo['tipo_vehiculo']); ?></td>
                                        <td><?php echo htmlspecialchars($vehiculo['marca']); ?></td>
                                        <td><?php echo htmlspecialchars($vehiculo['modelo']); ?></td>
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
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php include 'includes/footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Agregar event listeners a todos los botones de eliminar
        document.addEventListener('DOMContentLoaded', function() {
            const botonesEliminar = document.querySelectorAll('.btn-eliminar');
            
            botonesEliminar.forEach(function(boton) {
                boton.addEventListener('click', function() {
                    const clienteId = this.getAttribute('data-cliente-id');
                    const clienteNombre = this.getAttribute('data-cliente-nombre');
                    
                    if (confirm('¿Está seguro de que desea eliminar al cliente "' + clienteNombre + '"?\n\nEsta acción no se puede deshacer.')) {
                        // Crear un formulario temporal para la eliminación
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = 'editar_cliente.php?id=' + clienteId;
                        
                        const actionInput = document.createElement('input');
                        actionInput.type = 'hidden';
                        actionInput.name = 'action';
                        actionInput.value = 'delete';
                        
                        form.appendChild(actionInput);
                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?> 