<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $registro_id = isset($_POST['registro_id']) ? intval($_POST['registro_id']) : 0;
    $nuevo_tipo = isset($_POST['tipo_estadia']) ? $_POST['tipo_estadia'] : '';
    
    if ($registro_id > 0 && in_array($nuevo_tipo, ['diario', 'mensual'])) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            $_SESSION['msg'] = 'Error de conexión a la base de datos.';
            $_SESSION['msg_type'] = 'danger';
            header('Location: dashboard.php');
            exit();
        }

        // Obtener el vehículo asociado y tipo de vehículo
        $sql = "SELECT vehiculo_id FROM registros WHERE id = ? AND estado = 'activo'";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $registro_id);
        $stmt->execute();
        $stmt->bind_result($vehiculo_id);
        $stmt->fetch();
        $stmt->close();

        if ($vehiculo_id) {
            // Obtener tipo_vehiculo_id
            $sql = "SELECT tipo_vehiculo_id FROM vehiculos WHERE id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('i', $vehiculo_id);
            $stmt->execute();
            $stmt->bind_result($tipo_vehiculo_id);
            $stmt->fetch();
            $stmt->close();

            // Obtener la tarifa correspondiente
            $sql = "SELECT precio FROM tarifas WHERE tipo_vehiculo_id = ? AND tipo_estadia = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('is', $tipo_vehiculo_id, $nuevo_tipo);
            $stmt->execute();
            $stmt->bind_result($nuevo_precio);
            $stmt->fetch();
            $stmt->close();

            // Actualizar el registro con el nuevo tipo de estadía y tarifa/costo
            if ($nuevo_tipo === 'mensual') {
                $sql = "UPDATE registros SET tipo_estadia = ?, costo = NULL WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('si', $nuevo_tipo, $registro_id);
                $stmt->execute();
                $stmt->close();
            } else {
                // Si es diario, recalcular el costo si es necesario (puedes ajustar esta lógica según tu sistema)
                $sql = "UPDATE registros SET tipo_estadia = ?, costo = NULL WHERE id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('si', $nuevo_tipo, $registro_id);
                $stmt->execute();
                $stmt->close();
            }

            $_SESSION['msg'] = 'Tipo de estadía actualizado correctamente.';
            $_SESSION['msg_type'] = 'success';
        } else {
            $_SESSION['msg'] = 'Registro no encontrado o no activo.';
            $_SESSION['msg_type'] = 'danger';
        }
        $conn->close();
    } else {
        $_SESSION['msg'] = 'Datos inválidos.';
        $_SESSION['msg_type'] = 'danger';
    }
    header('Location: dashboard.php');
    exit();
} else {
    header('Location: dashboard.php');
    exit();
} 