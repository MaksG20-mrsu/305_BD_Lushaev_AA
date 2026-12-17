
<?php
require_once __DIR__ . '/../db.php';

$error = '';
$success = '';

$days = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $weekday = (int)($_POST['weekday'] ?? 0);
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';
    $validFrom = $_POST['valid_from'] ?? date('Y-m-d');

    if ($employeeId <= 0 || !isset($days[$weekday]) ||
        $startTime === '' || $endTime === '' ||
        $startTime >= $endTime || !DateTime::createFromFormat('Y-m-d', $validFrom)) {
        $error = 'Проверьте правильность заполнения формы.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO employee_schedule
                (employee_id, weekday, start_time, end_time, valid_from)
                VALUES (?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $employeeId,
                $weekday,
                $startTime,
                $endTime,
                $validFrom
            ]);

            $success = 'График успешно сохранён.';
        } catch (PDOException $e) {
            $error = 'Не удалось сохранить график. Возможно, запись на этот день уже существует.';
        }
    }
}

$masters = $pdo->query(
    "SELECT id, first_name, last_name, middle_name
     FROM employees
     WHERE termination_date IS NULL
     ORDER BY last_name, first_name"
)->fetchAll();

$schedules = $pdo->query(
    "SELECT es.*, e.last_name, e.first_name, e.middle_name
     FROM employee_schedule es
     JOIN employees e ON e.id = es.employee_id
     WHERE e.termination_date IS NULL
     ORDER BY e.last_name, es.weekday"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>График работы мастеров</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 950px;
               margin: 30px auto; padding: 0 20px; }
        input, select, button { padding: 8px; margin: 5px 0; }
        .message { color: green; }
        .error { color: red; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 9px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>

<h1>График работы мастеров</h1>
<p><a href="index.php">На главную</a></p>

<?php if ($success): ?>
    <p class="message"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<?php if ($error): ?>
    <p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>

<h2>Добавление рабочего дня</h2>

<form method="post">
    <p>Мастер</p>
    <select name="employee_id" required>
        <option value="">Выберите мастера</option>
        <?php foreach ($masters as $master): ?>
            <option value="<?= $master['id'] ?>">
                <?= htmlspecialchars(
                    $master['last_name'] . ' ' .
                    $master['first_name'] . ' ' .
                    ($master['middle_name'] ?? '')
                ) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <p>День недели</p>
    <select name="weekday" required>
        <?php foreach ($days as $number => $day): ?>
            <option value="<?= $number ?>"><?= $day ?></option>
        <?php endforeach; ?>
    </select>

    <p>Начало работы</p>
    <input type="time" name="start_time" required>

    <p>Окончание работы</p>
    <input type="time" name="end_time" required>

    <p>Дата начала действия графика</p>
    <input type="date" name="valid_from"
           value="<?= date('Y-m-d') ?>" required>

    <p><button type="submit">Сохранить график</button></p>
</form>

<h2>Текущий график</h2>

<table>
    <tr>
        <th>Мастер</th>
        <th>День недели</th>
        <th>Начало</th>
        <th>Окончание</th>
        <th>Действует с</th>
    </tr>

    <?php foreach ($schedules as $schedule): ?>
        <tr>
            <td><?= htmlspecialchars(
                $schedule['last_name'] . ' ' .
                $schedule['first_name'] . ' ' .
                ($schedule['middle_name'] ?? '')
            ) ?></td>
            <td><?= $days[$schedule['weekday']] ?></td>
            <td><?= htmlspecialchars($schedule['start_time']) ?></td>
            <td><?= htmlspecialchars($schedule['end_time']) ?></td>
            <td><?= htmlspecialchars($schedule['valid_from']) ?></td>
        </tr>
    <?php endforeach; ?>
</table>

</body>
</html>
