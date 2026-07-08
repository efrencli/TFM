<?php
// Script para ejecución automática via Cron
// Recomendado: Ejecutar todos los días a las 05:00 AM

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/backup_manager.php';

try {
    $file = create_backup($pdo);
    
    // Logueamos la acción para auditoría (usando ID 1 que es el Super Admin)
    $stmt = $pdo->prepare("INSERT INTO logs (user_id, action) VALUES (1, ?)");
    $stmt->execute(["Backup Automático Programado: $file"]);
    
    echo "Backup generado correctamente: $file\n";
} catch (Exception $e) {
    echo "Error en el backup automático: " . $e->getMessage() . "\n";
}
