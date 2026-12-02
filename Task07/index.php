<?php

require_once __DIR__ . '/db.php';

$masters = $pdo->query("
    SELECT id, last_name, first_name, middle_name
    FROM employees
    ORDER BY last_name, first_name
")->fetchAll();

$masterId = filter_input(INPUT_GET, 'master_id', FILTER_VALIDATE_INT);

if (!$masterId) {
    $masterId = null;
}

if ($masterId !== null && $masterId !== false && $masterId < 1) {
    $masterId = null;
}

$sql = "
    SELECT
        e.id AS master_id,
        e.last_name || ' ' || e.first_name || ' ' ||
            COALESCE(e.middle_name, '') AS master_name,
        date(wo.completed_at) AS work_date,
        s.name AS service_name,
        wos.line_total AS service_cost
    FROM work_orders wo
    JOIN employees e ON e.id = wo.employee_id
    JOIN work_order_services wos ON wos.work_order_id = wo.id
    JOIN services s ON s.id = wos.service_id
    WHERE wo.status = 'completed'
      AND (:master_id IS NULL OR e.id = :master_id)
    ORDER BY e.last_name, date(wo.completed_at)
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(
    ':master_id',
    $masterId,
    $masterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
);
$stmt->execute();

$services = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Service Station Report</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background: #f4f4f4;
        }

        h1 {
            color: #333;
        }

        form {
            margin-bottom: 25px;
        }

        select, button {
            padding: 8px 12px;
            font-size: 15px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 10px;
            text-align: left;
        }

        th {
            background: #333;
            color: white;
        }

        tr:nth-child(even) {
            background: #eee;
        }
    </style>
</head>
<body>

    <h1>Completed Services Report</h1>

    <form method="get" action="index.php">
        <label for="master_id">Select master:</label>

        <select name="master_id" id="master_id">
            <option value="">All masters</option>

            <?php foreach ($masters as $master): ?>
                <option
                    value="<?= htmlspecialchars((string)$master['id']) ?>"
                    <?= $masterId === (int)$master['id'] ? 'selected' : '' ?>
                >
                    <?= htmlspecialchars(
                        $master['last_name'] . ' ' .
                        $master['first_name'] . ' ' .
                        ($master['middle_name'] ?? '')
                    ) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Show report</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>Master number</th>
                <th>Full name</th>
                <th>Work date</th>
                <th>Service</th>
                <th>Cost</th>
            </tr>
        </thead>

        <tbody>
            <?php if (count($services) > 0): ?>
                <?php foreach ($services as $service): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)$service['master_id']) ?></td>
                        <td><?= htmlspecialchars($service['master_name']) ?></td>
                        <td><?= htmlspecialchars($service['work_date']) ?></td>
                        <td><?= htmlspecialchars($service['service_name']) ?></td>
                        <td><?= number_format((float)$service['service_cost'], 2, '.', ' ') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5">No completed services found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

</body>
</html>