<?php
// Desactivar visualización de errores para no romper el JSON, pero loguearlos
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../config/db.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if (!checkAuth()) {
    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
    exit;
}

validateCsrf();

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (strpos($contentType, 'multipart/form-data') !== false) {
    $input = $_POST;
    $action = $_POST['action'] ?? '';
} else {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';
}
$userId = $_SESSION['user_id'];

try {
    switch ($action) {
        case 'create_request':
            $date = $input['date'] ?? '';
            $type = $input['type'] ?? '';
            $start_time = !empty($input['start_time']) ? $input['start_time'] : null;
            $end_time = !empty($input['end_time']) ? $input['end_time'] : null;
            $reason = cleanInput($input['reason'] ?? '');

            if (empty($date) || empty($type) || empty($reason)) {
                echo json_encode(['status' => 'error', 'message' => 'Faltan campos obligatorios']);
                exit;
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO requests (user_id, date, start_time, end_time, type, reason, status) VALUES (?, ?, ?, ?, ?, ?, 'PENDING')");
                $stmt->execute([$userId, $date, $start_time, $end_time, $type, $reason]);
                
                // Notificar a administradores
                $workerName = $_SESSION['name'] ?? 'Un trabajador';
                $msg = "Nueva solicitud de fichaje de: $workerName";
                
                $stmtWorker = $pdo->prepare("SELECT center_id, area_id FROM users WHERE id = ?");
                $stmtWorker->execute([$userId]);
                $workerInfo = $stmtWorker->fetch();

                $admins = $pdo->query("SELECT id, role, center_id, area_id FROM users WHERE role IN ('SUPER_MANAGER', 'MANAGER') AND status = 'ACTIVE'")->fetchAll();
                foreach ($admins as $admin) {
                    $shouldNotify = false;
                    if ($admin['role'] === 'SUPER_MANAGER') {
                        $shouldNotify = true;
                    } else if ($admin['role'] === 'MANAGER') {
                        $match = true;
                        if ($admin['center_id'] && intval($admin['center_id']) !== intval($workerInfo['center_id'])) {
                            $match = false;
                        }
                        if ($admin['area_id'] && intval($admin['area_id']) !== intval($workerInfo['area_id'])) {
                            $match = false;
                        }
                        if ($match) {
                            $shouldNotify = true;
                        }
                    }
                    
                    if ($shouldNotify) {
                        $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type, action_page) VALUES (?, ?, 'WARNING', 'admin_requests')");
                        $notif->execute([$admin['id'], $msg]);
                    }
                }

                $pdo->commit();
                logAction($pdo, $userId, 'Creó solicitud de fichaje para el día ' . $date);
                echo json_encode(['status' => 'success', 'message' => 'Solicitud guardada correctamente']);
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'get_my_history':
            $stmt = $pdo->prepare("SELECT * FROM clocks WHERE user_id = ? ORDER BY date DESC, real_time DESC LIMIT 50");
            $stmt->execute([$userId]);
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]);
            break;

        case 'upload_avatar':
            if (!isset($_FILES['avatar'])) {
                echo json_encode(['status' => 'error', 'message' => 'No se ha subido ningún archivo']);
                exit;
            }
            
            $file = $_FILES['avatar'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                echo json_encode(['status' => 'error', 'message' => 'Error al subir el archivo']);
                exit;
            }
            
            if ($file['size'] > 5 * 1024 * 1024) {
                echo json_encode(['status' => 'error', 'message' => 'El archivo supera el tamaño máximo de 5MB']);
                exit;
            }
            
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, $allowedExtensions)) {
                echo json_encode(['status' => 'error', 'message' => 'Formato de imagen no válido. Formatos permitidos: JPG, PNG, GIF, WEBP']);
                exit;
            }
            
            $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if (!in_array($mimeType, $allowedMimes)) {
                echo json_encode(['status' => 'error', 'message' => 'El tipo de archivo no corresponde a una imagen válida']);
                exit;
            }
            
            $uploadDir = '../uploads/avatars/';
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $oldAvatar = $stmt->fetchColumn();
            
            $newFileName = 'avatar_' . $userId . '_' . time() . '.' . $extension;
            $destination = $uploadDir . $newFileName;
            
            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $dbPath = 'uploads/avatars/' . $newFileName;
                
                $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                $stmt->execute([$dbPath, $userId]);
                
                if ($oldAvatar && file_exists('../' . $oldAvatar)) {
                    @unlink('../' . $oldAvatar);
                }
                
                $_SESSION['avatar'] = $dbPath;
                
                logAction($pdo, $userId, 'Actualizó su foto de perfil');
                echo json_encode(['status' => 'success', 'message' => 'Foto de perfil actualizada correctamente', 'avatar' => $dbPath]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Error al mover el archivo subido']);
            }
            break;

        case 'delete_avatar':
            $stmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $oldAvatar = $stmt->fetchColumn();
            
            $stmt = $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?");
            $stmt->execute([$userId]);
            
            if ($oldAvatar && file_exists('../' . $oldAvatar)) {
                @unlink('../' . $oldAvatar);
            }
            
            $_SESSION['avatar'] = null;
            
            logAction($pdo, $userId, 'Eliminó su foto de perfil');
            echo json_encode(['status' => 'success', 'message' => 'Foto de perfil eliminada correctamente']);
            break;

        case 'save_monthly_signature':
            $year = intval($input['year'] ?? 0);
            $month = intval($input['month'] ?? 0);
            $sigData = $input['signature_data'] ?? '';

            if (!$year || !$month || empty($sigData)) {
                echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros obligatorios']);
                exit;
            }

            // Guardar o actualizar la firma en la base de datos
            $stmt = $pdo->prepare("
                INSERT INTO monthly_signatures (user_id, year, month, signature_data, signed_at) 
                VALUES (?, ?, ?, ?, NOW()) 
                ON DUPLICATE KEY UPDATE signature_data = VALUES(signature_data), signed_at = NOW()
            ");
            $stmt->execute([$userId, $year, $month, $sigData]);

            logAction($pdo, $userId, "Firmó digitalmente la hoja de registro del mes $month/$year");
            echo json_encode(['status' => 'success', 'message' => 'Registro mensual firmado correctamente']);
            break;

        case 'request_absence':
            $startDate = $input['start_date'] ?? '';
            $endDate = $input['end_date'] ?? '';
            $type = $input['type'] ?? '';
            $reason = cleanInput($input['reason'] ?? '');

            if (empty($startDate) || empty($endDate) || empty($type)) {
                echo json_encode(['status' => 'error', 'message' => 'Faltan campos obligatorios para la solicitud de ausencia']);
                exit;
            }

            if ($startDate > $endDate) {
                echo json_encode(['status' => 'error', 'message' => 'La fecha de inicio no puede ser posterior a la fecha de fin']);
                exit;
            }

            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare("INSERT INTO absences (user_id, start_date, end_date, type, reason, status) VALUES (?, ?, ?, ?, ?, 'PENDING')");
                $stmt->execute([$userId, $startDate, $endDate, $type, $reason]);
                
                // Notificar a administradores
                $workerName = $_SESSION['name'] ?? 'Un trabajador';
                $typeLabel = $type === 'VACATION' ? 'Vacaciones' : ($type === 'SICK_LEAVE' ? 'Baja Médica' : 'Días Personales');
                $msg = "Nueva solicitud de $typeLabel de: $workerName ($startDate al $endDate)";
                
                $stmtWorker = $pdo->prepare("SELECT center_id, area_id FROM users WHERE id = ?");
                $stmtWorker->execute([$userId]);
                $workerInfo = $stmtWorker->fetch();

                $admins = $pdo->query("SELECT id, role, center_id, area_id FROM users WHERE role IN ('SUPER_MANAGER', 'MANAGER') AND status = 'ACTIVE'")->fetchAll();
                foreach ($admins as $admin) {
                    $shouldNotify = false;
                    if ($admin['role'] === 'SUPER_MANAGER') {
                        $shouldNotify = true;
                    } else if ($admin['role'] === 'MANAGER') {
                        $match = true;
                        if ($admin['center_id'] && intval($admin['center_id']) !== intval($workerInfo['center_id'])) {
                            $match = false;
                        }
                        if ($admin['area_id'] && intval($admin['area_id']) !== intval($workerInfo['area_id'])) {
                            $match = false;
                        }
                        if ($match) {
                            $shouldNotify = true;
                        }
                    }
                    
                    if ($shouldNotify) {
                        $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type, action_page) VALUES (?, ?, 'WARNING', 'admin_absences')");
                        $notif->execute([$admin['id'], $msg]);
                    }
                }

                $pdo->commit();
                logAction($pdo, $userId, "Solicitó ausencia ($typeLabel) del $startDate al $endDate");
                echo json_encode(['status' => 'success', 'message' => 'Solicitud de ausencia guardada correctamente']);
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;

        case 'get_my_absences':
            $stmt = $pdo->prepare("SELECT * FROM absences WHERE user_id = ? ORDER BY start_date DESC");
            $stmt->execute([$userId]);
            echo json_encode(['status' => 'success', 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
            break;

        case 'get_monthly_signature':
            $targetUserId = intval($input['user_id'] ?? $userId);
            $year = intval($input['year'] ?? 0);
            $month = intval($input['month'] ?? 0);

            // Si es un trabajador normal, solo puede ver su propia firma
            if ($targetUserId !== $userId && $_SESSION['role'] === 'WORKER') {
                echo json_encode(['status' => 'error', 'message' => 'No autorizado para ver firmas ajenas']);
                exit;
            }

            // Si es un manager, solo puede ver firmas de sus trabajadores
            if ($_SESSION['role'] === 'MANAGER') {
                $stmtMe = $pdo->prepare("SELECT center_id, area_id FROM users WHERE id = ?");
                $stmtMe->execute([$userId]);
                $me = $stmtMe->fetch();

                $stmtTarget = $pdo->prepare("SELECT center_id, area_id, role FROM users WHERE id = ?");
                $stmtTarget->execute([$targetUserId]);
                $targetWorker = $stmtTarget->fetch();

                if (!$targetWorker || $targetWorker['role'] !== 'WORKER') {
                    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
                    exit;
                }
                if ($me['center_id'] && intval($targetWorker['center_id']) !== intval($me['center_id'])) {
                    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
                    exit;
                }
                if ($me['area_id'] && intval($targetWorker['area_id']) !== intval($me['area_id'])) {
                    echo json_encode(['status' => 'error', 'message' => 'No autorizado']);
                    exit;
                }
            }

            $stmt = $pdo->prepare("SELECT signature_data, signed_at FROM monthly_signatures WHERE user_id = ? AND year = ? AND month = ?");
            $stmt->execute([$targetUserId, $year, $month]);
            $sig = $stmt->fetch();

            echo json_encode([
                'status' => 'success',
                'data' => $sig ?: null
            ]);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Acción no válida: ' . $action]);
    }
} catch (Exception $e) {
    // Si llegamos aquí, es probable que falten las columnas start_time/end_time en la DB
    echo json_encode([
        'status' => 'error', 
        'message' => 'Error en el servidor: ' . $e->getMessage(),
        'debug' => 'Asegúrate de haber ejecutado el ALTER TABLE en la base de datos'
    ]);
}
exit;
