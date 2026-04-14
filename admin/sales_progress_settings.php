<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\SettingsTable;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Настройки модуля прогресса продаж");
// Прямое подключение CSS в head (как в расширенных отчетах)
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    try {
        $companyPlan = floatval($_POST['company_plan']);

        if ($companyPlan < 0) {
            throw new Exception("План компании не может быть отрицательным");
        }

        $result = SettingsTable::setValue('COMPANY_PLAN', $companyPlan);
        if ($result) {
            LocalRedirect($APPLICATION->GetCurPage() . "?success=1");
        } else {
            throw new Exception("Не удалось сохранить настройки в базе данных");
        }

    } catch (Exception $e) {
        ShowError("Ошибка: " . $e->getMessage());
    }
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

$companyPlan = SettingsTable::getValue('COMPANY_PLAN') ?: 0;

if ($_GET['success'] == 1) {
    CAdminMessage::ShowMessage("Настройки успешно сохранены");
}
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">⚙️</span>
            Настройки модуля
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
            <a href="/bitrix/admin/sales_progress_exports.php" class="sp-nav-btn">
                📤 Выгрузки
            </a>
        </div>
    </div>

    <div class="sp-card">
        <h2 class="sp-section-title">💼 Общие настройки</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Установите общий план продаж компании на месяц. Этот план будет использоваться для расчета общего прогресса компании.
            </p>
        </div>

        <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
            <?= bitrix_sessid_post() ?>

            <div class="sp-form-group">
                <label class="sp-form-label">План компании на месяц (₽)</label>
                <input type="number" name="company_plan" value="<?= $companyPlan ?>"
                       class="sp-form-input" min="0" step="1" required
                       placeholder="Введите план компании">
                <div class="sp-form-help">Общий план продаж компании на текущий месяц</div>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary">
                💾 Сохранить настройки
            </button>
        </form>
    </div>

    <div class="sp-card">
        <h2 class="sp-section-title">ℹ️ Информация о модуле</h2>

        <div class="sp-info-list">
            <div class="sp-info-item">
                📊 Модуль отображает виджет прогресса продаж в выпадающем меню профиля пользователей
            </div>
            <div class="sp-info-item">
                💰 Данные берутся из CRM - закрытые сделки по валовой прибыли текущего месяца
            </div>
            <div class="sp-info-item">
                👤 Для каждого менеджера можно установить индивидуальный план
            </div>
            <div class="sp-info-item">
                📈 Виджет показывает процент выполнения личного плана и общего плана компании
            </div>
        </div>
    </div>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>