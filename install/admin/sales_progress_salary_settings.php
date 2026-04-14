<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Sales\Progress\SettingsTable;
use Sales\Progress\SalaryConfig;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("⚙️ Настройки расчета зарплаты");
// Подключение общего CSS модуля
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

$request = Application::getInstance()->getContext()->getRequest();

// Обработка сохранения
$message = null;
if ($request->isPost() && $request->getPost('save') && check_bitrix_sessid()) {
    $settings = [
        'BASE_SALARY' => floatval($request->getPost('BASE_SALARY')),
        'PLAN_PER_MANAGER' => floatval($request->getPost('PLAN_PER_MANAGER')),
        'BANK_PLAN_ACHIEVED' => floatval($request->getPost('BANK_PLAN_ACHIEVED')),
        'BANK_PLAN_NOT_ACHIEVED' => floatval($request->getPost('BANK_PLAN_NOT_ACHIEVED')),
        'RATE_PLAN' => floatval($request->getPost('RATE_PLAN')) / 100,
        'RATE_OVER_PLAN' => floatval($request->getPost('RATE_OVER_PLAN')) / 100,
        'MANAGERS_COUNT' => intval($request->getPost('MANAGERS_COUNT'))
    ];

    // Сохраняем настройки
    foreach ($settings as $name => $value) {
        SettingsTable::setValue($name, $value);
    }

    $message = new CAdminMessage([
        "MESSAGE" => "Настройки успешно сохранены",
        "TYPE" => "OK"
    ]);
}

// Загружаем текущие настройки
$currentSettings = SalaryConfig::getParams();

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <!-- Заголовок в едином стиле -->
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">💰</span>
            Настройки расчета зарплаты
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-nav-btn">📊 Планы</a>
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">📈 Дашборд</a>
            <a href="/bitrix/admin/sales_progress_settings.php" class="sp-nav-btn">⚙️ Настройки</a>
        </div>
    </div>

<?php if ($message): ?>
    <?= $message->Show() ?>
