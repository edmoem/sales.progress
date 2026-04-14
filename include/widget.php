<?php
/**
 * Виджет прогресса продаж
 * Подключается в шаблоне через:
 * <?php include($_SERVER["DOCUMENT_ROOT"] . "/local/modules/sales.progress/include/widget.php"); ?>
 */

use Bitrix\Main\Loader;
use Sales\Progress\PlansTable;
use Sales\Progress\CrmHelper;

global $USER, $APPLICATION;

// Проверяем условия показа
if (!$USER->IsAuthorized()) {
    return;
}

if (!Loader::includeModule('sales.progress')) {
    return;
}

$userId = $USER->GetID();

// Проверяем, должен ли показываться виджет
if (!PlansTable::shouldShowWidget($userId)) {
    return;
}

// Получаем данные
$currentMonth = date('Y-m-01');
$monthName = [
    1 => 'Январь', 2 => 'Февраль', 3 => 'Март',
    4 => 'Апрель', 5 => 'Май', 6 => 'Июнь',
    7 => 'Июль', 8 => 'Август', 9 => 'Сентябрь',
    10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
][date('n')];

$personalPlan = PlansTable::getUserPlan($userId, $currentMonth);
$personalFact = CrmHelper::getUserDealsSum($userId);
$personalPercent = $personalPlan > 0 ? round(($personalFact / $personalPlan) * 100, 1) : 0;

$companyPlan = PlansTable::getUserPlan(0, $currentMonth);
$companyFact = CrmHelper::getCompanyDealsSum();
$companyPercent = $companyPlan > 0 ? round(($companyFact / $companyPlan) * 100, 1) : 0;

// Подключаем стили
$APPLICATION->SetAdditionalCSS('/local/modules/sales.progress/assets/css/widget-template.css');
?>

<div class="sales-progress-widget-template" id="sales-progress-widget">
    <div class="spw-header">
        <span class="spw-title">📊 Прогресс <?= $monthName ?></span>
        <button class="spw-refresh" onclick="refreshSalesWidget()">↻</button>
    </div>

    <div class="spw-content">
        <!-- Личный план -->
        <div class="spw-item">
            <div class="spw-item-header">
                <span class="spw-item-label">💼 Личный план</span>
                <span class="spw-item-value">
                    <?= number_format($personalFact, 0, ',', ' ') ?>₽ из <?= number_format($personalPlan, 0, ',', ' ') ?>₽
                </span>
            </div>
            <div class="spw-progress">
                <div class="spw-progress-bar">
                    <div class="spw-progress-fill personal <?= $personalPercent >= 100 ? 'complete' : '' ?>"
                         style="width: <?= min(100, $personalPercent) ?>%">
                        <span class="spw-progress-text"><?= $personalPercent ?>%</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- План компании -->
        <div class="spw-item">
            <div class="spw-item-header">
                <span class="spw-item-label">🏢 План компании</span>
                <span class="spw-item-value">
                    <?= number_format($companyFact, 0, ',', ' ') ?>₽ из <?= number_format($companyPlan, 0, ',', ' ') ?>₽
                </span>
            </div>
            <div class="spw-progress">
                <div class="spw-progress-bar">
                    <div class="spw-progress-fill company <?= $companyPercent >= 100 ? 'complete' : '' ?>"
                         style="width: <?= min(100, $companyPercent) ?>%">
                        <span class="spw-progress-text"><?= $companyPercent ?>%</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="spw-footer">
        <span class="spw-update-time">Обновлено: <?= date('H:i') ?></span>
    </div>
</div>

<script>
function refreshSalesWidget() {
    const widget = document.getElementById('sales-progress-widget');
    const btn = widget.querySelector('.spw-refresh');
    btn.style.animation = 'spin 1s linear';

    fetch('/local/modules/sales.progress/ajax.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: 'action=get_widget_data&force_update=Y'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            updateWidgetDisplay(data.data);
        }
        btn.style.animation = '';
    })
    .catch(error => {
        console.error('Error:', error);
        btn.style.animation = '';
    });
}

function updateWidgetDisplay(data) {
    const widget = document.getElementById('sales-progress-widget');

    // Обновляем личный план
    const personalValue = widget.querySelector('.spw-item:first-child .spw-item-value');
    personalValue.textContent = formatNumber(data.personal.current) + '₽ из ' + formatNumber(data.personal.plan) + '₽';

    const personalFill = widget.querySelector('.spw-progress-fill.personal');
    personalFill.style.width = Math.min(100, data.personal.percent) + '%';
    personalFill.querySelector('.spw-progress-text').textContent = data.personal.percent + '%';

    // Обновляем план компании
    const companyValue = widget.querySelector('.spw-item:last-child .spw-item-value');
    companyValue.textContent = formatNumber(data.company.current) + '₽ из ' + formatNumber(data.company.plan) + '₽';

    const companyFill = widget.querySelector('.spw-progress-fill.company');
    companyFill.style.width = Math.min(100, data.company.percent) + '%';
    companyFill.querySelector('.spw-progress-text').textContent = data.company.percent + '%';

    // Обновляем время
    widget.querySelector('.spw-update-time').textContent = 'Обновлено: ' + data.lastUpdate;
}

function formatNumber(num) {
    return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
}

// Автообновление каждые 30 секунд
setInterval(refreshSalesWidget, 30000);
</script>