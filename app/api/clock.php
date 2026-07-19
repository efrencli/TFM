<?php
require_once '../config/db.php';
require_once '../includes/functions.php';

if (!checkAuth()) {
    sendResponse('error', 'Unauthorized');
}

validateCsrf();

$userId = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'status':
        // Obtener último fichaje
        $stmt = $pdo->prepare("SELECT * FROM clocks WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        $lastClock = $stmt->fetch();

        $isInside = ($lastClock && $lastClock['type'] === 'IN');
        
        // Obtener turno actual
        $now = date('H:i:s');
        $stmt = $pdo->prepare("SELECT * FROM shifts WHERE ? BETWEEN start_time AND end_time OR (start_time > end_time AND (? >= start_time OR ? <= end_time)) LIMIT 1");
        $stmt->execute([$now, $now, $now]);
        $currentShift = $stmt->fetch();

        sendResponse('success', 'Status data', [
            'isInside' => $isInside,
            'lastClock' => $lastClock,
            'shift' => $currentShift
        ]);
        break;

    case 'clock_in':
        // Verificar si ya está dentro
        $stmt = $pdo->prepare("SELECT type FROM clocks WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        $last = $stmt->fetch();

        if ($last && $last['type'] === 'IN') {
            sendResponse('error', 'Ya tienes una entrada registrada');
        }

        // Soporte offline: Si viene fecha/hora del cliente, usarla (validada)
        $nowTime = $input['client_time'] ?? date('H:i:s');
        $nowDate = $input['client_date'] ?? date('Y-m-d');
        $lat = isset($input['latitude']) && $input['latitude'] !== '' ? floatval($input['latitude']) : null;
        $lon = isset($input['longitude']) && $input['longitude'] !== '' ? floatval($input['longitude']) : null;

        // Detectar turno
        $stmt = $pdo->prepare("SELECT * FROM shifts WHERE ? BETWEEN start_time AND end_time OR (start_time > end_time AND (? >= start_time OR ? <= end_time)) LIMIT 1");
        $stmt->execute([$nowTime, $nowTime, $nowTime]);
        $shift = $stmt->fetch();

        $registeredTime = $nowTime;
        $isAdjusted = 0;
        $isIncident = 0;
        $incidentType = 'NONE';
        $isOutOfRange = 0;
        $incidentComment = null;

        // Recuperar la configuración del trabajador y del centro
        $userStmt = $pdo->prepare("
            SELECT u.mandatory_entry_time, u.center_id, c.latitude as center_lat, c.longitude as center_lon, c.geofence_radius 
            FROM users u
            LEFT JOIN centers c ON u.center_id = c.id
            WHERE u.id = ?
        ");
        $userStmt->execute([$userId]);
        $userData = $userStmt->fetch();

        // Calcular geofencing si las coordenadas del centro y del fichaje están disponibles
        if ($userData && !empty($userData['center_id']) && !empty($userData['center_lat']) && !empty($userData['center_lon']) && $lat !== null && $lon !== null) {
            $distance = calculateDistance($lat, $lon, floatval($userData['center_lat']), floatval($userData['center_lon']));
            $radius = !empty($userData['geofence_radius']) ? intval($userData['geofence_radius']) : 100;
            if ($distance > $radius) {
                $isOutOfRange = 1;
                $isIncident = 1;
                $incidentType = 'LATE'; // Usamos LATE como tipo compatible, pero marcando is_out_of_range
                $incidentComment = "Fichaje realizado fuera del rango permitido (" . round($distance) . " metros de distancia).";
            }
        }

        if ($userData && !empty($userData['mandatory_entry_time'])) {
            $mandatory = $userData['mandatory_entry_time'];
            if ($nowTime < $mandatory) {
                // Caso 2: Temprano -> Auto-ajuste
                $registeredTime = $mandatory;
                $isAdjusted = 1;
            } else if ($nowTime > $mandatory) {
                // Caso 1: Tarde -> Verificar margen de cortesía (grace_minutes) del turno detectado
                $graceMinutes = isset($shift['grace_minutes']) ? intval($shift['grace_minutes']) : 0;
                $limitSeconds = strtotime($nowDate . ' ' . $mandatory) + ($graceMinutes * 60);
                $currentTimeSeconds = strtotime($nowDate . ' ' . $nowTime);
                
                if ($currentTimeSeconds <= $limitSeconds) {
                    // Fichado dentro del margen de cortesía -> Se considera a tiempo y se autoajusta
                    $registeredTime = $mandatory;
                    $isAdjusted = 1;
                    if (!$isOutOfRange) {
                        $isIncident = 0;
                        $incidentType = 'NONE';
                    }
                } else {
                    // Excede el margen de cortesía -> Incidencia de retraso
                    $isIncident = 1;
                    $incidentType = 'LATE';
                    if ($isOutOfRange) {
                        $incidentComment = "Retraso e intento de fichaje fuera del rango permitido (" . round($distance) . " metros).";
                    }
                }
            }
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO clocks (user_id, date, real_time, registered_time, type, shift_id, is_auto_adjusted, is_incident, incident_type, latitude, longitude, is_out_of_range, incident_comment) VALUES (?, ?, ?, ?, 'IN', ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$userId, $nowDate, $nowTime, $registeredTime, $shift['id'] ?? null, $isAdjusted, $isIncident, $incidentType, $lat, $lon, $isOutOfRange, $incidentComment]);
            
            $logMsg = 'Fichaje de Entrada' . ($isIncident ? ' (CON INCIDENCIA)' : '') . ($isOutOfRange ? ' (FUERA DE RANGO)' : '');
            logAction($pdo, $userId, $logMsg);
            
            $msg = 'Entrada registrada correctamente';
            if ($isOutOfRange) {
                $msg .= ' (Advertencia: Fichaje registrado fuera del centro de trabajo)';
            } else if ($isIncident) {
                $msg .= ' - ¡Cuidado! Has llegado tarde.';
            }
            sendResponse('success', $msg);
        } catch (PDOException $e) {
            sendResponse('error', 'Error de base de datos: ' . $e->getMessage());
        }
        break;

    case 'clock_out':
        // Verificar si está dentro
        $stmt = $pdo->prepare("SELECT * FROM clocks WHERE user_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userId]);
        $last = $stmt->fetch();

        if (!$last || $last['type'] === 'OUT') {
            sendResponse('error', 'No tienes una entrada activa');
        }

        // Soporte offline
        $nowTime = $input['client_time'] ?? date('H:i:s');
        $nowDate = $input['client_date'] ?? date('Y-m-d');
        $lat = isset($input['latitude']) && $input['latitude'] !== '' ? floatval($input['latitude']) : null;
        $lon = isset($input['longitude']) && $input['longitude'] !== '' ? floatval($input['longitude']) : null;

        // Usar el mismo turno de la entrada
        $shiftId = $last['shift_id'];
        $isOutOfRange = 0;

        // Calcular geofencing para la salida
        $userStmt = $pdo->prepare("
            SELECT u.center_id, c.latitude as center_lat, c.longitude as center_lon, c.geofence_radius 
            FROM users u
            LEFT JOIN centers c ON u.center_id = c.id
            WHERE u.id = ?
        ");
        $userStmt->execute([$userId]);
        $userData = $userStmt->fetch();

        if ($userData && !empty($userData['center_id']) && !empty($userData['center_lat']) && !empty($userData['center_lon']) && $lat !== null && $lon !== null) {
            $distance = calculateDistance($lat, $lon, floatval($userData['center_lat']), floatval($userData['center_lon']));
            $radius = !empty($userData['geofence_radius']) ? intval($userData['geofence_radius']) : 100;
            if ($distance > $radius) {
                $isOutOfRange = 1;
            }
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO clocks (user_id, date, real_time, registered_time, type, shift_id, latitude, longitude, is_out_of_range) VALUES (?, ?, ?, ?, 'OUT', ?, ?, ?, ?)");
            $stmt->execute([$userId, $nowDate, $nowTime, $nowTime, $shiftId, $lat, $lon, $isOutOfRange]);

            logAction($pdo, $userId, 'Fichaje de Salida' . ($isOutOfRange ? ' (FUERA DE RANGO)' : ''));
            
            $msg = 'Salida registrada correctamente';
            if ($isOutOfRange) {
                $msg .= ' (Advertencia: Fichaje registrado fuera del centro de trabajo)';
            }
            sendResponse('success', $msg);
        } catch (PDOException $e) {
            sendResponse('error', 'Error de base de datos: ' . $e->getMessage());
        }
        break;

    case 'stats':
        // Contar solicitudes según rol
        if ($_SESSION['role'] === 'SUPER_MANAGER' || $_SESSION['role'] === 'ADMIN') {
            // Para jefes: Solicitudes PENDIENTES totales por revisar
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM requests WHERE status = 'PENDING'");
            $stmt->execute();
        } else if ($_SESSION['role'] === 'MANAGER') {
            // Para managers: Solicitudes PENDIENTES de sus trabajadores asignados
            $stmtMe = $pdo->prepare("SELECT center_id, area_id FROM users WHERE id = ?");
            $stmtMe->execute([$userId]);
            $me = $stmtMe->fetch();

            $query = "SELECT COUNT(*) as count FROM requests r JOIN users u ON r.user_id = u.id WHERE u.role = 'WORKER' AND r.status = 'PENDING'";
            $params = [];
            if ($me['center_id']) { $query .= " AND u.center_id = ?"; $params[] = $me['center_id']; }
            if ($me['area_id']) { $query .= " AND u.area_id = ?"; $params[] = $me['area_id']; }

            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
        } else {
            // Para trabajadores: Sus solicitudes totales del mes
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM requests WHERE user_id = ? AND MONTH(date) = MONTH(CURRENT_DATE()) AND YEAR(date) = YEAR(CURRENT_DATE())");
            $stmt->execute([$userId]);
        }
        $totalRequests = (int)$stmt->fetch()['count'];

        // Contar incidencias del mes
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM clocks WHERE user_id = ? AND is_incident = 1 AND MONTH(date) = MONTH(CURRENT_DATE()) AND YEAR(date) = YEAR(CURRENT_DATE())");
        $stmt->execute([$userId]);
        $incidents = (int)$stmt->fetch()['count'];

        // Horas del mes
        $stmt = $pdo->prepare("SELECT real_time, type FROM clocks WHERE user_id = ? AND MONTH(date) = MONTH(CURRENT_DATE()) AND YEAR(date) = YEAR(CURRENT_DATE()) ORDER BY date, real_time");
        $stmt->execute([$userId]);
        $clocks = $stmt->fetchAll();

        $totalSeconds = 0;
        $tempIn = null;
        foreach ($clocks as $c) {
            if ($c['type'] === 'IN') {
                $tempIn = $c['real_time'];
            } else if ($c['type'] === 'OUT' && $tempIn) {
                $diff = strtotime($c['real_time']) - strtotime($tempIn);
                if ($diff > 0) $totalSeconds += $diff;
                $tempIn = null;
            }
        }
        
        $hours = floor($totalSeconds / 3600);
        $minutes = floor(($totalSeconds % 3600) / 60);

        sendResponse('success', 'Worker stats', [
            'hours_text' => "{$hours}h {$minutes}m",
            'pending_requests' => $totalRequests,
            'incidents' => $incidents
        ]);
        break;

    case 'requests_history':
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        
        $sql = "SELECT * FROM requests WHERE user_id = ?";
        $params = [$userId];
        
        if (!empty($startDate)) {
            $sql .= " AND date >= ?";
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $sql .= " AND date <= ?";
            $params[] = $endDate;
        }
        
        $sql .= " ORDER BY date DESC, created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        sendResponse('success', 'Requests history', $stmt->fetchAll());
        break;

    case 'incidents_history':
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        
        $sql = "
            SELECT * FROM clocks 
            WHERE user_id = ? AND is_incident = 1
        ";
        $params = [$userId];
        
        if (!empty($startDate)) {
            $sql .= " AND date >= ?";
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $sql .= " AND date <= ?";
            $params[] = $endDate;
        }
        
        $sql .= " ORDER BY date DESC, real_time DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        sendResponse('success', 'Incidents history', $stmt->fetchAll());
        break;

    case 'history':
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        
        $sql = "
            SELECT c.*, s.name as shift_name 
            FROM clocks c 
            LEFT JOIN shifts s ON c.shift_id = s.id 
            WHERE c.user_id = ?
        ";
        $params = [$userId];
        
        if (!empty($startDate)) {
            $sql .= " AND c.date >= ?";
            $params[] = $startDate;
        }
        if (!empty($endDate)) {
            $sql .= " AND c.date <= ?";
            $params[] = $endDate;
        }
        
        $sql .= " ORDER BY c.date DESC, c.real_time DESC";
        
        if (empty($startDate) && empty($endDate)) {
            $sql .= " LIMIT 50";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $history = $stmt->fetchAll();
        sendResponse('success', 'History data', $history);
        break;

    default:
        sendResponse('error', 'Acción no válida');
}
?>
