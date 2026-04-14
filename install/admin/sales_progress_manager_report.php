<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\CrmHelper;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Отчет по менеджеру");
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Получение параметров
$userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-1 month'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Получаем список менеджеров
$managers = CrmHelper::getSalesManagers();

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">👤</span>
            Отчет по менеджеру
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_leads_analytics.php" class="sp-nav-btn">
                📊 Аналитика лидов
            </a>
            <a href="/bitrix/admin/sales_progress_calls_analytics.php" class="sp-nav-btn">
                📞 Аналитика звонков
            </a>
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
        </div>
    </div>

    <div class="sp-card">
        <h2 class="sp-section-title">Выберите менеджера и период</h2>
        <form method="get" style="display: flex; flex-direction: column; gap: 20px; max-width: 600px;">
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <label style="font-weight: bold; color: #374151;">Менеджер:</label>
                <select name="user_id" class="sp-form-input" style="padding: 10px;" required>
                    <option value="">-- Выберите менеджера --</option>
                    <?php foreach ($managers as $manager): ?>
                        <option value="<?= $manager['ID'] ?>" <?= $userId == $manager['ID'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($manager['NAME']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="display: flex; gap: 15px; align-items: end;">
                <div style="flex: 1; display: flex; flex-direction: column; gap: 8px;">
                    <label style="font-weight: bold; color: #374151;">Дата начала:</label>
                    <input type="date" name="start_date" value="<?= htmlspecialchars($startDate) ?>"
                           class="sp-form-input" style="padding: 10px;" required>
                </div>
                <div style="flex: 1; display: flex; flex-direction: column; gap: 8px;">
                    <label style="font-weight: bold; color: #374151;">Дата окончания:</label>
                    <input type="date" name="end_date" value="<?= htmlspecialchars($endDate) ?>"
                           class="sp-form-input" style="padding: 10px;" required>
                </div>
            </div>

            <div style="display: flex; gap: 10px;">
                <button type="submit" class="sp-nav-btn" style="padding: 12px 24px;">
                    📊 Показать отчет
                </button>
                <?php if ($userId): ?>
                    <?php
                    $exportUrl = "/local/modules/sales.progress/export_manager_report.php?user_id=$userId&start_date=$startDate&end_date=$endDate&format=xlsx";
                    ?>
                    <a href="<?= $exportUrl ?>" class="sp-nav-btn" style="padding: 12px 24px; background-color: #10b981;">
                        📥 Скачать Excel
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($userId): ?>
        <?php
        // Получаем имя менеджера
        $selectedManager = null;
        foreach ($managers as $manager) {
            if ($manager['ID'] == $userId) {
                $selectedManager = $manager;
                break;
            }
        }
        ?>

        <div class="sp-card">
            <h2 class="sp-section-title">
                📋 Отчет по менеджеру: <?= htmlspecialchars($selectedManager['NAME']) ?>
            </h2>
            <p style="color: #6b7280; margin-bottom: 20px;">
                Период: <?= htmlspecialchars($startDate) ?> — <?= htmlspecialchars($endDate) ?>
            </p>
            <p style="color: #374151; font-size: 16px;">
                Для просмотра полного отчета нажмите кнопку <strong>"📥 Скачать Excel"</strong> выше.
                <br><br>
                Отчет включает:
            </p>
            <ul style="color: #374151; margin-top: 10px; line-height: 1.8;">
                <li><strong>Аналитика по лидам:</strong> динамика, статистика, детализация лидов менеджера</li>
                <li><strong>Аналитика по звонкам:</strong> общая статистика звонков, детализация всех звонков</li>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>
