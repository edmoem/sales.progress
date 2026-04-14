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

$APPLICATION->SetTitle("Расширенные отчеты и аналитика");
// Прямое подключение CSS в head (как в расширенных отчетах)
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Обработка генерации отчетов
if ($_POST['action'] === 'generate_report' && check_bitrix_sessid()) {
    try {
        $reportType = $_POST['report_type'];
        $params = [
            'report_type' => $reportType,
            'start_date' => $_POST['start_date'] ?? null,
            'end_date' => $_POST['end_date'] ?? null,
            'user_ids' => $_POST['user_ids'] ?? [],
            'group_by' => $_POST['group_by'] ?? 'month',
            'include_forecast' => $_POST['include_forecast'] === 'Y'
        ];

        $format = $_POST['format'] ?? 'xlsx';

        ReportsManager::exportAdvancedReport($params, $format);
    } catch (Exception $e) {
        ShowError("Ошибка генерации отчета: " . $e->getMessage());
    }
}

// Получение данных для предварительного просмотра
$previewData = null;
if ($_GET['action'] === 'preview') {
    try {
        $reportType = $_GET['report_type'];

        switch ($reportType) {
            case 'dashboard':
                $previewData = ReportsManager::getDashboardData();
                break;
            case 'combined':
                $params = [
                    'start_date' => $_GET['start_date'] ?? null,
                    'end_date' => $_GET['end_date'] ?? null,
                    'user_ids' => $_GET['user_ids'] ?? [],
                    'group_by' => $_GET['group_by'] ?? 'month'
                ];
                $previewData = ReportsManager::getCombinedReport($params);
                break;
            case 'funnel':
                $previewData = ReportsManager::getSalesFunnel(
                    $_GET['start_date'] ?? null,
                    $_GET['end_date'] ?? null,
                    $_GET['user_ids'] ?? []
                );
                break;
        }
    } catch (Exception $e) {
        ShowError("Ошибка получения данных: " . $e->getMessage());
    }
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

$managers = CrmHelper::getSalesManagers();
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">📈</span>
            Расширенные отчеты
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                💼 Планы
            </a>
            <a href="/bitrix/admin/sales_progress_exports.php" class="sp-nav-btn">
                📤 Выгрузки
            </a>
        </div>
    </div>

    <div class="sp-card">
        <h2 class="sp-section-title">📈 Генерация отчетов</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Создавайте детальные отчеты по продажам с возможностью экспорта в Excel и CSV форматы.
            </p>
        </div>

        <!-- Формы для генерации отчетов -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 32px;">

            <!-- Комбинированный отчет -->
            <div class="sp-card" style="margin-bottom: 0;">
                <h3 style="margin-top: 0; margin-bottom: 20px; color: #1f2937;">📊 Комбинированный отчет</h3>

                <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
                    <?= bitrix_sessid_post() ?>
                    <input type="hidden" name="action" value="generate_report">
                    <input type="hidden" name="report_type" value="combined">

                    <div class="sp-form-group">
                        <label class="sp-form-label">Период с:</label>
                        <input type="date" name="start_date" class="sp-form-input" value="<?= date('Y-m-01') ?>">
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Период по:</label>
                        <input type="date" name="end_date" class="sp-form-input" value="<?= date('Y-m-t') ?>">
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Менеджеры:</label>
                        <select name="user_ids[]" class="sp-form-select" multiple size="4">
                            <option value="">Все менеджеры</option>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?= $manager['ID'] ?>"><?= htmlspecialchars($manager['NAME']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Формат:</label>
                        <select name="format" class="sp-form-select">
                            <option value="xlsx">Excel (XLSX)</option>
                            <option value="csv">CSV</option>
                        </select>
                    </div>

                    <button type="submit" class="sp-btn sp-btn-primary">
                        📊 Скачать отчет
                    </button>
                </form>
            </div>

            <!-- Воронка продаж -->
            <div class="sp-card" style="margin-bottom: 0;">
                <h3 style="margin-top: 0; margin-bottom: 20px; color: #1f2937;">🔄 Воронка продаж</h3>

                <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
                    <?= bitrix_sessid_post() ?>
                    <input type="hidden" name="action" value="generate_report">
                    <input type="hidden" name="report_type" value="funnel">

                    <div class="sp-form-group">
                        <label class="sp-form-label">Период с:</label>
                        <input type="date" name="start_date" class="sp-form-input" value="<?= date('Y-m-01') ?>">
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Период по:</label>
                        <input type="date" name="end_date" class="sp-form-input" value="<?= date('Y-m-t') ?>">
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Менеджеры:</label>
                        <select name="user_ids[]" class="sp-form-select" multiple size="4">
                            <option value="">Все менеджеры</option>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?= $manager['ID'] ?>"><?= htmlspecialchars($manager['NAME']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label">Формат:</label>
                        <select name="format" class="sp-form-select">
                            <option value="xlsx">Excel (XLSX)</option>
                            <option value="csv">CSV</option>
                        </select>
                    </div>

                    <button type="submit" class="sp-btn sp-btn-primary">
                        🔄 Скачать воронку
                    </button>
                </form>
            </div>

        </div>
    </div>

    <?php if ($previewData): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">👀 Предварительный просмотр</h2>

        <?php if (isset($previewData['combined'])): ?>
            <div style="overflow-x: auto;">
                <table class="sp-table">
                    <thead>
                        <tr>
                            <th>Период</th>
                            <th>Менеджер</th>
                            <th>План</th>
                            <th>Факт</th>
                            <th>%</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewData['combined'] as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['period'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['manager'] ?? '') ?></td>
                                <td><?= number_format($row['plan'] ?? 0, 0, ',', ' ') ?>₽</td>
                                <td><?= number_format($row['fact'] ?? 0, 0, ',', ' ') ?>₽</td>
                                <td><?= round($row['percent'] ?? 0, 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (isset($previewData['funnel'])): ?>
            <div style="overflow-x: auto;">
                <table class="sp-table">
                    <thead>
                        <tr>
                            <th>Стадия</th>
                            <th>Количество</th>
                            <th>Сумма</th>
                            <th>Конверсия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewData['funnel'] as $stage): ?>
                            <tr>
                                <td><?= htmlspecialchars($stage['name'] ?? '') ?></td>
                                <td><?= $stage['count'] ?? 0 ?></td>
                                <td><?= number_format($stage['sum'] ?? 0, 0, ',', ' ') ?>₽</td>
                                <td><?= $stage['conversion'] ?? 0 ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>


<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>