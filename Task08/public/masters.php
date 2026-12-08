
<?php
require_once __DIR__ . '/../db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $services = $_POST['services'] ?? [];

    if ($firstName === '' || $lastName === '' || $email === '') {
        $error = 'Заполните обязательные поля.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Введите корректный email.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO employees
                (first_name, last_name, middle_name, email, phone)
                VALUES (?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $firstName,
                $lastName,
                $middleName ?: null,
                $email,
                $phone ?: null
            ]);

            $employeeId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO employee_services (employee_id, service_id)
                 VALUES (?, ?)'
            );

            foreach ($services as $serviceId) {
                $stmt->execute([$employeeId, (int)$serviceId]);
            }

            $pdo->commit();
            $success = 'Мастер успешно добавлен.';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Ошибка сохранения. Проверьте введённые данные.';
        }
    }
}

$servicesList = $pdo->query(
    'SELECT id, name FROM services WHERE is_active = 1 ORDER BY name'
)->fetchAll();

$masters = $pdo->query(
    'SELECT e.id, e.first_name, e.last_name, e.middle_name, e.email,
            GROUP_CONCAT(s.name, ", ") AS services
     FROM employees e
     LEFT JOIN employee_services es ON es.employee_id = e.id
     LEFT JOIN services s ON s.id = es.service_id
     WHERE e.termination_date IS NULL
     GROUP BY e.id
     ORDER BY e.last_name, e.first_name'
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мастера СТО</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 950px;
               margin: 30px auto; padding: 0 20px; }
        input, button { padding: 8px; margin: 5px 0; }
        input[type="text"], input[type="email"] { width: 100%; }
        .services { display: flex; flex-wrap: wrap; gap: 12px; }
        .message { color: green; }
        .error { color: red; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 9px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>

<h1>Мастера СТО</h1>
<p><a href="index.php">На главную</a></p>

<?php if ($success): ?>
    <p class="message"><?= htmlspecialchars($success) ?></p>
<?php endif; ?>

<?php if ($error): ?>
    <p class="error"><?= htmlspecialchars($error) ?></p>
<?php endif; ?>

<h2>Добавление мастера</h2>

<form method="post">
    <p>Фамилия *</p>
    <input type="text" name="last_name" required>

    <p>Имя *</p>
    <input type="text" name="first_name" required>

    <p>Отчество</p>
    <input type="text" name="middle_name">

    <p>Email *</p>
    <input type="email" name="email" required>

    <p>Телефон</p>
    <input type="text" name="phone">

    <h3>Услуги, которые выполняет мастер</h3>

    <div class="services">
        <?php foreach ($servicesList as $service): ?>
            <label>
                <input type="checkbox" name="services[]"
                       value="<?= $service['id'] ?>">
                <?= htmlspecialchars($service['name']) ?>
            </label>
        <?php endforeach; ?>
    </div>

    <p><button type="submit">Сохранить мастера</button></p>
</form>

<h2>Список действующих мастеров</h2>

<table>
    <tr>
        <th>№</th>
        <th>ФИО</th>
        <th>Email</th>
        <th>Услуги</th>
    </tr>

    <?php foreach ($masters as $master): ?>
        <tr>
            <td><?= $master['id'] ?></td>
            <td>
                <?= htmlspecialchars(
                    $master['last_name'] . ' ' .
                    $master['first_name'] . ' ' .
                    ($master['middle_name'] ?? '')
                ) ?>
            </td>
            <td><?= htmlspecialchars($master['email']) ?></td>
            <td><?= htmlspecialchars($master['services'] ?? 'Не назначены') ?></td>
        </tr>
    <?php endforeach; ?>
</table>

</body>
</html>
