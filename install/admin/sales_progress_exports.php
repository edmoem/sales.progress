<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\ExcelExporter;
use Sales\Progress\DateHelper;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Выгрузка отчетов");
// Прямое подключение CSS в head
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Обработка экспорта
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    try {
        $exportType = $_POST['export_type'];
        $month = $_POST['month'] ?? date('Y-m');
        $format = $_POST['format'] ?? 'xlsx';

        switch ($exportType) {
            case 'monthly':
                ExcelExporter::exportMonthlyReport($month . '-01', $format);
                break;
            case 'all':
                ExcelExporter::exportAllData($format);
                break;
            default:
                throw new Exception("Неизвестный тип экспорта");
        }
    } catch (Exception $e) {
        ShowError("Ошибка экспорта: " . $e->getMessage());
    }
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">📤</span>
            Выгрузка отчетов
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
            <a href="/bitrix/admin/sales_progress_advanced_reports.php" class="sp-nav-btn">
                📈 Отчеты
            </a>
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">
                💼 Планы
            </a>
        </div>
    </div>

    <!-- Ежемесячный отчет -->
    <div class="sp-card">
        <h2 class="sp-section-title">📅 Месячный отчет</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Выгрузка данных по планам и фактическим показателям за выбранный месяц.
            </p>
        </div>

        <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
            <?= bitrix_sessid_post() ?>
            <input type="hidden" name="export_type" value="monthly">

            <div class="sp-form-grid">
                <div class="sp-form-group">
                    <label class="sp-form-label">Месяц</label>
                    <select name="month" class="sp-form-select" required>
                        <?php foreach (DateHelper::getAvailableMonths(24) as $month): ?>
                            <option value="<?= $month['value'] ?>" <?= $month['value'] == date('Y-m') ? 'selected' : '' ?>>
                                <?= $month['label'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label">Формат</label>
                    <select name="format" class="sp-form-select">
                        <option value="xlsx">Excel (XLSX)</option>
                        <option value="csv">CSV</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary">
                📤 Скачать месячный отчет
            </button>
        </form>
    </div>

    <!-- Аналитика по счетам -->
    <div class="sp-card">
        <h2 class="sp-section-title">🧾 Аналитика по счетам</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Выгрузка аналитики по счетам за выбранный период: группировка по менеджерам, компаниям, стадиям и дням.
            </p>
        </div>

        <form method="get" action="/local/modules/sales.progress/export_invoices.php" target="_blank">
            <div class="sp-form-grid">
                <div class="sp-form-group">
                    <label class="sp-form-label">Дата начала</label>
                    <input type="date" name="start_date" class="sp-form-select" value="<?= date('Y-m-01') ?>" required>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label">Дата окончания</label>
                    <input type="date" name="end_date" class="sp-form-select" value="<?= date('Y-m-t') ?>" required>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label">Формат</label>
                    <select name="format" class="sp-form-select">
                        <option value="xlsx">Excel (XLSX)</option>
                        <option value="csv">CSV</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary">
                📤 Скачать аналитику по счетам
            </button>
        </form>
    </div>

    <!-- Полная выгрузка -->
    <div class="sp-card">
        <h2 class="sp-section-title">📋 Полная выгрузка</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Выгрузка всех данных модуля: планы, история, статистика по всем менеджерам и периодам.
            </p>
        </div>

        <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
            <?= bitrix_sessid_post() ?>
            <input type="hidden" name="export_type" value="all">

            <div class="sp-form-grid">
                <div class="sp-form-group">
                    <label class="sp-form-label">Формат</label>
                    <select name="format" class="sp-form-select">
                        <option value="xlsx">Excel (XLSX)</option>
                        <option value="csv">CSV</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary">
                📤 Скачать полную выгрузку
            </button>
        </form>
    </div>

    <!-- Информация -->
    <div class="sp-card">
        <h2 class="sp-section-title">ℹ️ Информация</h2>

        <div class="sp-info-list">
            <div class="sp-info-item">
                📅 <strong>Месячный отчет</strong> - содержит планы и факты по всем менеджерам за выбранный месяц
            </div>
            <div class="sp-info-item">
                🧾 <strong>Аналитика по счетам</strong> - группировка счетов по менеджерам, компаниям, стадиям и дням
            </div>
            <div class="sp-info-item">
                📋 <strong>Полная выгрузка</strong> - содержит всю историческую информацию и статистику
            </div>
            <div class="sp-info-item">
                📊 <strong>Excel формат</strong> - рекомендуется для анализа данных и создания диаграмм
            </div>
            <div class="sp-info-item">
                📄 <strong>CSV формат</strong> - подходит для импорта в другие системы
            </div>
        </div>
    </div>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>