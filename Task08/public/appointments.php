
<?php
require_once __DIR__ . '/../db.php';

$error = '';
$success = '';

function getAvailableSlots(PDO $pdo, int $employeeId, int $serviceId, string $date): array
{
    $checkDate = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$checkDate || $checkDate->format('Y-m-d') !== $date) {
        return [];
    }

    $weekday = (int)$checkDate->format('N');

    // Проверяем мастера, услугу и дату работы сотрудника.
    $stmt = $pdo->prepare(
        "SELECT e.id, s.duration_minutes
         FROM employees e
         JOIN employee_services es ON es.employee_id = e.id
         JOIN services s ON s.id = es.service_id
         WHERE e.id = ?
           AND s.id = ?
           AND s.is_active = 1
           AND date(?) >= date(e.hire_date)
           AND (e.termination_date IS NULL OR date(?) < date(e.termination_date))"
    );
    $stmt->execute([$employeeId, $serviceId, $date, $date]);
    $master = $stmt->fetch();

    if (!$master) {
        return [];
    }

    // Получаем исключение из обычного графика, если оно есть.
    $stmt = $pdo->prepare(
        "SELECT exception_type, start_time, end_time
         FROM schedule_exceptions
         WHERE employee_id = ? AND exception_date = ?"
    );
    $stmt->execute([$employeeId, $date]);
    $exception = $stmt->fetch();

    if ($exception && $exception['exception_type'] === 'day_off') {
        return [];
    }

    if ($exception && $exception['exception_type'] === 'working_hours') {
        $startTime = $exception['start_time'];
        $endTime = $exception['end_time'];
    } else {
        $stmt = $pdo->prepare(
            "SELECT start_time, end_time
             FROM employee_schedule
             WHERE employee_id = ?
               AND weekday = ?
               AND date(?) >= date(valid_from)
               AND (valid_to IS NULL OR date(?) <= date(valid_to))
             ORDER BY valid_from DESC
             LIMIT 1"
        );
        $stmt->execute([$employeeId, $weekday, $date, $date]);
        $schedule = $stmt->fetch();

        if (!$schedule) {
            return [];
        }

        $startTime = $schedule['start_time'];
        $endTime = $schedule['end_time'];
    }

    // Получаем занятое время мастера.
    $stmt = $pdo->prepare(
        "SELECT starts_at, ends_at
         FROM appointments
         WHERE employee_id = ?
           AND date(starts_at) = ?
           AND status <> 'cancelled'"
    );
    $stmt->execute([$employeeId, $date]);
    $booked = $stmt->fetchAll();

    $duration = (int)$master['duration_minutes'];
    $slots = [];

    $workStart = new DateTimeImmutable($date . ' ' . $startTime);
    $workEnd = new DateTimeImmutable($date . ' ' . $endTime);

    // Формируем варианты времени с интервалом 30 минут.
    for (
        $slot = $workStart;
        $slot->modify("+{$duration} minutes") <= $workEnd;
        $slot = $slot->modify('+30 minutes')
    ) {
        $slotEnd = $slot->modify("+{$duration} minutes");
        $available = true;

        foreach ($booked as $booking) {
            $bookingStart = new DateTimeImmutable($booking['starts_at']);
            $bookingEnd = new DateTimeImmutable($booking['ends_at']);

            if ($slot < $bookingEnd && $slotEnd > $bookingStart) {
                $available = false;
                break;
            }
        }

        // Не предлагаем время, которое уже прошло.
        if ($date === date('Y-m-d') && $slot <= new DateTimeImmutable()) {
            $available = false;
        }

        if ($available) {
            $slots[] = $slot->format('H:i');
        }
    }

    return $slots;
}

