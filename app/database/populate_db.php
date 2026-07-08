<?php
/**
 * Script de carga de datos de prueba para Control de Horas (Trasiego)
 * Rellena las tablas con registros correspondientes al mes de Junio de 2026.
 * 
 * Uso desde CLI: php app/database/populate_db.php
 */

// Evitar cortes por tiempo de ejecución en cargas masivas
set_time_limit(300);

// Incluir configuración de base de datos
require_once __DIR__ . '/../config/db.php';

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    header('Content-Type: text/plain; charset=utf-8');
}

echo "=========================================================\n";
echo " INICIANDO CARGA DE DATOS DE PRUEBA (JUNIO 2026)\n";
echo "=========================================================\n\n";

try {
    // 1. Limpieza de tablas previas desactivando integridad referencial
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    echo "[+] Desactivando llaves foráneas para limpieza...\n";

    $tables = ['absences', 'monthly_signatures', 'password_requests', 'logs', 'notifications', 'requests', 'clocks', 'users', 'shifts', 'areas', 'centers'];
    foreach ($tables as $table) {
        $pdo->exec("TRUNCATE TABLE `$table` ");
        echo "    - Tabla `$table` truncada con éxito.\n";
    }

    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    echo "[+] Integridad de llaves foráneas reactivada.\n\n";

    // Iniciar transacción atómica para la carga
    $pdo->beginTransaction();

    // 2. Carga de Centros
    echo "[+] Insertando centros de trabajo...\n";
    $has_geoloc = false;
    try {
        $pdo->query("SELECT latitude FROM centers LIMIT 1");
        $has_geoloc = true;
    } catch (Exception $e) {
        $has_geoloc = false;
    }

    if ($has_geoloc) {
        $centers = [
            [1, 'Restaurante Montaña', 40.4167754, -3.7037902, 150],
            [2, 'Restaurante Mar', 41.3850639, 2.1734035, 150],
            [3, 'Oficinas', 40.429913, -3.701123, 100]
        ];
        $stmt = $pdo->prepare("INSERT INTO centers (id, name, latitude, longitude, geofence_radius) VALUES (?, ?, ?, ?, ?)");
    } else {
        $centers = [
            [1, 'Restaurante Montaña'],
            [2, 'Restaurante Mar'],
            [3, 'Oficinas']
        ];
        $stmt = $pdo->prepare("INSERT INTO centers (id, name) VALUES (?, ?)");
    }

    foreach ($centers as $center) {
        $stmt->execute($center);
        echo "    - Centro: {$center[1]}\n";
    }

    // 3. Carga de Áreas / Departamentos
    echo "\n[+] Insertando áreas/departamentos...\n";
    $areas = [
        [1, 'Cocina'],
        [2, 'Barra'],
        [3, 'Sala'],
        [4, 'Oficinas']
    ];
    $stmt = $pdo->prepare("INSERT INTO areas (id, name) VALUES (?, ?)");
    foreach ($areas as $area) {
        $stmt->execute($area);
        echo "    - Área: {$area[1]}\n";
    }

    // 4. Carga de Turnos
    echo "\n[+] Insertando turnos de trabajo...\n";
    $shifts = [
        [1, 'Turno de Mañana', '08:00:00', '16:00:00', 15],
        [2, 'Turno Central (Oficina)', '09:00:00', '18:00:00', 15],
        [3, 'Turno de Tarde / Noche', '16:00:00', '00:00:00', 15]
    ];
    $stmt = $pdo->prepare("INSERT INTO shifts (id, name, start_time, end_time, grace_minutes) VALUES (?, ?, ?, ?, ?)");
    foreach ($shifts as $shift) {
        $stmt->execute($shift);
        echo "    - Turno: {$shift[1]} ({$shift[2]} - {$shift[3]})\n";
    }

    // 5. Carga de Usuarios (encriptados con BCRYPT, contraseña: Password123)
    echo "\n[+] Generando usuarios y credenciales...\n";
    $password_hash = password_hash('Password123', PASSWORD_DEFAULT);
    $users = [
        // id, name, dni, username, password, role, center_id, area_id, mandatory_entry_time, status
        [1, 'Administrador General', '12345678A', 'superadmin', $password_hash, 'SUPER_MANAGER', 3, 4, '09:00:00', 'ACTIVE'],
        [2, 'Carlos Mendoza', '87654321B', 'manager.montana', $password_hash, 'MANAGER', 1, 3, '09:00:00', 'ACTIVE'],
        [3, 'Laura Gómez', '56781234C', 'manager.mar', $password_hash, 'MANAGER', 2, 2, '16:00:00', 'ACTIVE'],
        [4, 'Javier López', '23456789D', 'worker.cocina1', $password_hash, 'WORKER', 1, 1, '08:00:00', 'ACTIVE'],
        [5, 'Sofía Ruiz', '34567890E', 'worker.barra1', $password_hash, 'WORKER', 2, 2, '16:00:00', 'ACTIVE'],
        [6, 'Alejandro Silva', '45678901F', 'worker.sala1', $password_hash, 'WORKER', 1, 3, '16:00:00', 'ACTIVE'],
        [7, 'Ana Martínez', '56789012G', 'worker.oficina1', $password_hash, 'WORKER', 3, 4, '09:00:00', 'ACTIVE'],
        [8, 'Mateo Torres', '67890123H', 'worker.cocina2', $password_hash, 'WORKER', 2, 1, '08:00:00', 'ACTIVE'],
        [9, 'Lucía Fernández', '78901234I', 'worker.sala2', $password_hash, 'WORKER', 2, 3, '16:00:00', 'ACTIVE']
    ];
    $stmt = $pdo->prepare("INSERT INTO users (id, name, dni, username, password, role, center_id, area_id, mandatory_entry_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($users as $user) {
        $stmt->execute($user);
        echo "    - Usuario: {$user[1]} (username: {$user[3]} | rol: {$user[5]})\n";
    }

    // 6. Generación de Fichajes (Clocks)
    echo "\n[+] Generando registros de fichaje para Junio 2026 (1 al 25)...\n";
    
    // Preparar inserción de fichajes
    $clock_stmt = $pdo->prepare("INSERT INTO clocks (user_id, date, real_time, registered_time, type, shift_id, is_auto_adjusted, is_incident, incident_type, incident_status, incident_comment, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    // Definición de trabajadores para el generador
    // user_id => [shift_id, mandatory_entry_time]
    $workers = [
        4 => [1, '08:00:00'], // Javier - Cocina, Mañana
        5 => [3, '16:00:00'], // Sofía - Barra, Tarde/Noche
        6 => [3, '16:00:00'], // Alejandro - Sala, Tarde/Noche
        7 => [2, '09:00:00'], // Ana - Oficina, Central
        8 => [1, '08:00:00'], // Mateo - Cocina, Mañana
        9 => [3, '16:00:00']  // Lucía - Sala, Tarde/Noche
    ];

    $start_date = new DateTime('2026-06-01');
    $end_date = new DateTime('2026-06-25');
    $interval = new DateInterval('P1D');
    $period = new DatePeriod($start_date, $interval, $end_date->modify('+1 day'));

    $clocks_count = 0;

    foreach ($period as $dt) {
        $date = $dt->format('Y-m-d');
        $day_of_week = (int)$dt->format('N'); // 1 = lunes, 7 = domingo
        
        // Excluir fines de semana (sábado y domingo)
        if ($day_of_week > 5) {
            continue;
        }

        foreach ($workers as $user_id => $info) {
            $shift_id = $info[0];
            $mandatory_time = $info[1];

            $is_absent = false;
            $has_custom_clock = false;
            
            // --- CASOS ESPECIALES Y DE CONTROL ---
            
            // 1. Javier López (Cocina 1)
            if ($user_id === 4) {
                if ($date === '2026-06-04') {
                    // Retraso Justificado
                    insertClock($clock_stmt, 4, $date, '08:23:00', '08:23:00', 'IN', 1, 0, 1, 'LATE', 'JUSTIFIED', 'Retraso de metro Línea 1, aporta justificante oficial');
                    insertClock($clock_stmt, 4, $date, '16:05:00', '16:05:00', 'OUT', 1, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-12') {
                    // Olvido de salida
                    insertClock($clock_stmt, 4, $date, '07:55:00', '08:00:00', 'IN', 1, 1, 0, 'NONE', null, null);
                    $clocks_count += 1;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-18') {
                    // Retraso Injustificado
                    insertClock($clock_stmt, 4, $date, '08:14:00', '08:14:00', 'IN', 1, 0, 1, 'LATE', 'UNJUSTIFIED', 'No aporta justificación alguna');
                    insertClock($clock_stmt, 4, $date, '16:02:00', '16:02:00', 'OUT', 1, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-25') {
                    // Retraso sin resolver (Pendiente)
                    insertClock($clock_stmt, 4, $date, '08:35:00', '08:35:00', 'IN', 1, 0, 1, 'LATE', 'PENDING', null);
                    insertClock($clock_stmt, 4, $date, '16:00:00', '16:00:00', 'OUT', 1, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                }
            }

            // 2. Sofía Ruiz (Barra 1)
            if ($user_id === 5) {
                if ($date === '2026-06-09') {
                    // Retraso Justificado
                    insertClock($clock_stmt, 5, $date, '16:45:00', '16:45:00', 'IN', 3, 0, 1, 'LATE', 'JUSTIFIED', 'Tráfico denso por tormenta, aviso previo por teléfono');
                    insertClock($clock_stmt, 5, $date, '00:05:00', '00:05:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-19') {
                    // Turno recuperado mediante solicitud de fichaje aprobada
                    insertClock($clock_stmt, 5, $date, '16:00:00', '16:00:00', 'IN', 3, 0, 0, 'NONE', null, null, 'VALIDATED');
                    insertClock($clock_stmt, 5, $date, '00:05:00', '00:05:00', 'OUT', 3, 0, 0, 'NONE', null, null, 'VALIDATED');
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-23') {
                    // Retraso Pendiente
                    insertClock($clock_stmt, 5, $date, '16:22:00', '16:22:00', 'IN', 3, 0, 1, 'LATE', 'PENDING', null);
                    insertClock($clock_stmt, 5, $date, '00:00:00', '00:00:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                }
            }

            // 3. Alejandro Silva (Sala 1)
            if ($user_id === 6) {
                if ($date === '2026-06-03') {
                    // Retraso Justificado
                    insertClock($clock_stmt, 6, $date, '16:30:00', '16:30:00', 'IN', 3, 0, 1, 'LATE', 'JUSTIFIED', 'Cita médica reprogramada, justificante adjuntado');
                    insertClock($clock_stmt, 6, $date, '00:10:00', '00:10:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-10') {
                    // Horas Extraordinarias (Sale tarde)
                    insertClock($clock_stmt, 6, $date, '15:58:00', '16:00:00', 'IN', 3, 1, 0, 'NONE', null, null);
                    insertClock($clock_stmt, 6, $date, '01:30:00', '01:30:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-17') {
                    // Retraso Injustificado
                    insertClock($clock_stmt, 6, $date, '16:18:00', '16:18:00', 'IN', 3, 0, 1, 'LATE', 'UNJUSTIFIED', 'No aporta justificación.');
                    insertClock($clock_stmt, 6, $date, '00:05:00', '00:05:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-24') {
                    // Ausente de fichajes (Offline, tiene solicitud de fichaje pendiente)
                    $has_custom_clock = true;
                }
            }

            // 4. Ana Martínez (Oficinas)
            if ($user_id === 7) {
                if ($date === '2026-06-15') {
                    // Retraso Justificado
                    insertClock($clock_stmt, 7, $date, '09:42:00', '09:42:00', 'IN', 2, 0, 1, 'LATE', 'JUSTIFIED', 'Visita autorizada a gestoría externa a primera hora');
                    insertClock($clock_stmt, 7, $date, '18:05:00', '18:05:00', 'OUT', 2, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-22' || $date === '2026-06-23') {
                    // Ausencia justificada por baja médica / indisposición (Sin registros de fichaje)
                    $is_absent = true;
                    $has_custom_clock = true;
                }
            }

            // 5. Mateo Torres (Cocina 2)
            if ($user_id === 8) {
                if ($date === '2026-06-10') {
                    // Retraso Pendiente
                    insertClock($clock_stmt, 8, $date, '08:28:00', '08:28:00', 'IN', 1, 0, 1, 'LATE', 'PENDING', null);
                    insertClock($clock_stmt, 8, $date, '16:03:00', '16:03:00', 'OUT', 1, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                } elseif ($date === '2026-06-24') {
                    // Retraso Pendiente
                    insertClock($clock_stmt, 8, $date, '08:12:00', '08:12:00', 'IN', 1, 0, 1, 'LATE', 'PENDING', null);
                    insertClock($clock_stmt, 8, $date, '16:00:00', '16:00:00', 'OUT', 1, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                }
            }

            // 6. Lucía Fernández (Sala 2)
            if ($user_id === 9) {
                if ($date === '2026-06-12') {
                    // Retraso Justificado
                    insertClock($clock_stmt, 9, $date, '16:35:00', '16:35:00', 'IN', 3, 0, 1, 'LATE', 'JUSTIFIED', 'Avería mecánica en su moto, entrega resguardo del taller');
                    insertClock($clock_stmt, 9, $date, '00:05:00', '00:05:00', 'OUT', 3, 0, 0, 'NONE', null, null);
                    $clocks_count += 2;
                    $has_custom_clock = true;
                }
            }

            // Generar fichaje estándar si no es un caso particular o ausencia
            if (!$has_custom_clock && !$is_absent) {
                // Entrada: aleatoria entre -15 min y +5 min
                $minutes_offset = rand(-15, 5);
                
                $base_time = strtotime($mandatory_time);
                $real_time_stamp = $base_time + ($minutes_offset * 60) + rand(0, 59);
                $real_time = date('H:i:s', $real_time_stamp);

                $registered_time = $real_time;
                $is_adjusted = 0;
                $is_incident = 0;
                $incident_type = 'NONE';

                if ($minutes_offset < 0) {
                    // Temprano: autoajusta la hora registrada a la hora obligatoria
                    $registered_time = $mandatory_time;
                    $is_adjusted = 1;
                }

                // Salida: aleatoria entre 0 min y +15 min después de 8 horas de turno
                $out_base_time = $base_time + (8 * 3600);
                $out_offset = rand(0, 15);
                $out_time_stamp = $out_base_time + ($out_offset * 60) + rand(0, 59);
                $out_time = date('H:i:s', $out_time_stamp);

                // Insertar Entrada
                insertClock($clock_stmt, $user_id, $date, $real_time, $registered_time, 'IN', $shift_id, $is_adjusted, $is_incident, $incident_type, null, null);
                
                // Insertar Salida
                insertClock($clock_stmt, $user_id, $date, $out_time, $out_time, 'OUT', $shift_id, 0, 0, 'NONE', null, null);
                
                $clocks_count += 2;
            }
        }
    }

    echo "    - Generados $clocks_count fichajes correctamente.\n";

    // 7. Insertar Solicitudes de Fichaje (Requests)
    echo "\n[+] Generando solicitudes de corrección de fichajes...\n";
    $requests = [
        // id, user_id, date, start_time, end_time, type, reason, status, admin_comment, processed_by, processed_at, created_at
        [1, 4, '2026-06-12', null, '16:00:00', 'OUT', 'Olvidé fichar la salida al terminar el turno', 'PENDING', null, null, null, '2026-06-12 16:30:00'],
        [2, 5, '2026-06-19', '16:00:00', '00:05:00', 'IN', 'Problemas de cobertura en el móvil, fichaje de entrada no registrado', 'APPROVED', 'Fichaje de entrada aprobado tras comprobar presencia física en barra.', 3, '2026-06-20 10:00:00', '2026-06-19 23:55:00'],
        [3, 6, '2026-06-24', '16:00:00', '00:00:00', 'BOTH', 'Batería del móvil agotada durante el turno y no pude fichar', 'PENDING', null, null, null, '2026-06-24 10:00:00']
    ];
    $stmt = $pdo->prepare("INSERT INTO requests (id, user_id, date, start_time, end_time, type, reason, status, admin_comment, processed_by, processed_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($requests as $req) {
        $stmt->execute($req);
        echo "    - Solicitud ID {$req[0]}: Trabajador ID {$req[1]} en fecha {$req[2]} ({$req[7]})\n";
    }

    // 8. Insertar Notificaciones
    echo "\n[+] Generando alertas y notificaciones del sistema...\n";
    $notifications = [
        // id, user_id, message, type, action_page, is_read, created_at
        [1, 4, 'Tu solicitud de fichaje del 12/06 sigue pendiente de revisión.', 'WARNING', 'requests', 0, '2026-06-15 09:00:00'],
        [2, 5, 'Tu solicitud del 19/06 ha sido APROBADA. Nota: Fichaje de entrada aprobado tras comprobar presencia física en barra.', 'SUCCESS', 'requests', 1, '2026-06-20 10:00:00'],
        [3, 3, 'Nueva solicitud de fichaje de: Sofía Ruiz', 'WARNING', 'admin_requests', 1, '2026-06-19 23:55:00'],
        [4, 2, 'Nueva solicitud de fichaje de: Alejandro Silva', 'WARNING', 'admin_requests', 0, '2026-06-24 10:00:00']
    ];
    $stmt = $pdo->prepare("INSERT INTO notifications (id, user_id, message, type, action_page, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($notifications as $notif) {
        $stmt->execute($notif);
    }
    echo "    - Insertadas 4 notificaciones.\n";

    // 9. Insertar Auditoría de Logs
    echo "\n[+] Generando registro de auditoría (logs)...\n";
    $logs = [
        // id, user_id, action, created_at
        [1, 1, 'Inicialización de datos de prueba del sistema para el mes de Junio 2026', '2026-06-01 10:00:00'],
        [2, 3, 'Aprobó solicitud de fichaje ID: 2 para Sofía Ruiz', '2026-06-20 10:00:00'],
        [3, 2, 'Resolvió incidencia de retraso ID: 1 como JUSTIFIED', '2026-06-05 12:00:00'],
        [4, 4, 'Inicio de sesión en dispositivo móvil', '2026-06-25 08:00:00'],
        [5, 4, 'Fichaje de entrada registrado correctamente', '2026-06-25 08:02:00']
    ];
    $stmt = $pdo->prepare("INSERT INTO logs (id, user_id, action, created_at) VALUES (?, ?, ?, ?)");
    foreach ($logs as $log) {
        $stmt->execute($log);
    }
    echo "    - Insertados 5 registros en la bitácora de auditoría.\n";

    // 10. Insertar Solicitudes de Contraseña
    echo "\n[+] Insertando solicitudes de recuperación de clave...\n";
    $pw_requests = [
        [1, 'Lucía Fernández', 'PENDING', '2026-06-25 15:30:00']
    ];
    $stmt = $pdo->prepare("INSERT INTO password_requests (id, worker_name, status, created_at) VALUES (?, ?, ?, ?)");
    foreach ($pw_requests as $pw_req) {
        $stmt->execute($pw_req);
    }
    echo "    - Insertada solicitud de restablecimiento para Lucía Fernández.\n";

    // Confirmar los cambios
    $pdo->commit();
    echo "\n=========================================================\n";
    echo " ¡PROCESO DE CARGA COMPLETADO CON ÉXITO!\n";
    echo "=========================================================\n";

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "\n[ERROR] Fallo en la carga de datos: " . $e->getMessage() . "\n";
}

// Función auxiliar para simplificar la inserción de fichajes
function insertClock($stmt, $user_id, $date, $real_time, $registered_time, $type, $shift_id, $is_auto_adjusted, $is_incident, $incident_type, $incident_status, $incident_comment, $status = 'PENDING') {
    $stmt->execute([
        $user_id,
        $date,
        $real_time,
        $registered_time,
        $type,
        $shift_id,
        $is_auto_adjusted,
        $is_incident,
        $incident_type,
        $incident_status,
        $incident_comment,
        $status
    ]);
}
