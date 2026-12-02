<?php

require_once __DIR__ . '/db.php';

function printMasters(PDO $pdo): void
{
    $sql = "
        SELECT id, last_name, first_name, middle_name
        FROM employees
        ORDER BY last_name, first_name
    ";

    $masters = $pdo->query($sql)->fetchAll();

    echo "Available masters:\n";

    foreach ($masters as $master) {
        $name = $master['last_name'] . ' ' .
                $master['first_name'] . ' ' .
                ($master['middle_name'] ?? '');

        echo $master['id'] . " - " . trim($name) . "\n";
    }
}

function getReport(PDO $pdo, ?int $masterId): array
{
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
    $stmt->bindValue(':master_id', $masterId, $masterId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

printMasters($pdo);

echo "\nEnter master number or press Enter to show all: ";
$input = trim(fgets(STDIN));

$masterId = null;

if ($input !== '') {
    if (!ctype_digit($input) || (int)$input < 1) {
        exit("Invalid master number.\n");
    }

    $masterId = (int)$input;

    $check = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE id = ?");
    $check->execute([$masterId]);

    if (!$check->fetchColumn()) {
        exit("Master not found.\n");
    }
}

$rows = getReport($pdo, $masterId);

if (!$rows) {
    exit("No completed services found.\n");
}

$headers = ['Master ID', 'Master name', 'Work date', 'Service', 'Cost'];

$data = [];

foreach ($rows as $row) {
    $data[] = [
        $row['master_id'],
        $row['master_name'],
        $row['work_date'],
        $row['service_name'],
        number_format((float)$row['service_cost'], 2, '.', '')
    ];
}

$widths = [];

foreach ($headers as $i => $header) {
    $widths[$i] = strlen($header);

    foreach ($data as $row) {
        $widths[$i] = max($widths[$i], strlen((string)$row[$i]));
    }
}

$border = '+';

foreach ($widths as $width) {
    $border .= str_repeat('-', $width + 2) . '+';
}

echo "\n" . $border . "\n";

foreach ($headers as $i => $header) {
    printf("| %-{$widths[$i]}s ", $header);
}
echo "|\n" . $border . "\n";

foreach ($data as $row) {
    foreach ($row as $i => $value) {
        printf("| %-{$widths[$i]}s ", $value);
    }
    echo "|\n";
}

echo $border . "\n";