// AJAX: получение мастеров, выполняющих выбранную услугу.
if (isset($_GET['action']) && $_GET['action'] === 'masters') {
    header('Content-Type: application/json; charset=utf-8');

    $serviceId = (int)($_GET['service_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT e.id, e.last_name, e.first_name, e.middle_name
         FROM employees e
         JOIN employee_services es ON es.employee_id = e.id
         WHERE es.service_id = ?
           AND e.termination_date IS NULL
         ORDER BY e.last_name, e.first_name"
    );
    $stmt->execute([$serviceId]);

    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

// AJAX: получение свободного времени.
if (isset($_GET['action']) && $_GET['action'] === 'slots') {
    header('Content-Type: application/json; charset=utf-8');

    $employeeId = (int)($_GET['employee_id'] ?? 0);
    $serviceId = (int)($_GET['service_id'] ?? 0);
    $date = $_GET['date'] ?? '';

    echo json_encode(
        getAvailableSlots($pdo, $employeeId, $serviceId, $date),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Сохранение предварительной записи.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $date = $_POST['date'] ?? '';
    $time = $_POST['time'] ?? '';

    if (
        $firstName === '' || $lastName === '' || $phone === '' ||
        $serviceId <= 0 || $employeeId <= 0 ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ||
        !preg_match('/^\d{2}:\d{2}$/', $time)
    ) {
        $error = 'Заполните все поля формы.';
    } elseif (!in_array(
        $time,
        getAvailableSlots($pdo, $employeeId, $serviceId, $date),
        true
    )) {
        $error = 'Выбранное время уже недоступно. Обновите список времени.';
    } else {
        try {
            $pdo->beginTransaction();

            // Ищем клиента по номеру телефона.
            $stmt = $pdo->prepare(
                'SELECT id FROM clients WHERE phone = ?'
            );
            $stmt->execute([$phone]);
            $clientId = $stmt->fetchColumn();

            if (!$clientId) {
                $stmt = $pdo->prepare(
                    'INSERT INTO clients (first_name, last_name, phone)
                     VALUES (?, ?, ?)'
                );
                $stmt->execute([$firstName, $lastName, $phone]);
                $clientId = (int)$pdo->lastInsertId();
            }

            // Получаем продолжительность и стоимость услуги.
            $stmt = $pdo->prepare(
                'SELECT duration_minutes, price
                 FROM services
                 WHERE id = ? AND is_active = 1'
            );
            $stmt->execute([$serviceId]);
            $service = $stmt->fetch();

            if (!$service) {
                throw new RuntimeException('Услуга недоступна.');
            }

            $start = new DateTimeImmutable($date . ' ' . $time);
            $end = $start->modify(
                '+' . (int)$service['duration_minutes'] . ' minutes'
            );

            $stmt = $pdo->prepare(
                "INSERT INTO appointments
                 (client_id, employee_id, starts_at, ends_at)
                 VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([
                $clientId,
                $employeeId,
                $start->format('Y-m-d H:i:s'),
                $end->format('Y-m-d H:i:s')
            ]);

            $appointmentId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "INSERT INTO appointment_services
                 (appointment_id, service_id, quantity,
                  price_at_booking, duration_at_booking)
                 VALUES (?, ?, 1, ?, ?)"
            );
            $stmt->execute([
                $appointmentId,
                $serviceId,
                $service['price'],
                $service['duration_minutes']
            ]);

            $pdo->commit();
            $success = 'Запись успешно создана!';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Не удалось создать запись. Возможно, время уже занято.';
        }
    }
}

$services = $pdo->query(
    "SELECT id, name, duration_minutes, price
     FROM services
     WHERE is_active = 1
     ORDER BY name"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Предварительная запись</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 750px;
               margin: 30px auto; padding: 0 20px; }
        input, select, button { padding: 9px; margin: 6px 0; width: 100%; }
        label { display: block; margin-top: 12px; }
        button { cursor: pointer; }
        .message { color: green; }
        .error { color: red; }
    </style>
</head>
<body>

<h1>Предварительная запись на СТО</h1>
<p><a href="index.php">На главную</a></p>

<?php if ($success): ?>
    <p class="message"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<?php if ($error): ?>
    <p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>

<form method="post">
    <label>Имя клиента</label>
    <input type="text" name="first_name" required>

    <label>Фамилия клиента</label>
    <input type="text" name="last_name" required>

    <label>Телефон</label>
    <input type="tel" name="phone" required>

    <label>Выберите услугу</label>
    <select name="service_id" id="service" required>
        <option value="">Выберите услугу</option>
        <?php foreach ($services as $service): ?>
            <option value="<?= $service['id'] ?>">
                <?= htmlspecialchars($service['name']) ?>
                (<?= $service['duration_minutes'] ?> мин.)
            </option>
        <?php endforeach; ?>
    </select>

    <label>Выберите мастера</label>
    <select name="employee_id" id="employee" required disabled>
        <option value="">Сначала выберите услугу</option>
    </select>

    <label>Дата записи</label>
    <input type="date" name="date" id="date"
           min="<?= date('Y-m-d') ?>" required>

    <label>Свободное время</label>
    <select name="time" id="time" required disabled>
        <option value="">Сначала выберите мастера и дату</option>
    </select>

    <button type="submit">Записаться</button>
</form>

<script>
const serviceSelect = document.getElementById('service');
const employeeSelect = document.getElementById('employee');
const dateInput = document.getElementById('date');
const timeSelect = document.getElementById('time');

serviceSelect.addEventListener('change', loadMasters);
employeeSelect.addEventListener('change', loadSlots);
dateInput.addEventListener('change', loadSlots);

async function loadMasters() {
    employeeSelect.innerHTML = '<option value="">Выберите мастера</option>';
    employeeSelect.disabled = true;
    timeSelect.innerHTML = '<option value="">Выберите мастера и дату</option>';
    timeSelect.disabled = true;

    if (!serviceSelect.value) return;

    const response = await fetch(
        'appointments.php?action=masters&service_id=' + serviceSelect.value
    );
    const masters = await response.json();

    masters.forEach(master => {
        const option = document.createElement('option');
        option.value = master.id;
        option.textContent = master.last_name + ' ' +
            master.first_name + ' ' + (master.middle_name || '');
        employeeSelect.appendChild(option);
    });

    employeeSelect.disabled = masters.length === 0;

    if (masters.length === 0) {
        employeeSelect.innerHTML =
            '<option value="">Нет доступных мастеров</option>';
    }
}

async function loadSlots() {
    timeSelect.innerHTML = '<option value="">Выберите время</option>';
    timeSelect.disabled = true;

    if (!employeeSelect.value || !dateInput.value || !serviceSelect.value) {
        return;
    }

    const params = new URLSearchParams({
        action: 'slots',
        employee_id: employeeSelect.value,
        service_id: serviceSelect.value,
        date: dateInput.value
    });

    const response = await fetch('appointments.php?' + params);
    const slots = await response.json();

    slots.forEach(time => {
        const option = document.createElement('option');
        option.value = time;
        option.textContent = time;
        timeSelect.appendChild(option);
    });

    if (slots.length === 0) {
        timeSelect.innerHTML =
            '<option value="">Нет свободного времени</option>';
    }

    timeSelect.disabled = slots.length === 0;
}
</script>

</body>
</html>
