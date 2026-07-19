<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../modules/ai/services/AIAnalysisService.php';

use App\Modules\AI\Services\AIAnalysisService;
use App\Modules\AI\Providers\OpenAIProvider;
use App\Modules\AI\Providers\ClaudeProvider;
use App\Modules\AI\Providers\GeminiProvider;
use App\Modules\AI\Providers\LocalProvider;

header('Content-Type: application/json');

// 1. Control de accesos por Rol
if (!hasRole(['MANAGER', 'SUPER_MANAGER'])) {
    ob_clean();
    sendResponse('error', 'No tienes permisos para acceder al Análisis Inteligente.');
}

validateCsrf();

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'generate':
            $period = cleanInput($input['period'] ?? 'month');
            $startDate = '';
            $endDate = date('Y-m-d');

            // 2. Cálculo de fechas del periodo
            switch ($period) {
                case 'today':
                    $startDate = date('Y-m-d');
                    $endDate = date('Y-m-d');
                    break;
                case 'week':
                    $startDate = date('Y-m-d', strtotime('monday this week'));
                    break;
                case 'month':
                    $startDate = date('Y-m-01');
                    break;
                case '3months':
                    $startDate = date('Y-m-d', strtotime('-3 months'));
                    break;
                case 'custom':
                    $startDate = cleanInput($input['start_date'] ?? '');
                    $endDate = cleanInput($input['end_date'] ?? '');
                    if (empty($startDate) || empty($endDate)) {
                        throw new Exception("Debes especificar el rango de fechas personalizado.");
                    }
                    break;
                default:
                    $startDate = date('Y-m-01');
            }

            // 3. Cargar la configuración de IA
            $aiConfigPath = __DIR__ . '/../config/ai.php';
            if (!file_exists($aiConfigPath)) {
                throw new Exception("Archivo de configuración de IA no encontrado.");
            }
            $aiConfig = require $aiConfigPath;

            $activeProviderName = $aiConfig['active_provider'] ?? 'local';
            $providerSettings = $aiConfig['providers'][$activeProviderName] ?? [];

            // 4. Inicializar el Proveedor correspondiente
            switch ($activeProviderName) {
                case 'openai':
                    $provider = new OpenAIProvider();
                    $provider->setApiKey($providerSettings['api_key'] ?? '');
                    if (!empty($providerSettings['model'])) {
                        $provider->setModel($providerSettings['model']);
                    }
                    break;
                case 'claude':
                    $provider = new ClaudeProvider();
                    $provider->setApiKey($providerSettings['api_key'] ?? '');
                    if (!empty($providerSettings['model'])) {
                        $provider->setModel($providerSettings['model']);
                    }
                    break;
                case 'gemini':
                    $provider = new GeminiProvider();
                    $provider->setApiKey($providerSettings['api_key'] ?? '');
                    if (!empty($providerSettings['model'])) {
                        $provider->setModel($providerSettings['model']);
                    }
                    break;
                case 'local':
                    $provider = new LocalProvider();
                    if (!empty($providerSettings['api_url'])) {
                        $provider->setApiUrl($providerSettings['api_url']);
                    }
                    if (!empty($providerSettings['model'])) {
                        $provider->setModel($providerSettings['model']);
                    }
                    break;
                default:
                    throw new Exception("Proveedor de IA no soportado: $activeProviderName");
            }

            // 5. Ejecutar análisis e IA
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $service = new AIAnalysisService(
                $pdo, 
                $provider, 
                $me['role'] === 'MANAGER', 
                $me['center_id'] ? intval($me['center_id']) : null, 
                $me['area_id'] ? intval($me['area_id']) : null
            );
            $report = $service->generateReport($startDate, $endDate);

            // Agregar el nombre del proveedor para feedback visual en el cliente
            $report['provider'] = strtoupper($activeProviderName);

            // 6. Registrar acción en el log de auditoría
            logAction($pdo, $_SESSION['user_id'], "Generó Análisis Inteligente de IA ($activeProviderName) del $startDate al $endDate");

            ob_clean();
            sendResponse('success', 'Análisis generado correctamente', $report);
            break;

        case 'get_config':
            // Endpoint auxiliar para saber qué proveedor está activo
            $aiConfigPath = __DIR__ . '/../config/ai.php';
            if (file_exists($aiConfigPath)) {
                $aiConfig = require $aiConfigPath;
                $active = $aiConfig['active_provider'] ?? 'local';
                sendResponse('success', 'AI Config', [
                    'active_provider' => strtoupper($active)
                ]);
            } else {
                sendResponse('success', 'AI Config', [
                    'active_provider' => 'NO CONFIGURADO'
                ]);
            }
            break;

        default:
            ob_clean();
            sendResponse('error', 'Acción no válida');
    }
} catch (Exception $e) {
    ob_clean();
    sendResponse('error', 'Error en el módulo de IA: ' . $e->getMessage());
}
exit;
