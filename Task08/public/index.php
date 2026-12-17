
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>СТО — главная страница</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 60px auto;
            padding: 0 20px;
            background: #f5f5f5;
        }

        h1 {
            text-align: center;
        }

        .menu {
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        .menu a {
            display: block;
            padding: 15px;
            margin: 12px 0;
            background: #e8eef5;
            color: #222;
            text-decoration: none;
            border-radius: 5px;
        }

        .menu a:hover {
            background: #d5e2f0;
        }
    </style>
</head>
<body>

<h1>Информационная система СТО</h1>

<div class="menu">
    <h2>Выберите раздел</h2>

    <a href="masters.php">Добавление мастеров и назначение услуг</a>

    <a href="schedule.php">Настройка графика работы мастеров</a>

    <a href="appointments.php">Предварительная запись на обслуживание</a>
</div>

</body>
</html>
