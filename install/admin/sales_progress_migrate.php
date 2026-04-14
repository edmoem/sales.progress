<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Миграция таблицы планов продаж");
// Прямое подключение CSS в head (как в расширенных отчетах)
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

$migrationResult = '';
$showForm = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    $showForm = false;

    ob_start();

    echo "<h3>Результат миграции таблицы b_sales_progress_plans</h3>";

    $connection = Application::getConnection();

    try {
        echo "<p>Проверяем существующую структуру таблицы...</p>";

        // Проверяем какие поля есть в таблице
        $columns = $connection->queryExecute("SHOW COLUMNS FROM b_sales_progress_plans")->fetchAll();

        echo "<h4>Текущие поля:</h4><ul>";
        $hasMonthStr = false;
        $hasMonth = false;

        foreach ($columns as $column) {
            echo "<li>" . $column['Field'] . " (" . $column['Type'] . ")</li>";
            if ($column['Field'] === 'MONTH_STR') $hasMonthStr = true;
            if ($column['Field'] === 'MONTH') $hasMonth = true;
        }
        echo "</ul>";

        if (!$hasMonthStr && $hasMonth) {
            echo "<p style='color: orange;'>⚠️ Нужна миграция: есть MONTH, нет MONTH_STR</p>";

            // Шаг 1: Добавляем новое поле
            echo "<p>1. Добавляем поле MONTH_STR...</p>";
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `MONTH_STR` varchar(10)");

            // Шаг 2: Копируем данные
            echo "<p>2. Копируем данные из MONTH в MONTH_STR...</p>";
            $connection->queryExecute("UPDATE `b_sales_progress_plans` SET `MONTH_STR` = `MONTH` WHERE `MONTH` IS NOT NULL");

            // Шаг 3: Устанавливаем NOT NULL
            echo "<p>3. Устанавливаем MONTH_STR как NOT NULL...</p>";
            $connection->queryExecute("UPDATE `b_sales_progress_plans` SET `MONTH_STR` = '2024-01-01' WHERE `MONTH_STR` IS NULL OR `MONTH_STR` = ''");
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` MODIFY COLUMN `MONTH_STR` varchar(10) NOT NULL");

            // Шаг 4: Удаляем старое поле MONTH
            echo "<p>4. Удаляем старое поле MONTH...</p>";
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `MONTH`");

            echo "<p style='color: green;'>✅ Миграция завершена!</p>";

        } elseif ($hasMonthStr && !$hasMonth) {
            echo "<p style='color: green;'>✅ Таблица уже имеет правильную структуру (MONTH_STR)</p>";

        } elseif ($hasMonthStr && $hasMonth) {
            echo "<p style='color: orange;'>⚠️ Есть оба поля - удаляем старое MONTH</p>";
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `MONTH`");
            echo "<p style='color: green;'>✅ Старое поле MONTH удалено</p>";

        } else {
            echo "<p style='color: red;'>❌ Неожиданная структура таблицы</p>";
        }

        // Удаляем проблемные поля дат если есть
        try {
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_CREATE`");
            echo "<p>Удалено поле DATE_CREATE</p>";
        } catch (\Exception $e) {}

        try {
            $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_UPDATE`");
            echo "<p>Удалено поле DATE_UPDATE</p>";
        } catch (\Exception $e) {}

        // Показываем финальную структуру
        echo "<h4>Финальная структура таблицы:</h4>";
        $finalColumns = $connection->queryExecute("SHOW COLUMNS FROM b_sales_progress_plans")->fetchAll();

        echo "<table class='adm-list-table'>";
        echo "<tr class='adm-list-table-header'>";
        echo "<td class='adm-list-table-cell'>Поле</td>";
        echo "<td class='adm-list-table-cell'>Тип</td>";
        echo "<td class='adm-list-table-cell'>Null</td>";
        echo "<td class='adm-list-table-cell'>Key</td>";
        echo "<td class='adm-list-table-cell'>Default</td>";
        echo "</tr>";

        foreach ($finalColumns as $column) {
            echo "<tr class='adm-list-table-row'>";
            echo "<td class='adm-list-table-cell'>" . $column['Field'] . "</td>";
            echo "<td class='adm-list-table-cell'>" . $column['Type'] . "</td>";
            echo "<td class='adm-list-table-cell'>" . $column['Null'] . "</td>";
            echo "<td class='adm-list-table-cell'>" . $column['Key'] . "</td>";
            echo "<td class='adm-list-table-cell'>" . $column['Default'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";

        // Показываем данные
        echo "<h4>Данные в таблице:</h4>";
        $data = $connection->queryExecute("SELECT * FROM b_sales_progress_plans ORDER BY ID DESC LIMIT 5")->fetchAll();

        if (empty($data)) {
            echo "<p>Таблица пуста</p>";
        } else {
            echo "<table class='adm-list-table'>";
            echo "<tr class='adm-list-table-header'>";
            echo "<td class='adm-list-table-cell'>ID</td>";
            echo "<td class='adm-list-table-cell'>USER_ID</td>";
            echo "<td class='adm-list-table-cell'>MONTH_STR</td>";
            echo "<td class='adm-list-table-cell'>PERSONAL_PLAN</td>";
            echo "</tr>";

            foreach ($data as $row) {
                echo "<tr class='adm-list-table-row'>";
                echo "<td class='adm-list-table-cell'>" . $row['ID'] . "</td>";
                echo "<td class='adm-list-table-cell'>" . $row['USER_ID'] . "</td>";
                echo "<td class='adm-list-table-cell'>" . $row['MONTH_STR'] . "</td>";
                echo "<td class='adm-list-table-cell'>" . $row['PERSONAL_PLAN'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }

    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ Ошибка: " . $e->getMessage() . "</p>";
    }

    $migrationResult = ob_get_clean();
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

if ($showForm) {
?>
<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">🔧</span>
            Миграция таблицы планов
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                💼 Планы
            </a>
        </div>
    </div>

    <div class="sp-card">
        <h2 class="sp-section-title">🔧 Миграция базы данных</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Этот инструмент исправляет структуру таблицы планов продаж, если при установке модуля возникли проблемы.
            </p>
        </div>

        <div class="sp-info-list">
            <div class="sp-info-item">
                📊 Преобразует поле MONTH (date) в MONTH_STR (varchar)
            </div>
            <div class="sp-info-item">
                🗑️ Удаляет проблемные поля DATE_CREATE и DATE_UPDATE
            </div>
            <div class="sp-info-item">
                🔄 Обеспечивает совместимость со старыми версиями
            </div>
        </div>

        <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
            <?= bitrix_sessid_post() ?>

            <button type="submit" class="sp-btn sp-btn-primary">
                🚀 Запустить миграцию
            </button>
        </form>

        <div style="margin-top: 24px;">
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                ← Вернуться к планам продаж
            </a>
        </div>
    </div>
</div>
<?php
} else {
?>
<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">🔧</span>
            Результат миграции
        </h1>
    </div>

    <div class="sp-card">
        <?= $migrationResult ?>

        <div style="margin-top: 24px;">
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                ← Вернуться к планам продаж
            </a>
        </div>
    </div>
</div>
<?php
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>