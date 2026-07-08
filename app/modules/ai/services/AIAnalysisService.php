<?php
namespace App\Modules\AI\Services;

require_once __DIR__ . '/../providers/AIProviderInterface.php';
require_once __DIR__ . '/../providers/OpenAIProvider.php';
require_once __DIR__ . '/../providers/ClaudeProvider.php';
require_once __DIR__ . '/../providers/GeminiProvider.php';
require_once __DIR__ . '/../providers/LocalProvider.php';

use App\Modules\AI\Providers\AIProviderInterface;
use App\Modules\AI\Providers\OpenAIProvider;
use App\Modules\AI\Providers\ClaudeProvider;
use App\Modules\AI\Providers\GeminiProvider;
use App\Modules\AI\Providers\LocalProvider;
use PDO;

class AIAnalysisService {
    private PDO $pdo;
    private AIProviderInterface $provider;

    public function __construct(PDO $pdo, AIProviderInterface $provider) {
        $this->pdo = $pdo;
        $this->provider = $provider;
    }

    /**
     * Agrega estadísticas consolidadas del periodo de tiempo.
     */
    public function aggregateStats(string $startDate, string $endDate): array {
        $stats = [
            'period' => [
                'start' => $startDate,
                'end' => $endDate
            ],
            'global' => [
                'total_workers' => 0,
                'total_hours_worked' => 0,
                'total_overtime_hours' => 0,
                'total_lateness_incidents' => 0,
                'total_absences' => 0,
                'requests' => [
                    'total' => 0,
                    'pending' => 0,
                    'approved' => 0,
                    'rejected' => 0
                ]
            ],
            'by_department' => [],
            'by_center' => [],
            'by_shift' => []
        ];

        // 1. Total de Empleados Activos
        $stmt = $this->pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'WORKER' AND status = 'ACTIVE'");
        $stats['global']['total_workers'] = (int)$stmt->fetch()['count'];

        // 2. Fichajes para horas trabajadas, horas extra, departamentos, centros, turnos
        $stmt = $this->pdo->prepare("
            SELECT c.user_id, c.date, c.real_time, c.type, 
                   u.area_id, COALESCE(a.name, 'Sin Área') as area_name, 
                   u.center_id, COALESCE(cen.name, 'Sin Centro') as center_name, 
                   c.shift_id, COALESCE(s.name, 'Sin Turno') as shift_name, 
                   s.start_time, s.end_time
            FROM clocks c
            JOIN users u ON c.user_id = u.id
            LEFT JOIN areas a ON u.area_id = a.id
            LEFT JOIN centers cen ON u.center_id = cen.id
            LEFT JOIN shifts s ON c.shift_id = s.id
            WHERE c.date BETWEEN ? AND ?
            ORDER BY c.user_id, c.date, c.real_time
        ");
        $stmt->execute([$startDate, $endDate]);
        $clocks = $stmt->fetchAll();

        // Agrupación y cálculo en PHP para emparejar IN y OUT
        $workedSecondsByUser = [];
        $overtimeSeconds = 0;
        $totalWorkedSeconds = 0;

        $deptSeconds = [];
        $centerSeconds = [];
        $shiftSeconds = [];

        $tempIn = []; // Guarda el último fichaje IN por usuario en cada día

        foreach ($clocks as $c) {
            $uId = $c['user_id'];
            $date = $c['date'];
            $key = "{$uId}_{$date}";

            if ($c['type'] === 'IN') {
                $tempIn[$key] = [
                    'time' => $c['real_time'],
                    'area_name' => $c['area_name'],
                    'center_name' => $c['center_name'],
                    'shift_name' => $c['shift_name'],
                    'start_time' => $c['start_time'],
                    'end_time' => $c['end_time']
                ];
            } else if ($c['type'] === 'OUT' && isset($tempIn[$key])) {
                $in = $tempIn[$key];
                $diff = strtotime($c['real_time']) - strtotime($in['time']);
                if ($diff > 0) {
                    $totalWorkedSeconds += $diff;
                    $workedSecondsByUser[$uId][$date] = ($workedSecondsByUser[$uId][$date] ?? 0) + $diff;

                    // Acumulados por departamento, centro y turno
                    $deptSeconds[$in['area_name']] = ($deptSeconds[$in['area_name']] ?? 0) + $diff;
                    $centerSeconds[$in['center_name']] = ($centerSeconds[$in['center_name']] ?? 0) + $diff;
                    $shiftSeconds[$in['shift_name']] = ($shiftSeconds[$in['shift_name']] ?? 0) + $diff;

                    // Cálculo de horas extraordinarias
                    // Si el turno está definido, la jornada teórica es la diferencia. Si no, asumimos 8 horas (28800s).
                    $standardSeconds = 28800; // 8 horas
                    if (!empty($in['start_time']) && !empty($in['end_time'])) {
                        $start = strtotime($in['start_time']);
                        $end = strtotime($in['end_time']);
                        if ($end < $start) {
                            $end += 86400; // Día siguiente
                        }
                        $standardSeconds = $end - $start;
                    }

                    if ($diff > $standardSeconds) {
                        $excess = $diff - $standardSeconds;
                        $overtimeSeconds += $excess;
                    }
                }
                unset($tempIn[$key]);
            }
        }

        $stats['global']['total_hours_worked'] = round($totalWorkedSeconds / 3600, 1);
        $stats['global']['total_overtime_hours'] = round($overtimeSeconds / 3600, 1);

        // 3. Incidencias de retraso globales y agrupadas
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as count 
            FROM clocks 
            WHERE is_incident = 1 AND incident_type = 'LATE' AND date BETWEEN ? AND ?
        ");
        $stmt->execute([$startDate, $endDate]);
        $stats['global']['total_lateness_incidents'] = (int)$stmt->fetch()['count'];

        // Retrasos por Departamento
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(a.name, 'Sin Área') as area_name, COUNT(*) as count
            FROM clocks c
            JOIN users u ON c.user_id = u.id
            LEFT JOIN areas a ON u.area_id = a.id
            WHERE c.is_incident = 1 AND c.incident_type = 'LATE' AND c.date BETWEEN ? AND ?
            GROUP BY area_name
        ");
        $stmt->execute([$startDate, $endDate]);
        $deptLateness = $stmt->fetchAll();

        // Retrasos por Centro
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(cen.name, 'Sin Centro') as center_name, COUNT(*) as count
            FROM clocks c
            JOIN users u ON c.user_id = u.id
            LEFT JOIN centers cen ON u.center_id = cen.id
            WHERE c.is_incident = 1 AND c.incident_type = 'LATE' AND c.date BETWEEN ? AND ?
            GROUP BY center_name
        ");
        $stmt->execute([$startDate, $endDate]);
        $centerLateness = $stmt->fetchAll();

        // Retrasos por Turno
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(s.name, 'Sin Turno') as shift_name, COUNT(*) as count
            FROM clocks c
            LEFT JOIN shifts s ON c.shift_id = s.id
            WHERE c.is_incident = 1 AND c.incident_type = 'LATE' AND c.date BETWEEN ? AND ?
            GROUP BY shift_name
        ");
        $stmt->execute([$startDate, $endDate]);
        $shiftLateness = $stmt->fetchAll();

        // 4. Solicitudes de Fichaje
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) as total,
                   COALESCE(SUM(CASE WHEN status = 'PENDING' THEN 1 ELSE 0 END), 0) as pending,
                   COALESCE(SUM(CASE WHEN status = 'APPROVED' THEN 1 ELSE 0 END), 0) as approved,
                   COALESCE(SUM(CASE WHEN status = 'REJECTED' THEN 1 ELSE 0 END), 0) as rejected
            FROM requests
            WHERE date BETWEEN ? AND ?
        ");
        $stmt->execute([$startDate, $endDate]);
        $reqs = $stmt->fetch();
        if ($reqs) {
            $stats['global']['requests'] = [
                'total' => (int)$reqs['total'],
                'pending' => (int)$reqs['pending'],
                'approved' => (int)$reqs['approved'],
                'rejected' => (int)$reqs['rejected']
            ];
        }

        // 5. Ausencias Estimadas
        // Buscamos días laborales (Lunes a Viernes) y verificamos quiénes con entrada obligatoria no registraron ningún fichaje
        $allDays = [];
        $start = new \DateTime($startDate);
        $end = new \DateTime($endDate);
        $interval = new \DateInterval('P1D');
        $periodRange = new \DatePeriod($start, $interval, $end->modify('+1 day'));

        foreach ($periodRange as $dateObj) {
            $dayOfWeek = (int)$dateObj->format('N'); // 1 = Lunes, 7 = Domingo
            if ($dayOfWeek >= 1 && $dayOfWeek <= 5) { // Lunes a Viernes
                $allDays[] = $dateObj->format('Y-m-d');
            }
        }

        $stmt = $this->pdo->query("
            SELECT id, name, mandatory_entry_time 
            FROM users 
            WHERE role = 'WORKER' AND status = 'ACTIVE' AND mandatory_entry_time IS NOT NULL
        ");
        $workersWithMandatory = $stmt->fetchAll();

        $absencesCount = 0;
        foreach ($workersWithMandatory as $worker) {
            $wId = $worker['id'];
            foreach ($allDays as $day) {
                // Verificar si tiene fichajes en este día
                $check = $this->pdo->prepare("SELECT COUNT(*) as count FROM clocks WHERE user_id = ? AND date = ?");
                $check->execute([$wId, $day]);
                if ((int)$check->fetch()['count'] === 0) {
                    $absencesCount++;
                }
            }
        }
        $stats['global']['total_absences'] = $absencesCount;

        // Estructurar resultados por departamento
        foreach ($deptSeconds as $dept => $seconds) {
            $stats['by_department'][$dept] = [
                'hours_worked' => round($seconds / 3600, 1),
                'lateness_incidents' => 0
            ];
        }
        foreach ($deptLateness as $dl) {
            $dept = $dl['area_name'];
            if (!isset($stats['by_department'][$dept])) {
                $stats['by_department'][$dept] = ['hours_worked' => 0, 'lateness_incidents' => 0];
            }
            $stats['by_department'][$dept]['lateness_incidents'] = (int)$dl['count'];
        }

        // Estructurar resultados por centro
        foreach ($centerSeconds as $cen => $seconds) {
            $stats['by_center'][$cen] = [
                'hours_worked' => round($seconds / 3600, 1),
                'lateness_incidents' => 0
            ];
        }
        foreach ($centerLateness as $cl) {
            $cen = $cl['center_name'];
            if (!isset($stats['by_center'][$cen])) {
                $stats['by_center'][$cen] = ['hours_worked' => 0, 'lateness_incidents' => 0];
            }
            $stats['by_center'][$cen]['lateness_incidents'] = (int)$cl['count'];
        }

        // Estructurar resultados por turno
        foreach ($shiftSeconds as $sh => $seconds) {
            $stats['by_shift'][$sh] = [
                'hours_worked' => round($seconds / 3600, 1),
                'lateness_incidents' => 0
            ];
        }
        foreach ($shiftLateness as $sl) {
            $sh = $sl['shift_name'];
            if (!isset($stats['by_shift'][$sh])) {
                $stats['by_shift'][$sh] = ['hours_worked' => 0, 'lateness_incidents' => 0];
            }
            $stats['by_shift'][$sh]['lateness_incidents'] = (int)$sl['count'];
        }

        return $stats;
    }

    /**
     * Genera un reporte IA completo estructurado.
     */
    public function generateReport(string $startDate, string $endDate): array {
        $aggregatedStats = $this->aggregateStats($startDate, $endDate);

        // Cargar el prompt de sistema
        $systemPromptPath = __DIR__ . '/../prompts/analysis_prompt.txt';
        $systemPrompt = file_exists($systemPromptPath) 
            ? file_get_contents($systemPromptPath) 
            : "Actúa como un analista de recursos humanos. Devuelve un JSON estructurado con claves 'summary', 'findings', y 'recommendations'.";

        // Construir el prompt del usuario con los datos estructurados y consolidados
        $userPrompt = "A continuación se presentan las estadísticas de fichajes consolidadas para el periodo del " . $startDate . " al " . $endDate . ":\n\n";
        $userPrompt .= json_encode($aggregatedStats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $userPrompt .= "\n\nPor favor, analiza estos datos y genera el objeto JSON correspondiente.";

        try {
            $options = ['json_mode' => true, 'temperature' => 0.3];
            $responseText = $this->provider->generateText($systemPrompt, $userPrompt, $options);
            
            // Intentar decodificar el resultado del JSON devuelto por la IA
            $reportData = json_decode($responseText, true);

            if ($reportData === null || !isset($reportData['summary'])) {
                // Fallback de parseo si hay textos extras o problemas de formato
                // Extraer el bloque JSON usando expresiones regulares
                if (preg_match('/\{.*\}/s', $responseText, $matches)) {
                    $reportData = json_decode($matches[0], true);
                }
            }

            if ($reportData === null || !isset($reportData['summary'])) {
                throw new \Exception("La respuesta de la IA no es un JSON estructurado válido.");
            }

            return array_merge([
                'success' => true,
                'period' => $aggregatedStats['period'],
                'metrics' => [
                    'total_workers' => $aggregatedStats['global']['total_workers'],
                    'total_hours' => $aggregatedStats['global']['total_hours_worked'],
                    'total_overtime' => $aggregatedStats['global']['total_overtime_hours'],
                    'total_lateness' => $aggregatedStats['global']['total_lateness_incidents'],
                    'total_absences' => $aggregatedStats['global']['total_absences'],
                    'requests_total' => $aggregatedStats['global']['requests']['total'],
                    'requests_pending' => $aggregatedStats['global']['requests']['pending']
                ],
                'by_department' => $aggregatedStats['by_department'],
                'by_center' => $aggregatedStats['by_center'],
                'by_shift' => $aggregatedStats['by_shift']
            ], $reportData);

        } catch (\Exception $e) {
            // Caso de error en el proveedor: devolvemos un fallback limpio para no romper la UI
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'period' => $aggregatedStats['period'],
                'metrics' => [
                    'total_workers' => $aggregatedStats['global']['total_workers'],
                    'total_hours' => $aggregatedStats['global']['total_hours_worked'],
                    'total_overtime' => $aggregatedStats['global']['total_overtime_hours'],
                    'total_lateness' => $aggregatedStats['global']['total_lateness_incidents'],
                    'total_absences' => $aggregatedStats['global']['total_absences'],
                    'requests_total' => $aggregatedStats['global']['requests']['total'],
                    'requests_pending' => $aggregatedStats['global']['requests']['pending']
                ],
                'by_department' => $aggregatedStats['by_department'],
                'by_center' => $aggregatedStats['by_center'],
                'by_shift' => $aggregatedStats['by_shift'],
                'summary' => "El informe automático no pudo ser generado por el proveedor de IA. Sin embargo, los datos consolidados muestran un total de " . $aggregatedStats['global']['total_hours_worked'] . " horas trabajadas y " . $aggregatedStats['global']['total_lateness_incidents'] . " incidencias de retraso en el periodo.",
                'findings' => [
                    "Error de conexión con el proveedor de IA: " . $e->getMessage(),
                    "Datos consolidados: Se registraron " . $aggregatedStats['global']['total_lateness_incidents'] . " incidencias de retraso.",
                    "Sugerencia: Revisa los logs de auditoría para analizar el fallo de red."
                ],
                'recommendations' => [
                    "Verificar la configuración de API Key en el archivo config/ai.php.",
                    "Intentar de nuevo más tarde o alternar el proveedor de IA.",
                    "Revisar manualmente los departamentos con más incidencias acumuladas."
                ]
            ];
        }
    }
}
