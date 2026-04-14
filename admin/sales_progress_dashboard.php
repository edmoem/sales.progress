<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\ReportsManager;
use Sales\Progress\DateHelper;
use Sales\Progress\CrmHelper;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Сводный дашборд продаж");
// Прямое подключение CSS в head (как в расширенных отчетах)
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');


// Получение параметров
$selectedMonth = $_GET['month'] ?? DateHelper::getCurrentMonthStart()->format('Y-m');

// Валидация выбранного месяца
if (!DateHelper::validateDate($selectedMonth . '-01')) {
    $selectedMonth = DateHelper::getCurrentMonthStart()->format('Y-m');
}

// Получение данных для дашборда
try {
    $startDate = DateHelper::getMonthStart($selectedMonth . '-01');
    $endDate = DateHelper::getMonthEnd($selectedMonth . '-01');

    $dashboardData = ReportsManager::getDashboardData($startDate, $endDate);
} catch (Exception $e) {
    $dashboardData = ['summary' => [], 'managers' => [], 'trends' => [], 'analytics' => []];
    ShowError("Ошибка загрузки данных: " . $e->getMessage());
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">📊</span>
            Сводный дашборд
        </h1>
        <div class="sp-nav">
            <select class="sp-form-select" style="background: rgba(255,255,255,0.2); color: white; border-color: rgba(255,255,255,0.3);"
                    onchange="window.location.href='?month=' + this.value">
                <?php foreach (DateHelper::getAvailableMonths(12) as $month): ?>
                    <option value="<?= $month['value'] ?>" <?= $month['value'] == $selectedMonth ? 'selected' : '' ?>>
                        <?= $month['label'] ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <a href="/local/modules/sales.progress/export_dashboard.php?month=<?= $selectedMonth ?>&format=xlsx" class="sp-nav-btn" style="background-color: #10b981;">
                📥 Скачать Excel
            </a>
            <a href="/bitrix/admin/sales_progress_advanced_reports.php" class="sp-nav-btn">
                📈 Расширенные отчеты
            </a>
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                💼 Планы
            </a>
            <a href="/bitrix/admin/sales_progress_exports.php" class="sp-nav-btn">
                📤 Выгрузки
            </a>
        </div>
    </div>

    <?php if (!empty($dashboardData['summary'])): ?>
    <div class="sp-stat-grid">
        <div class="sp-stat-card <?= $dashboardData['summary']['status'] ?>">
            <div class="sp-stat-value">
                <?= number_format($dashboardData['summary']['plan'], 0, ',', ' ') ?>₽
            </div>
            <div class="sp-stat-label">План компании</div>
        </div>

        <div class="sp-stat-card <?= $dashboardData['summary']['status'] ?>">
            <div class="sp-stat-value">
                <?= number_format($dashboardData['summary']['fact'], 0, ',', ' ') ?>₽
            </div>
            <div class="sp-stat-label">Валовая прибыль</div>
        </div>

        <div class="sp-stat-card <?= $dashboardData['summary']['status'] ?>">
            <div class="sp-stat-value">
                <?= $dashboardData['summary']['percent'] ?>%
            </div>
            <div class="sp-stat-label">Выполнение плана</div>
        </div>

        <div class="sp-stat-card info">
            <div class="sp-stat-value">
                <?= number_format($dashboardData['summary']['daily_target'], 0, ',', ' ') ?>₽
            </div>
            <div class="sp-stat-label">Дневная цель</div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($dashboardData['managers'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">👥 Результаты менеджеров</h2>

        <table class="sp-table">
            <thead>
                <tr>
                    <th>Менеджер</th>
                    <th>План</th>
                    <th>Факт</th>
                    <th>Выполнение</th>
                    <th>Прогресс</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dashboardData['managers'] as $manager): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($manager['name']) ?></strong></td>
                    <td><?= number_format($manager['plan'], 0, ',', ' ') ?>₽</td>
                    <td><?= number_format($manager['fact'], 0, ',', ' ') ?>₽</td>
                    <td>
                        <span style="color: <?= $manager['percent'] >= 100 ? '#10b981' : ($manager['percent'] >= 75 ? '#f59e0b' : '#ef4444') ?>">
                            <?= $manager['percent'] ?>%
                        </span>
                    </td>
                    <td style="width: 200px;">
                        <div class="sp-progress-bar">
                            <div class="sp-progress-fill <?= $manager['status'] ?>"
                                 style="width: <?= min(100, $manager['percent']) ?>%"></div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($dashboardData['trends'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">📈 Динамика за последние месяцы</h2>

        <table class="sp-table">
            <thead>
                <tr>
                    <th>Месяц</th>
                    <th>План</th>
                    <th>Факт</th>
                    <th>Выполнение</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dashboardData['trends'] as $trend): ?>
                <tr>
                    <td><?= $trend['month_name'] ?></td>
                    <td><?= number_format($trend['plan'], 0, ',', ' ') ?>₽</td>
                    <td><?= number_format($trend['fact'], 0, ',', ' ') ?>₽</td>
                    <td>
                        <span style="color: <?= $trend['percent'] >= 100 ? '#10b981' : ($trend['percent'] >= 75 ? '#f59e0b' : '#ef4444') ?>">
                            <?= $trend['percent'] ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php if (!empty($dashboardData['analytics'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">🔍 Аналитика</h2>

        <div class="sp-stat-grid">
            <div class="sp-stat-card info">
                <div class="sp-stat-value">
                    <?= number_format($dashboardData['analytics']['avg_deal_size'] ?? 0, 0, ',', ' ') ?>₽
                </div>
                <div class="sp-stat-label">Средний размер сделки</div>
            </div>

            <div class="sp-stat-card info">
                <div class="sp-stat-value">
                    <?= $dashboardData['analytics']['conversion_rate'] ?? 0 ?>%
                </div>
                <div class="sp-stat-label">Конверсия</div>
            </div>
        </div>

        <?php if (!empty($dashboardData['analytics']['top_managers'])): ?>
        <h3 style="margin-top: 32px; margin-bottom: 16px;">🏆 Топ менеджеров</h3>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Место</th>
                    <th>Менеджер</th>
                    <th>Результат</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dashboardData['analytics']['top_managers'] as $index => $manager): ?>
                <tr>
                    <td width="80">#<?= $index + 1 ?></td>
                    <td><?= htmlspecialchars($manager['name']) ?></td>
                    <td>
                        <strong style="color: #10b981;">
                            <?= number_format($manager['fact'], 0, ',', ' ') ?>₽
                        </strong>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>