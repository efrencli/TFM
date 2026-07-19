<?php
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../config/db.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if (!hasRole(['MANAGER', 'SUPER_MANAGER'])) {
    ob_clean();
    sendResponse('error', 'Unauthorized');
}

validateCsrf();

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (strpos($contentType, 'multipart/form-data') !== false) {
    $input = $_POST;
    $action = $_POST['action'] ?? '';
} else {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? $_GET['action'] ?? '';
}

try {
    switch ($action) {
        case 'get_workers':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $query = "SELECT u.*, c.name as center_name, a.name as area_name 
                      FROM users u 
                      LEFT JOIN centers c ON u.center_id = c.id 
                      LEFT JOIN areas a ON u.area_id = a.id 
                      WHERE 1=1";
            $params = [];

            if ($me['role'] === 'MANAGER') {
                $query .= " AND u.role = 'WORKER'";
                if ($me['center_id']) { $query .= " AND u.center_id = ?"; $params[] = $me['center_id']; }
                if ($me['area_id']) { $query .= " AND u.area_id = ?"; $params[] = $me['area_id']; }
            }

            $stmt = $pdo->prepare($query . " ORDER BY u.name ASC");
            $stmt->execute($params);
            ob_clean();
            sendResponse('success', 'Trabajadores listados', $stmt->fetchAll());
            break;

        case 'save_worker':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $id = $input['id'] ?? null;
            $name = cleanInput($input['name'] ?? '');
            $dni = !empty($input['dni']) ? cleanInput($input['dni']) : null;
            $username = cleanInput($input['username'] ?? '');
            $password = $input['password'] ?? '';
            
            // VALIDACIÓN DE SEGURIDAD PARA LA CONTRASEÑA
            if (!empty($password)) {
                if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
                    ob_clean();
                    sendResponse('error', 'La contraseña no es segura. Debe tener al menos 8 caracteres, una letra mayúscula y un número.');
                }
            }

            $role = $input['role'] ?? 'WORKER';
            $center_id = !empty($input['center_id']) ? intval($input['center_id']) : null;
            $area_id = !empty($input['area_id']) ? intval($input['area_id']) : null;

            if ($me['role'] === 'MANAGER') {
                $role = 'WORKER';
                if ($me['center_id']) { $center_id = intval($me['center_id']); }
                if ($me['area_id']) { $area_id = intval($me['area_id']); }

                if ($id) {
                    $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
                    $stmt->execute([$id]);
                    $target = $stmt->fetch();
                    if (!$target || $target['role'] !== 'WORKER') {
                        ob_clean();
                        sendResponse('error', 'No autorizado');
                    }
                    if ($me['center_id'] && intval($target['center_id']) !== intval($me['center_id'])) {
                        ob_clean();
                        sendResponse('error', 'No autorizado');
                    }
                    if ($me['area_id'] && intval($target['area_id']) !== intval($me['area_id'])) {
                        ob_clean();
                        sendResponse('error', 'No autorizado');
                    }
                }
            }

            $mandatory = (isset($input['mandatory_entry_time']) && $input['mandatory_entry_time'] !== '') ? $input['mandatory_entry_time'] : null;
            $status = $input['status'] ?? 'ACTIVE';

            // Check if delete_avatar parameter is sent
            $delete_avatar = isset($input['delete_avatar']) && $input['delete_avatar'] == '1';

            // Handle file upload if any
            $avatarPath = null;
            $hasNewAvatar = false;
            
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['avatar'];
                
                // Validate size (5MB)
                if ($file['size'] <= 5 * 1024 * 1024) {
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    
                    if (in_array($extension, $allowedExtensions)) {
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mimeType = finfo_file($finfo, $file['tmp_name']);
                        finfo_close($finfo);
                        
                        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                        if (in_array($mimeType, $allowedMimes)) {
                            // Create directory
                            $uploadDir = '../uploads/avatars/';
                            if (!file_exists($uploadDir)) {
                                mkdir($uploadDir, 0755, true);
                            }
                            
                            $newFileName = 'avatar_worker_' . time() . '_' . generateSecureToken(8) . '.' . $extension;
                            $destination = $uploadDir . $newFileName;
                            
                            if (move_uploaded_file($file['tmp_name'], $destination)) {
                                $avatarPath = 'uploads/avatars/' . $newFileName;
                                $hasNewAvatar = true;
                            }
                        }
                    }
                }
            }

            if ($id) {
                $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $oldAvatar = $stmt->fetchColumn();

                $sql = "UPDATE users SET name=?, dni=?, username=?, role=?, center_id=?, area_id=?, mandatory_entry_time=?, status=?";
                $args = [$name, $dni, $username, $role, $center_id, $area_id, $mandatory, $status];

                if (!empty($password)) {
                    $sql .= ", password=?";
                    $args[] = password_hash($password, PASSWORD_DEFAULT);
                }

                if ($hasNewAvatar) {
                    $sql .= ", avatar=?";
                    $args[] = $avatarPath;
                    if ($oldAvatar && file_exists('../' . $oldAvatar)) {
                        @unlink('../' . $oldAvatar);
                    }
                } else if ($delete_avatar) {
                    $sql .= ", avatar=NULL";
                    if ($oldAvatar && file_exists('../' . $oldAvatar)) {
                        @unlink('../' . $oldAvatar);
                    }
                }

                $sql .= " WHERE id=?";
                $args[] = $id;

                $stmt = $pdo->prepare($sql);
                $stmt->execute($args);
            } else {
                $sql = "INSERT INTO users (name, dni, username, password, role, center_id, area_id, mandatory_entry_time, avatar) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$name, $dni, $username, password_hash($password, PASSWORD_DEFAULT), $role, $center_id, $area_id, $mandatory, $avatarPath]);
            }
            ob_clean();
            sendResponse('success', 'Usuario guardado');
            break;

        case 'delete_worker':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') {
                ob_clean();
                sendResponse('error', 'No tienes permisos para eliminar trabajadores');
            }
            
            $workerId = $input['id'] ?? null;
            if (!$workerId) {
                ob_clean();
                sendResponse('error', 'ID de trabajador no proporcionado');
            }

            $pdo->beginTransaction();
            try {
                // Borrar logs
                $stmt = $pdo->prepare("DELETE FROM logs WHERE user_id = ?");
                $stmt->execute([$workerId]);

                // Borrar notificaciones
                $stmt = $pdo->prepare("DELETE FROM notifications WHERE user_id = ?");
                $stmt->execute([$workerId]);

                // Borrar fichajes
                $stmt = $pdo->prepare("DELETE FROM clocks WHERE user_id = ?");
                $stmt->execute([$workerId]);

                // Borrar solicitudes
                $stmt = $pdo->prepare("DELETE FROM requests WHERE user_id = ?");
                $stmt->execute([$workerId]);

                // Borrar usuario
                $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
                $stmt->execute([$workerId]);
                $oldAvatar = $stmt->fetchColumn();

                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$workerId]);

                if ($oldAvatar && file_exists('../' . $oldAvatar)) {
                    @unlink('../' . $oldAvatar);
                }

                $pdo->commit();
                ob_clean();
                sendResponse('success', 'Trabajador eliminado correctamente');
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'get_dashboard_stats':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();
            $today = date('Y-m-d');
            $filter = ""; $params = [];
            if ($me['role'] === 'MANAGER') {
                if ($me['center_id']) { $filter .= " AND u.center_id = ?"; $params[] = $me['center_id']; }
                if ($me['area_id']) { $filter .= " AND u.area_id = ?"; $params[] = $me['area_id']; }
            }

            // Activos (Trabajando ahora)
            $stmt = $pdo->prepare("SELECT COUNT(DISTINCT user_id) as count FROM clocks c JOIN users u ON c.user_id = u.id WHERE c.date = ? AND c.type = 'IN' $filter AND NOT EXISTS (SELECT 1 FROM clocks c2 WHERE c2.user_id = c.user_id AND c2.date = c.date AND c2.type = 'OUT' AND c2.id > c.id)");
            $stmt->execute(array_merge([$today], $params));
            $active = $stmt->fetch()['count'];

            // Conteo de Incidencias usando el nuevo campo is_incident
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM clocks c JOIN users u ON c.user_id = u.id WHERE c.date = ? AND c.is_incident = 1 $filter");
            $stmt->execute(array_merge([$today], $params));
            $incidentsCount = $stmt->fetch()['count'];

            // Listado de Incidencias para el Dashboard
            $stmt = $pdo->prepare("SELECT c.*, u.name as worker_name, c.real_time, c.incident_type FROM clocks c JOIN users u ON c.user_id = u.id WHERE c.date = ? AND c.is_incident = 1 $filter ORDER BY c.real_time DESC");
            $stmt->execute(array_merge([$today], $params));
            $incidentList = $stmt->fetchAll();

            // 1. Trabajadores activos ahora (Último fichaje hoy es 'IN')
            $stmt = $pdo->prepare("
                SELECT u.name, u.avatar 
                FROM users u 
                JOIN (SELECT user_id, MAX(id) as last_id FROM clocks WHERE date = ? GROUP BY user_id) as last_clocks ON u.id = last_clocks.user_id
                JOIN clocks c ON last_clocks.last_id = c.id
                WHERE c.type = 'IN' $filter
            ");
            $stmt->execute(array_merge([$today], $params));
            $activeNow = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // 2. Trabajadores ausentes/tarde (Tienen hora obligatoria < ahora - 15min y no han fichado IN hoy)
            $currentTime = date('H:i:s');
            $stmt = $pdo->prepare("
                SELECT u.name, u.mandatory_entry_time, u.avatar 
                FROM users u
                WHERE u.status = 'ACTIVE' 
                AND u.role = 'WORKER'
                AND u.mandatory_entry_time IS NOT NULL 
                AND u.mandatory_entry_time < ADDTIME(?, '-00:15:00')
                AND u.id NOT IN (SELECT user_id FROM clocks WHERE date = ? AND type = 'IN')
                AND u.id NOT IN (SELECT user_id FROM absences WHERE ? BETWEEN start_date AND end_date AND status = 'APPROVED')
                $filter
            ");
            $stmt->execute(array_merge([$currentTime, $today, $today], $params));
            $missingWorkers = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // 4. Solicitudes de Fichaje, Claves y Ausencias
            $reqFilter = ""; $reqParams = [];
            if ($me['role'] === 'MANAGER') {
                $reqFilter = " JOIN users u ON r.user_id = u.id WHERE u.role = 'WORKER'";
                if ($me['center_id']) { $reqFilter .= " AND u.center_id = ?"; $reqParams[] = $me['center_id']; }
                if ($me['area_id']) { $reqFilter .= " AND u.area_id = ?"; $reqParams[] = $me['area_id']; }
                $reqFilter .= " AND r.status = 'PENDING'";
            } else {
                $reqFilter = " WHERE r.status = 'PENDING'";
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM requests r $reqFilter");
            $stmt->execute($reqParams);
            $pendingRequests = $stmt->fetch()['count'];

            $prFilter = ""; $prParams = [];
            if ($me['role'] === 'MANAGER') {
                $prFilter = " JOIN users u ON pr.worker_name = u.name OR pr.worker_name = u.username WHERE u.role = 'WORKER'";
                if ($me['center_id']) { $prFilter .= " AND u.center_id = ?"; $prParams[] = $me['center_id']; }
                if ($me['area_id']) { $prFilter .= " AND u.area_id = ?"; $prParams[] = $me['area_id']; }
                $prFilter .= " AND pr.status = 'PENDING'";
            } else {
                $prFilter = " WHERE pr.status = 'PENDING'";
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM password_requests pr $prFilter");
            $stmt->execute($prParams);
            $passwordRequests = $stmt->fetch()['count'];

            $absFilter = ""; $absParams = [];
            if ($me['role'] === 'MANAGER') {
                $absFilter = " JOIN users u ON a.user_id = u.id WHERE u.role = 'WORKER'";
                if ($me['center_id']) { $absFilter .= " AND u.center_id = ?"; $absParams[] = $me['center_id']; }
                if ($me['area_id']) { $absFilter .= " AND u.area_id = ?"; $absParams[] = $me['area_id']; }
                $absFilter .= " AND a.status = 'PENDING'";
            } else {
                $absFilter = " WHERE a.status = 'PENDING'";
            }
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM absences a $absFilter");
            $stmt->execute($absParams);
            $pendingAbsences = $stmt->fetch()['count'];

            // 5. Total de personas que han fichado hoy en algún momento (En Jornada)
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT c.user_id) as count 
                FROM clocks c
                JOIN users u ON c.user_id = u.id
                WHERE c.date = ? $filter
            ");
            $stmt->execute(array_merge([$today], $params));
            $totalTodayCount = $stmt->fetch()['count'];

            ob_clean();
            sendResponse('success', 'Stats', [
                'active_count' => count($activeNow),
                'active_list' => $activeNow,
                'missing_list' => $missingWorkers,
                'pending_requests' => $pendingRequests, 
                'password_requests' => $passwordRequests,
                'pending_absences' => $pendingAbsences,
                'incidents' => count($incidentList), 
                'incident_list' => $incidentList,
                'total_today_count' => $totalTodayCount
            ]);
            break;

        case 'get_all_clocks':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $startDate = $_GET['start_date'] ?? null;
            $endDate = $_GET['end_date'] ?? null;
            $workerId = $_GET['user_id'] ?? null;
            
            $query = "SELECT c.*, u.name as worker_name, s.name as shift_name 
                      FROM clocks c 
                      JOIN users u ON c.user_id = u.id 
                      LEFT JOIN shifts s ON c.shift_id = s.id 
                      WHERE 1=1";
            $params = [];

            if ($me['role'] === 'MANAGER') {
                $query .= " AND u.role = 'WORKER'";
                if ($me['center_id']) { $query .= " AND u.center_id = " . intval($me['center_id']); }
                if ($me['area_id']) { $query .= " AND u.area_id = " . intval($me['area_id']); }
            }
            
            if (!empty($startDate)) {
                $query .= " AND c.date >= ?";
                $params[] = $startDate;
            }
            if (!empty($endDate)) {
                $query .= " AND c.date <= ?";
                $params[] = $endDate;
            }
            
            if (empty($startDate) && empty($endDate)) {
                $date = $_GET['date'] ?? date('Y-m-d');
                $query .= " AND c.date = ?";
                $params[] = $date;
            }
            
            if ($workerId) {
                $query .= " AND c.user_id = ?";
                $params[] = $workerId;
            }
            
            $stmt = $pdo->prepare($query . " ORDER BY c.date DESC, c.real_time DESC");
            $stmt->execute($params);
            ob_clean();
            sendResponse('success', 'Clocks list', $stmt->fetchAll());
            break;

        case 'get_absences_requests':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();
            
            $filter = ""; $params = [];
            if ($me['role'] === 'MANAGER') {
                if ($me['center_id']) { $filter .= " AND u.center_id = ?"; $params[] = $me['center_id']; }
                if ($me['area_id']) { $filter .= " AND u.area_id = ?"; $params[] = $me['area_id']; }
            }
            
            $stmt = $pdo->prepare("
                SELECT a.*, u.name as worker_name 
                FROM absences a 
                JOIN users u ON a.user_id = u.id 
                WHERE 1=1 $filter 
                ORDER BY a.status = 'PENDING' DESC, a.start_date DESC
            ");
            $stmt->execute($params);
            ob_clean();
            sendResponse('success', 'Solicitudes de ausencias', $stmt->fetchAll(PDO::FETCH_ASSOC));
            break;

        case 'process_absence':
            $id = intval($input['id'] ?? 0);
            $decision = $input['decision'] ?? '';
            
            if (empty($id) || !in_array($decision, ['APPROVED', 'REJECTED'])) {
                sendResponse('error', 'Parámetros inválidos');
                break;
            }
            
            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("
                    SELECT a.user_id, a.start_date, a.end_date, a.type, u.center_id, u.area_id, u.role 
                    FROM absences a 
                    JOIN users u ON a.user_id = u.id 
                    WHERE a.id = ?
                ");
                $stmt->execute([$id]);
                $absence = $stmt->fetch();
                
                if (!$absence) {
                    sendResponse('error', 'Solicitud no encontrada');
                    $pdo->rollBack();
                    break;
                }

                if ($me['role'] === 'MANAGER') {
                    if ($absence['role'] !== 'WORKER') {
                        throw new Exception('No autorizado.');
                    }
                    if ($me['center_id'] && intval($absence['center_id']) !== intval($me['center_id'])) {
                        throw new Exception('No autorizado.');
                    }
                    if ($me['area_id'] && intval($absence['area_id']) !== intval($me['area_id'])) {
                        throw new Exception('No autorizado.');
                    }
                }
                
                $stmt = $pdo->prepare("UPDATE absences SET status = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
                $stmt->execute([$decision, $currentUserId, $id]);
                
                $decisionLabel = $decision === 'APPROVED' ? 'APROBADA' : 'RECHAZADA';
                $typeLabel = $absence['type'] === 'VACATION' ? 'Vacaciones' : ($absence['type'] === 'SICK_LEAVE' ? 'Baja Médica' : 'Días Personales');
                $msg = "Tu solicitud de $typeLabel del {$absence['start_date']} al {$absence['end_date']} ha sido $decisionLabel.";
                
                $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type, action_page) VALUES (?, ?, ?, 'history')");
                $notifType = $decision === 'APPROVED' ? 'SUCCESS' : 'DANGER';
                $notif->execute([$absence['user_id'], $msg, $notifType]);
                
                $pdo->commit();
                logAction($pdo, $currentUserId, "Procesó solicitud de ausencia ID $id como $decision");
                ob_clean();
                sendResponse('success', "Solicitud procesada correctamente como $decision");
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'get_all_incidents':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $date = $_GET['date'] ?? null;
            $workerId = $_GET['user_id'] ?? null;
            $query = "SELECT c.*, u.name as worker_name, u.mandatory_entry_time 
                      FROM clocks c 
                      JOIN users u ON c.user_id = u.id 
                      WHERE c.is_incident = 1";
            $params = [];

            if ($me['role'] === 'MANAGER') {
                $query .= " AND u.role = 'WORKER'";
                if ($me['center_id']) { $query .= " AND u.center_id = " . intval($me['center_id']); }
                if ($me['area_id']) { $query .= " AND u.area_id = " . intval($me['area_id']); }
            }

            if ($date) { $query .= " AND c.date = ?"; $params[] = $date; }
            if ($workerId) { $query .= " AND c.user_id = ?"; $params[] = $workerId; }
            
            $stmt = $pdo->prepare($query . " ORDER BY c.date DESC, c.real_time DESC");
            $stmt->execute($params);
            ob_clean();
            sendResponse('success', 'Incidents list', $stmt->fetchAll());
            break;

        case 'get_consolidated_data':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $month = $_GET['month'] ?? date('m');
            $year = $_GET['year'] ?? date('Y');

            // 1. Resumen por trabajador (Horas, Incidencias, Solicitudes)
            $stmt = $pdo->prepare("
                SELECT u.id, u.name, u.dni, 
                (SELECT COUNT(*) FROM clocks c WHERE c.user_id = u.id AND MONTH(c.date) = ? AND YEAR(c.date) = ?) as total_clocks,
                (SELECT COUNT(*) FROM clocks c WHERE c.user_id = u.id AND MONTH(c.date) = ? AND YEAR(c.date) = ? AND c.is_incident = 1) as total_incidents,
                (SELECT COUNT(*) FROM requests r WHERE r.user_id = u.id AND MONTH(r.date) = ? AND YEAR(r.date) = ? AND r.status = 'APPROVED') as total_requests
                FROM users u 
                WHERE u.status = 'ACTIVE'
                ORDER BY u.name ASC
            ");
            $stmt->execute([$month, $year, $month, $year, $month, $year]);
            $summary = $stmt->fetchAll();

            // 2. Todos los fichajes detallados del mes
            $stmt = $pdo->prepare("
                SELECT c.*, u.name as worker_name, s.name as shift_name 
                FROM clocks c 
                JOIN users u ON c.user_id = u.id 
                LEFT JOIN shifts s ON c.shift_id = s.id 
                WHERE MONTH(c.date) = ? AND YEAR(c.date) = ?
                ORDER BY u.name ASC, c.date ASC, c.real_time ASC
            ");
            $stmt->execute([$month, $year]);
            $all_clocks = $stmt->fetchAll();

            ob_clean();
            sendResponse('success', 'Consolidated data', [
                'summary' => $summary,
                'clocks' => $all_clocks,
                'period' => ['month' => $month, 'year' => $year]
            ]);
            break;

        case 'get_report_data':
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();

            $workerId = $_GET['user_id'] ?? null;
            $month = $_GET['month'] ?? date('m');
            $year = $_GET['year'] ?? date('Y');

            if (!$workerId) throw new Exception('Debes seleccionar un trabajador');

            // Datos del trabajador
            $stmt = $pdo->prepare("SELECT name, dni, center_id, area_id, role FROM users WHERE id = ?");
            $stmt->execute([$workerId]);
            $worker = $stmt->fetch();

            if ($me['role'] === 'MANAGER') {
                if (!$worker || $worker['role'] !== 'WORKER') {
                    throw new Exception('No autorizado para ver este trabajador.');
                }
                if ($me['center_id'] && intval($worker['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado para ver este trabajador.');
                }
                if ($me['area_id'] && intval($worker['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado para ver este trabajador.');
                }
            }

            // Fichajes del mes
            $stmt = $pdo->prepare("
                SELECT c.*, s.name as shift_name 
                FROM clocks c 
                LEFT JOIN shifts s ON c.shift_id = s.id 
                WHERE c.user_id = ? AND MONTH(c.date) = ? AND YEAR(c.date) = ?
                ORDER BY c.date ASC, c.real_time ASC
            ");
            $stmt->execute([$workerId, $month, $year]);
            $clocks = $stmt->fetchAll();

            // Buscar firma del mes si existe
            $stmtSig = $pdo->prepare("SELECT signature_data, signed_at FROM monthly_signatures WHERE user_id = ? AND year = ? AND month = ?");
            $stmtSig->execute([$workerId, $year, $month]);
            $signature = $stmtSig->fetch() ?: null;

            ob_clean();
            sendResponse('success', 'Report data', [
                'worker' => $worker,
                'clocks' => $clocks,
                'period' => ['month' => $month, 'year' => $year],
                'signature' => $signature
            ]);
            break;

        case 'resolve_incident':
            $id = $input['id'];
            $status = $input['status']; // JUSTIFIED, UNJUSTIFIED
            $comment = cleanInput($input['comment'] ?? '');

            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            $stmt = $pdo->prepare("
                SELECT c.user_id, u.center_id, u.area_id, u.role
                FROM clocks c
                JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$id]);
            $clockRec = $stmt->fetch();

            if (!$clockRec) {
                sendResponse('error', 'Fichaje no encontrado');
                break;
            }

            if ($me['role'] === 'MANAGER') {
                if ($clockRec['role'] !== 'WORKER') {
                    throw new Exception('No autorizado.');
                }
                if ($me['center_id'] && intval($clockRec['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado.');
                }
                if ($me['area_id'] && intval($clockRec['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado.');
                }
            }
            
            $stmt = $pdo->prepare("UPDATE clocks SET incident_status = ?, incident_comment = ? WHERE id = ?");
            $stmt->execute([$status, $comment, $id]);
            
            logAction($pdo, $_SESSION['user_id'], "Resolvió incidencia ID: $id como $status");
            ob_clean();
            sendResponse('success', 'Incidencia actualizada correctamente');
            break;

        case 'edit_clock':
            $id = $input['id'];
            $real_time = $input['real_time'];
            $registered_time = $input['registered_time'];
            $reason = cleanInput($input['reason'] ?? '');

            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            $stmt = $pdo->prepare("
                SELECT c.user_id, u.center_id, u.area_id, u.role
                FROM clocks c
                JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$id]);
            $clockRec = $stmt->fetch();

            if (!$clockRec) {
                sendResponse('error', 'Fichaje no encontrado');
                break;
            }

            if ($me['role'] === 'MANAGER') {
                if ($clockRec['role'] !== 'WORKER') {
                    throw new Exception('No autorizado.');
                }
                if ($me['center_id'] && intval($clockRec['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado.');
                }
                if ($me['area_id'] && intval($clockRec['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado.');
                }
            }

            $stmt = $pdo->prepare("UPDATE clocks SET real_time = ?, registered_time = ?, modification_reason = ?, approved_by = ?, approved_at = NOW(), status = 'VALIDATED' WHERE id = ?");
            $stmt->execute([$real_time, $registered_time, $reason, $_SESSION['user_id'], $id]);
            logAction($pdo, $_SESSION['user_id'], "Editó fichaje ID: $id");
            ob_clean();
            sendResponse('success', 'Fichaje actualizado correctamente');
            break;

        case 'get_centers':
            $stmt = $pdo->query("SELECT * FROM centers ORDER BY name ASC");
            ob_clean();
            sendResponse('success', 'Centers', $stmt->fetchAll());
            break;

        case 'save_center':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'] ?? null;
            $name = cleanInput($input['name'] ?? '');
            $latitude = (isset($input['latitude']) && $input['latitude'] !== '') ? floatval($input['latitude']) : null;
            $longitude = (isset($input['longitude']) && $input['longitude'] !== '') ? floatval($input['longitude']) : null;
            $geofence_radius = (isset($input['geofence_radius']) && $input['geofence_radius'] !== '') ? intval($input['geofence_radius']) : 100;
            
            if ($id) {
                $stmt = $pdo->prepare("UPDATE centers SET name = ?, latitude = ?, longitude = ?, geofence_radius = ? WHERE id = ?");
                $stmt->execute([$name, $latitude, $longitude, $geofence_radius, $id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO centers (name, latitude, longitude, geofence_radius) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $latitude, $longitude, $geofence_radius]);
            }
            ob_clean();
            sendResponse('success', 'Centro guardado');
            break;

        case 'delete_center':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'] ?? null;
            if (!$id) sendResponse('error', 'ID no proporcionado');
            $stmt = $pdo->prepare("DELETE FROM centers WHERE id = ?");
            $stmt->execute([$id]);
            ob_clean(); sendResponse('success', 'Centro eliminado');
            break;

        case 'get_areas':
            $stmt = $pdo->query("SELECT * FROM areas ORDER BY name ASC");
            ob_clean(); sendResponse('success', 'Áreas listadas', $stmt->fetchAll());
            break;

        case 'save_area':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'] ?? null; $name = cleanInput($input['name']);
            if ($id) { $stmt = $pdo->prepare("UPDATE areas SET name = ? WHERE id = ?"); $stmt->execute([$name, $id]); }
            else { $stmt = $pdo->prepare("INSERT INTO areas (name) VALUES (?)"); $stmt->execute([$name]); }
            ob_clean(); sendResponse('success', 'Área guardada');
            break;

        case 'delete_area':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'] ?? null;
            if (!$id) sendResponse('error', 'ID no proporcionado');
            $stmt = $pdo->prepare("DELETE FROM areas WHERE id = ?");
            $stmt->execute([$id]);
            ob_clean(); sendResponse('success', 'Área eliminada');
            break;

        case 'get_requests':
            $status = $_GET['status'] ?? 'PENDING';
            $startDate = $_GET['start_date'] ?? null;
            $endDate = $_GET['end_date'] ?? null;
            
            $currentUserId = $_SESSION['user_id'];
            $stmt = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?"); $stmt->execute([$currentUserId]);
            $me = $stmt->fetch();
            
            if ($status === 'HISTORY') {
                $query = "SELECT r.*, u.name as worker_name FROM requests r JOIN users u ON r.user_id = u.id WHERE r.status != 'PENDING'";
                $params = [];
            } else {
                $query = "SELECT r.*, u.name as worker_name FROM requests r JOIN users u ON r.user_id = u.id WHERE r.status = ?";
                $params = [$status];
            }

            if (!empty($startDate)) {
                $query .= " AND r.date >= ?";
                $params[] = $startDate;
            }
            if (!empty($endDate)) {
                $query .= " AND r.date <= ?";
                $params[] = $endDate;
            }

            if ($me['role'] === 'MANAGER') {
                if ($me['center_id']) { $query .= " AND u.center_id = " . intval($me['center_id']); }
                if ($me['area_id']) { $query .= " AND u.area_id = " . intval($me['area_id']); }
            }
            $stmt = $pdo->prepare($query . " ORDER BY r.processed_at DESC, r.created_at DESC");
            $stmt->execute($params);
            ob_clean(); sendResponse('success', 'Requests list', $stmt->fetchAll());
            break;

        case 'process_request':
            $requestId = $input['id']; $action = $input['decision']; $comment = cleanInput($input['comment'] ?? '');
            $date = $input['date'] ?? null; $start_time = $input['start_time'] ?? null; $end_time = $input['end_time'] ?? null; $type = $input['type'] ?? null;
            
            $stmt = $pdo->prepare("
                SELECT r.*, u.center_id, u.area_id, u.role 
                FROM requests r
                JOIN users u ON r.user_id = u.id
                WHERE r.id = ?
            "); 
            $stmt->execute([$requestId]);
            $req = $stmt->fetch();
            if (!$req) throw new Exception('Solicitud no encontrada');

            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            if ($me['role'] === 'MANAGER') {
                if ($req['role'] !== 'WORKER') {
                    throw new Exception('No autorizado.');
                }
                if ($me['center_id'] && intval($req['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado.');
                }
                if ($me['area_id'] && intval($req['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado.');
                }
            }
            
            $pdo->beginTransaction();
            try {
                if ($action === 'APPROVED') {
                    $finalDate = $date ?: $req['date']; 
                    $finalStart = $start_time ?: $req['start_time']; 
                    $finalEnd = $end_time ?: $req['end_time']; 
                    $finalType = $type ?: $req['type'];

                    if ($finalType === 'IN' || $finalType === 'BOTH') {
                        if (empty($finalStart)) throw new Exception('Hora de entrada obligatoria');
                        $stmt = $pdo->prepare("INSERT INTO clocks (user_id, date, real_time, registered_time, type, status) VALUES (?, ?, ?, ?, 'IN', 'VALIDATED')");
                        $stmt->execute([$req['user_id'], $finalDate, $finalStart, $finalStart]);
                    }
                    if ($finalType === 'OUT' || $finalType === 'BOTH') {
                        if (empty($finalEnd)) throw new Exception('Hora de salida obligatoria');
                        $stmt = $pdo->prepare("INSERT INTO clocks (user_id, date, real_time, registered_time, type, status) VALUES (?, ?, ?, ?, 'OUT', 'VALIDATED')");
                        $stmt->execute([$req['user_id'], $finalDate, $finalEnd, $finalEnd]);
                    }
                }

                $stmt = $pdo->prepare("UPDATE requests SET status = ?, admin_comment = ?, processed_by = ?, processed_at = NOW() WHERE id = ?");
                $stmt->execute([$action, $comment, $_SESSION['user_id'], $requestId]);

                // Notificar al trabajador
                $statusText = ($action === 'APPROVED' ? 'APROBADA' : 'RECHAZADA');
                $msg = "Tu solicitud del " . date('d/m', strtotime($req['date'])) . " ha sido $statusText.";
                if ($comment) $msg .= " Nota: $comment";
                
                $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type, action_page) VALUES (?, ?, ?, 'requests')");
                $notif->execute([$req['user_id'], $msg, $action === 'APPROVED' ? 'SUCCESS' : 'DANGER']);

                $pdo->commit();
                logAction($pdo, $_SESSION['user_id'], "$statusText solicitud ID: $requestId");
                ob_clean(); sendResponse('success', 'Solicitud procesada');
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'revert_request':
            $requestId = $input['id'];
            
            $stmt = $pdo->prepare("
                SELECT r.*, u.center_id, u.area_id, u.role
                FROM requests r
                JOIN users u ON r.user_id = u.id
                WHERE r.id = ?
            ");
            $stmt->execute([$requestId]);
            $req = $stmt->fetch();
            if (!$req) throw new Exception('Solicitud no encontrada');

            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            if ($me['role'] === 'MANAGER') {
                if ($req['role'] !== 'WORKER') {
                    throw new Exception('No autorizado.');
                }
                if ($me['center_id'] && intval($req['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado.');
                }
                if ($me['area_id'] && intval($req['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado.');
                }
            }
            
            if ($req['status'] === 'PENDING') {
                throw new Exception('La solicitud ya está pendiente');
            }
            
            $pdo->beginTransaction();
            try {
                $userId = $req['user_id'];
                $date = $req['date'];
                $type = $req['type'];
                
                if ($req['status'] === 'APPROVED') {
                    if ($type === 'IN' || $type === 'BOTH') {
                        $stmt = $pdo->prepare("DELETE FROM clocks WHERE user_id = ? AND date = ? AND type = 'IN' AND status = 'VALIDATED'");
                        $stmt->execute([$userId, $date]);
                    }
                    if ($type === 'OUT' || $type === 'BOTH') {
                        $stmt = $pdo->prepare("DELETE FROM clocks WHERE user_id = ? AND date = ? AND type = 'OUT' AND status = 'VALIDATED'");
                        $stmt->execute([$userId, $date]);
                    }
                }
                
                $stmt = $pdo->prepare("UPDATE requests SET status = 'PENDING', admin_comment = NULL, processed_at = NULL, processed_by = NULL WHERE id = ?");
                $stmt->execute([$requestId]);
                
                // Notificar al trabajador
                $msg = "Tu solicitud del " . date('d/m', strtotime($date)) . " ha vuelto al estado PENDIENTE.";
                $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type, action_page) VALUES (?, ?, 'WARNING', 'requests')");
                $notif->execute([$userId, $msg]);
                
                $pdo->commit();
                logAction($pdo, $_SESSION['user_id'], "Revertida solicitud ID: $requestId a PENDIENTE");
                ob_clean(); sendResponse('success', 'Solicitud revertida a pendiente');
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'get_logs':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No tienes permisos para ver la auditoría');
            
            $userId = $_GET['user_id'] ?? null;
            $search = $_GET['search'] ?? '';
            $startDate = $_GET['start_date'] ?? null;
            $endDate = $_GET['end_date'] ?? null;
            
            $query = "SELECT l.*, u.name as user_name FROM logs l JOIN users u ON l.user_id = u.id WHERE 1=1";
            $params = [];

            if ($userId) { $query .= " AND l.user_id = ?"; $params[] = $userId; }
            if ($search) { $query .= " AND (l.action LIKE ? OR u.name LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
            if ($startDate) { $query .= " AND DATE(l.created_at) >= ?"; $params[] = $startDate; }
            if ($endDate) { $query .= " AND DATE(l.created_at) <= ?"; $params[] = $endDate; }

            $stmt = $pdo->prepare($query . " ORDER BY l.created_at DESC LIMIT 500");
            $stmt->execute($params);
            ob_clean(); sendResponse('success', 'Logs', $stmt->fetchAll());
            break;

        case 'get_shifts':
            $stmt = $pdo->query("SELECT * FROM shifts ORDER BY start_time ASC");
            ob_clean(); sendResponse('success', 'Shifts', $stmt->fetchAll());
            break;

        case 'save_shift':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'] ?? null;
            $name = cleanInput($input['name']);
            $start = $input['start_time'];
            $end = $input['end_time'];
            $grace = $input['grace_minutes'] ?? 0;
            
            if ($id) {
                $stmt = $pdo->prepare("UPDATE shifts SET name=?, start_time=?, end_time=?, grace_minutes=? WHERE id=?");
                $stmt->execute([$name, $start, $end, $grace, $id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO shifts (name, start_time, end_time, grace_minutes) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $start, $end, $grace]);
            }
            ob_clean(); sendResponse('success', 'Turno guardado');
            break;

        case 'delete_shift':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') sendResponse('error', 'No autorizado');
            $id = $input['id'];
            $stmt = $pdo->prepare("DELETE FROM shifts WHERE id = ?");
            $stmt->execute([$id]);
            ob_clean(); sendResponse('success', 'Turno eliminado');
            break;

        case 'get_password_requests':
            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();

            $query = "SELECT pr.* FROM password_requests pr";
            $params = [];

            if ($me['role'] === 'MANAGER') {
                $query .= " JOIN users u ON pr.worker_name = u.name OR pr.worker_name = u.username WHERE u.role = 'WORKER'";
                if ($me['center_id']) { $query .= " AND u.center_id = ?"; $params[] = $me['center_id']; }
                if ($me['area_id']) { $query .= " AND u.area_id = ?"; $params[] = $me['area_id']; }
                $query .= " AND pr.status = 'PENDING'";
            } else {
                $query .= " WHERE pr.status = 'PENDING'";
            }

            $stmt = $pdo->prepare($query . " ORDER BY pr.created_at DESC");
            $stmt->execute($params);
            ob_clean(); sendResponse('success', 'Password requests', $stmt->fetchAll());
            break;

        case 'delete_password_request':
            $id = $input['id'];
            
            $stmt = $pdo->prepare("SELECT * FROM password_requests WHERE id = ?");
            $stmt->execute([$id]);
            $req = $stmt->fetch();
            if (!$req) {
                sendResponse('error', 'Solicitud no encontrada');
                break;
            }

            $currentUserId = $_SESSION['user_id'];
            $stmtMe = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
            $stmtMe->execute([$currentUserId]);
            $me = $stmtMe->fetch();
            
            if ($me['role'] === 'MANAGER') {
                $stmtWorker = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE name = ? OR username = ?");
                $stmtWorker->execute([$req['worker_name'], $req['worker_name']]);
                $target = $stmtWorker->fetch();
                if (!$target || $target['role'] !== 'WORKER') {
                    throw new Exception('No autorizado.');
                }
                if ($me['center_id'] && intval($target['center_id']) !== intval($me['center_id'])) {
                    throw new Exception('No autorizado.');
                }
                if ($me['area_id'] && intval($target['area_id']) !== intval($me['area_id'])) {
                    throw new Exception('No autorizado.');
                }
            }

            $stmt = $pdo->prepare("DELETE FROM password_requests WHERE id = ?");
            $stmt->execute([$id]);
            ob_clean(); sendResponse('success', 'Solicitud eliminada');
            break;

        case 'get_backups':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') throw new Exception('No autorizado');
            require_once '../includes/backup_manager.php';
            ob_clean(); sendResponse('success', 'Backups list', list_backups());
            break;

        case 'create_backup':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') throw new Exception('No authorized');
            require_once '../includes/backup_manager.php';
            $file = create_backup($pdo);
            logAction($pdo, $_SESSION['user_id'], "Creó copia de seguridad: $file");
            ob_clean(); sendResponse('success', 'Backup creado correctamente', ['filename' => $file]);
            break;

        case 'restore_backup':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') throw new Exception('No autorizado');
            $file = $input['file'];
            require_once '../includes/backup_manager.php';
            restore_backup($pdo, $file);
            logAction($pdo, $_SESSION['user_id'], "Restauró base de datos desde: $file");
            ob_clean(); sendResponse('success', 'Base de datos restaurada correctamente');
            break;

        case 'download_backup':
            if ($_SESSION['role'] !== 'SUPER_MANAGER') throw new Exception('No autorizado');
            $file = basename($_GET['file']);
            $path = __DIR__ . '/../backups/' . $file;
            if (file_exists($path)) {
                header('Content-Description: File Transfer');
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="'.$file.'"');
                readfile($path);
                exit;
            } else {
                throw new Exception('Archivo no encontrado');
            }
            break;

        default:
            ob_clean(); sendResponse('error', 'Acción no válida');
    }
} catch (Exception $e) {
    ob_clean();
    $msg = $e->getMessage();
    if ($e instanceof PDOException && isset($e->errorInfo[1]) && $e->errorInfo[1] == 1062) {
        $msg = "El nombre de usuario o DNI ya está en uso por otro trabajador.";
    }
    sendResponse('error', 'Error en el servidor: ' . $msg);
}
exit;
