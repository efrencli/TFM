<?php
// Funciones procedurales para la gestión de copias de seguridad de la base de datos

/**
 * Retorna la ruta absoluta del directorio de copias de seguridad
 */
function get_backup_directory() {
    return __DIR__ . '/../backups/';
}

/**
 * Crea una copia de seguridad completa de la base de datos en formato SQL
 * y realiza la rotación de históricos.
 * 
 * @param PDO $pdo Instancia de la conexión a la base de datos
 * @return string Nombre del archivo generado
 */
function create_backup($pdo) {
    $backupDir = get_backup_directory();
    
    // Asegurar que el directorio de backups existe
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0777, true);
    }

    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    $sql = "-- Backup Control de Horas\n";
    $sql .= "-- Generado el: " . date('Y-m-d H:i:s') . "\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        // Estructura de la tabla
        $res = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $sql .= "\n\n" . $res['Create Table'] . ";\n\n";

        // Datos de la tabla
        $stmtData = $pdo->query("SELECT * FROM `$table`");
        while ($row = $stmtData->fetch(PDO::FETCH_ASSOC)) {
            $sql .= "INSERT INTO `$table` VALUES (";
            $values = [];
            foreach ($row as $val) {
                if (is_null($val)) {
                    $values[] = "NULL";
                } else {
                    $values[] = $pdo->quote($val);
                }
            }
            $sql .= implode(", ", $values) . ");\n";
        }
    }

    $sql .= "\nSET FOREIGN_KEY_CHECKS=1;";

    $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    file_put_contents($backupDir . $filename, $sql);

    rotate_backups();
    return $filename;
}

/**
 * Mantiene únicamente las últimas 3 copias de seguridad de la base de datos
 */
function rotate_backups() {
    $backupDir = get_backup_directory();
    $files = glob($backupDir . 'backup_*.sql');
    
    if (count($files) > 3) {
        // Ordenar por fecha de modificación (el más viejo primero)
        usort($files, function($a, $b) {
            return filemtime($a) - filemtime($b);
        });
        
        // Borrar los que sobran hasta dejar solo 3
        while (count($files) > 3) {
            $oldest = array_shift($files);
            unlink($oldest);
        }
    }
}

/**
 * Devuelve un listado de las copias de seguridad ordenadas por fecha reciente
 * 
 * @return array Listado de backups con metadatos (nombre, fecha, tamaño)
 */
function list_backups() {
    $backupDir = get_backup_directory();
    $files = glob($backupDir . 'backup_*.sql');
    $backups = [];
    
    foreach ($files as $file) {
        $backups[] = [
            'filename' => basename($file),
            'date' => date('Y-m-d H:i:s', filemtime($file)),
            'size' => round(filesize($file) / 1024, 2) . ' KB'
        ];
    }
    
    // Devolver los más recientes primero
    usort($backups, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
    
    return $backups;
}

/**
 * Restaura la base de datos a partir de un archivo SQL de copia de seguridad
 * 
 * @param PDO $pdo Instancia de la conexión a la base de datos
 * @param string $filename Nombre del archivo de copia de seguridad
 * @return bool True si la restauración se realiza correctamente
 * @throws Exception Si el archivo no existe o falla la restauración
 */
function restore_backup($pdo, $filename) {
    $backupDir = get_backup_directory();
    $filePath = $backupDir . basename($filename);
    
    if (!file_exists($filePath)) {
        throw new Exception("El archivo de copia de seguridad no existe.");
    }

    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new Exception("No se pudo leer el archivo de copia de seguridad.");
    }

    // Desactivar restricciones de llaves foráneas para poder limpiar y restaurar sin errores
    $pdo->exec("SET FOREIGN_KEY_CHECKS=0");

    // Obtener todas las tablas actuales y borrarlas
    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    foreach ($tables as $table) {
        $pdo->exec("DROP TABLE IF EXISTS `$table` ");
    }

    // Ejecutar el SQL de restauración
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        throw new Exception("Error al ejecutar el SQL de restauración: " . $e->getMessage());
    }

    $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
    return true;
}