<?php endif; ?>

    <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
        <?= bitrix_sessid_post() ?>

        <div class="sp-card">
            <div class="sp-section">
                <h2 class="sp-section-title">💰 Основные параметры</h2>
                <div class="sp-form-grid">
                    <div class="sp-form-group">
                        <label for="BASE_SALARY" class="sp-form-label">Фиксированный оклад</label>
                        <input type="number" name="BASE_SALARY" id="BASE_SALARY" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['BASE_SALARY']) ?>"
                               step="1000" min="0" placeholder="100000">
                        <div class="sp-form-hint">Базовый оклад сотрудника в рублях</div>
                    </div>
                    <div class="sp-form-group">
                        <label for="PLAN_PER_MANAGER" class="sp-form-label">План на менеджера</label>
                        <input type="number" name="PLAN_PER_MANAGER" id="PLAN_PER_MANAGER" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['PLAN_PER_MANAGER']) ?>"
                               step="10000" min="0" placeholder="2000000">
                        <div class="sp-form-hint">План продаж на одного менеджера в рублях</div>
                    </div>
                    <div class="sp-form-group">
                        <label for="MANAGERS_COUNT" class="sp-form-label">Количество менеджеров</label>
                        <input type="number" name="MANAGERS_COUNT" id="MANAGERS_COUNT" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['MANAGERS_COUNT']) ?>"
                               step="1" min="1" max="100" placeholder="3">
                        <div class="sp-form-hint">Общее количество менеджеров в отделе</div>
                    </div>
                </div>
            </div>

            <div class="sp-section">
                <h2 class="sp-section-title">🎯 Премиальные банки</h2>
                <div class="sp-form-grid">
                    <div class="sp-form-group">
                        <label for="BANK_PLAN_ACHIEVED" class="sp-form-label">Банк при выполнении плана</label>
                        <input type="number" name="BANK_PLAN_ACHIEVED" id="BANK_PLAN_ACHIEVED" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['BANK_PLAN_ACHIEVED']) ?>"
                               step="1000" min="0" placeholder="180000">
                        <div class="sp-form-hint">Для расчета при 100%+ выполнения (в текущей формуле не применяется)</div>
                    </div>
                    <div class="sp-form-group">
                        <label for="BANK_PLAN_NOT_ACHIEVED" class="sp-form-label">Банк при недовыполнении</label>
                        <input type="number" name="BANK_PLAN_NOT_ACHIEVED" id="BANK_PLAN_NOT_ACHIEVED" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['BANK_PLAN_NOT_ACHIEVED']) ?>"
                               step="1000" min="0" placeholder="150000">
                        <div class="sp-form-hint">Используется для расчета премии при недовыполнении плана</div>
                    </div>
                </div>
            </div>

            <div class="sp-section">
                <h2 class="sp-section-title">📊 Процентные ставки</h2>
                <div class="sp-form-grid">
                    <div class="sp-form-group">
                        <label for="RATE_PLAN" class="sp-form-label">Ставка при выполнении плана</label>
                        <input type="number" name="RATE_PLAN" id="RATE_PLAN" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['RATE_PLAN'] * 100) ?>"
                               step="0.1" min="0" max="100" placeholder="3">
                        <div class="sp-form-hint">Процент от плана для расчета базовой премии (%)</div>
                    </div>
                    <div class="sp-form-group">
                        <label for="RATE_OVER_PLAN" class="sp-form-label">Ставка за перевыполнение</label>
                        <input type="number" name="RATE_OVER_PLAN" id="RATE_OVER_PLAN" class="sp-form-input"
                               value="<?= htmlspecialchars($currentSettings['RATE_OVER_PLAN'] * 100) ?>"
                               step="0.1" min="0" max="100" placeholder="2">
                        <div class="sp-form-hint">Процент от суммы сверх плана (%)</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Калькулятор для тестирования -->
        <div class="sp-card">
            <div class="sp-section">
                <h2 class="sp-section-title">🧮 Калькулятор зарплаты</h2>
                <div class="sp-form-grid">
                    <div class="sp-form-group">
                        <label for="calc_personal" class="sp-form-label">Личные продажи менеджера</label>
                        <input type="number" id="calc_personal" class="sp-form-input" value="2000000" step="10000" min="0" placeholder="2000000">
                        <div class="sp-form-hint">Сумма продаж конкретного менеджера в рублях</div>
                    </div>
                    <div class="sp-form-group">
                        <label for="calc_department" class="sp-form-label">Общие продажи отдела</label>
                        <input type="number" id="calc_department" class="sp-form-input" value="5000000" step="10000" min="0" placeholder="5000000">
                        <div class="sp-form-hint">Суммарные продажи всего отдела в рублях</div>
                    </div>
                </div>
                <div style="margin-bottom: 20px;">
                    <button type="button" class="sp-btn sp-btn-secondary" onclick="calculateTestSalary()">🧮 Рассчитать зарплату</button>
                </div>
                <div id="calc-result" style="display:none;">
                    <div class="sp-stats-grid">
                        <div class="sp-stat-card">
                            <div class="sp-stat-label">План отдела</div>
                            <div class="sp-stat-value" id="result-plan">0 ₽</div>
                        </div>
                        <div class="sp-stat-card">
                            <div class="sp-stat-label">Выполнение плана</div>
                            <div class="sp-stat-value" id="result-percent">0%</div>
                        </div>
                        <div class="sp-stat-card">
                            <div class="sp-stat-label">Премия на отдел</div>
                            <div class="sp-stat-value" id="result-dept-bonus">0 ₽</div>
                        </div>
                        <div class="sp-stat-card">
                            <div class="sp-stat-label">Доля менеджера</div>
                            <div class="sp-stat-value" id="result-share">0%</div>
                        </div>
                        <div class="sp-stat-card">
                            <div class="sp-stat-label">Личная премия</div>
                            <div class="sp-stat-value" id="result-personal-bonus">0 ₽</div>
                        </div>
                        <div class="sp-stat-card sp-stat-card--primary">
                            <div class="sp-stat-label">ИТОГО ЗАРПЛАТА</div>
                            <div class="sp-stat-value" id="result-total">0 ₽</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <script>
    function calculateTestSalary() {
        const personalSales = parseFloat(document.getElementById('calc_personal').value) || 0;
        const departmentSales = parseFloat(document.getElementById('calc_department').value) || 0;

        // Получаем параметры из формы
        const baseSalary = parseFloat(document.getElementById('BASE_SALARY').value) || 0;
        const planPerManager = parseFloat(document.getElementById('PLAN_PER_MANAGER').value) || 0;
        const managersCount = parseInt(document.getElementById('MANAGERS_COUNT').value) || 1;
        const bankNotAchieved = parseFloat(document.getElementById('BANK_PLAN_NOT_ACHIEVED').value) || 0;
        const ratePlan = parseFloat(document.getElementById('RATE_PLAN').value) / 100 || 0;
        const rateOverPlan = parseFloat(document.getElementById('RATE_OVER_PLAN').value) / 100 || 0;

        // Расчеты
        const departmentPlan = planPerManager * managersCount;
        const completionPercent = departmentPlan > 0 ? (departmentSales / departmentPlan) * 100 : 0;

        let departmentBonus = 0;
        if (departmentPlan > 0) {
            if (departmentSales >= departmentPlan) {
                departmentBonus = departmentPlan * ratePlan + (departmentSales - departmentPlan) * rateOverPlan;
            } else {
                const completionRatio = departmentSales / departmentPlan;
                departmentBonus = bankNotAchieved * completionRatio;
            }
        }

        const employeeShare = departmentSales > 0 ? personalSales / departmentSales : 0;
        const personalBonus = departmentBonus * employeeShare;
        const totalSalary = baseSalary + personalBonus;

        // Форматирование чисел
        const formatter = new Intl.NumberFormat('ru-RU');

        // Вывод результатов
        document.getElementById('result-plan').textContent = formatter.format(Math.round(departmentPlan)) + ' ₽';
        document.getElementById('result-percent').textContent = completionPercent.toFixed(1) + '%';
        document.getElementById('result-dept-bonus').textContent = formatter.format(Math.round(departmentBonus)) + ' ₽';
        document.getElementById('result-share').textContent = (employeeShare * 100).toFixed(1) + '%';
        document.getElementById('result-personal-bonus').textContent = formatter.format(Math.round(personalBonus)) + ' ₽';
        document.getElementById('result-total').textContent = formatter.format(Math.round(totalSalary)) + ' ₽';

        document.getElementById('calc-result').style.display = 'block';
    }
    </script>

        <div class="sp-form-actions">
            <button type="submit" name="save" class="sp-btn sp-btn-primary">💾 Сохранить настройки</button>
            <a href="/bitrix/admin/sales_progress_plans_new.php" class="sp-btn sp-btn-secondary">📊 Управление планами</a>
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-btn sp-btn-secondary">📈 Дашборд</a>
        </div>
    </form>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>