<?php
/**
 * Script de Verificación para el Módulo de Análisis Inteligente de Fichajes (Trasiego)
 * 
 * Este script ejecuta de forma aislada las agregaciones de base de datos SQL del periodo actual
 * y verifica la coherencia de las clases del módulo.
 */

// Desactivar visualización de errores HTML en CLI
if (php_sapi_name() === 'cli') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    echo "<pre>";
}

echo "=== INICIANDO PRUEBA DE INTEGRACIÓN DE IA ===\n\n";

try {
    // 1. Cargar dependencias y conexión
    echo "1. Cargando dependencias y base de datos...\n";
    require_once __DIR__ . '/../../config/db.php';
    require_once __DIR__ . '/../../includes/functions.php';
    require_once __DIR__ . '/services/AIAnalysisService.php';

    if (!isset($pdo)) {
        throw new Exception("Error: No se pudo establecer la conexión \$pdo global.");
    }
    echo "   [OK] Conexión de base de datos establecida.\n\n";

    // 2. Definir fechas de análisis (Mes actual completo)
    $startDate = date('Y-m-01');
    $endDate = date('Y-m-d');
    echo "2. Rango de fechas seleccionado para la prueba: del $startDate al $endDate\n\n";

    // 3. Inicializar LocalProvider en modo Mock para simular ejecución offline
    echo "3. Inicializando LocalProvider (Modo simulado local)...\n";
    $provider = new \App\Modules\AI\Providers\LocalProvider();
    echo "   [OK] Proveedor local inicializado.\n\n";

    // 4. Instanciar el Servicio de Análisis
    echo "4. Instanciando el Servicio AIAnalysisService...\n";
    $service = new \App\Modules\AI\Services\AIAnalysisService($pdo, $provider);
    echo "   [OK] Servicio instanciado correctamente.\n\n";

    // 5. Ejecutar agregaciones SQL
    echo "5. Ejecutando agregaciones SQL en base de datos...\n";
    $stats = $service->aggregateStats($startDate, $endDate);
    
    echo "\n---------------------------------------------\n";
    echo "RESULTADOS DE LAS AGREGACIONES SQL (RESUMEN):\n";
    echo "---------------------------------------------\n";
    echo "Total Empleados Activos: " . $stats['global']['total_workers'] . "\n";
    echo "Total Horas Trabajadas: " . $stats['global']['total_hours_worked'] . "h\n";
    echo "Horas Extraordinarias estimadas: " . $stats['global']['total_overtime_hours'] . "h\n";
    echo "Total Retrasos (Incidencias LATE): " . $stats['global']['total_lateness_incidents'] . "\n";
    echo "Ausencias Estimadas de lunes a viernes: " . $stats['global']['total_absences'] . "\n";
    echo "Solicitudes de Fichajes procesadas:\n";
    echo "  - Totales: " . $stats['global']['requests']['total'] . "\n";
    echo "  - Aprobadas: " . $stats['global']['requests']['approved'] . "\n";
    echo "  - Pendientes: " . $stats['global']['requests']['pending'] . "\n";
    echo "  - Rechazadas: " . $stats['global']['requests']['rejected'] . "\n";

    echo "\nEstadísticas por Departamento (Área):\n";
    foreach ($stats['by_department'] as $dept => $data) {
        echo "  - $dept: " . $data['hours_worked'] . "h trabajadas, " . $data['lateness_incidents'] . " retrasos.\n";
    }

    echo "\nEstadísticas por Centro de Trabajo:\n";
    foreach ($stats['by_center'] as $cen => $data) {
        echo "  - $cen: " . $data['hours_worked'] . "h trabajadas, " . $data['lateness_incidents'] . " retrasos.\n";
    }

    echo "\nEstadísticas por Turno Horario:\n";
    foreach ($stats['by_shift'] as $sh => $data) {
        echo "  - $sh: " . $data['hours_worked'] . "h trabajadas, " . $data['lateness_incidents'] . " retrasos.\n";
    }
    echo "---------------------------------------------\n\n";

    // 6. Probar generación de reporte final (Simulado)
    echo "6. Ejecutando la generación de informe (simulando respuesta de IA)...\n";
    $report = $service->generateReport($startDate, $endDate);
    
    echo "\nINFORME SIMULADO DE IA GENERADO CORRECTAMENTE:\n";
    echo "=============================================\n";
    echo "Resumen Ejecutivo:\n" . $report['summary'] . "\n\n";
    echo "Hallazgos Relevantes:\n";
    foreach ($report['findings'] as $index => $finding) {
        echo "  " . ($index + 1) . ". $finding\n";
    }
    echo "\nRecomendaciones:\n";
    foreach ($report['recommendations'] as $index => $rec) {
        echo "  " . ($index + 1) . ". $rec\n";
    }
    echo "=============================================\n\n";

    echo "=== [PRUEBA COMPLETADA CON ÉXITO] ===\n";

} catch (Exception $e) {
    echo "\n[ERROR DETECTADO DURANTE LA PRUEBA]: " . $e->getMessage() . "\n";
    echo "Archivo: " . $e->getFile() . " en la línea " . $e->getLine() . "\n";
    echo "Traza de ejecución:\n" . $e->getTraceAsString() . "\n";
}

if (php_sapi_name() !== 'cli') {
    echo "</pre>";
}
