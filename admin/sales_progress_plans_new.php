<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\PlansTable;
use Sales\Progress\CrmHelper;
use Sales\Progress\DateHelper;
use Sales\Progress\HistoryTable;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Управление планами продаж");
// Прямое подключение CSS в head (как в расширенных отчетах)
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Обработка сохранения
if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_bitrix_sessid()) {
    try {
        $userId = intval($_POST['user_id']);
        $monthInput = trim($_POST['month']);
        $plan = floatval($_POST['plan']);

        if (empty($monthInput)) {
            throw new Exception("Месяц не выбран");
        }

        // Валидация даты
        if (!DateHelper::validateDate($monthInput . '-01')) {
            throw new Exception("Неверная дата");
        }

        $month = $monthInput . '-01';

        if (PlansTable::setUserPlan($userId, $month, $plan)) {
            // Обновляем кэш статистики
            if ($userId == 0) {
                HistoryTable::saveCompanyStats($month);
            } else {
                HistoryTable::saveUserStats($userId, $month);
            }

            // Сбрасываем кеш
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cache->cleanDir('/sales.progress/');

            LocalRedirect($APPLICATION->GetCurPage() . "?success=1");
        } else {
            throw new Exception("Не удалось сохранить план");
        }

    } catch (Exception $e) {
        ShowError("Ошибка: " . $e->getMessage());
    }
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");

$managers = CrmHelper::getSalesManagers();
$currentMonth = DateHelper::getCurrentMonthStart()->format('Y-m');

if ($_GET['success'] == 1) {
    CAdminMessage::ShowMessage("План успешно сохранен");
}
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">💼</span>
            Управление планами
        </h1>
        <div class="sp-nav">
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
            <a href="/bitrix/admin/sales_progress_advanced_reports.php" class="sp-nav-btn">
                📈 Отчеты
            </a>
            <a href="/bitrix/admin/sales_progress_exports.php" class="sp-nav-btn">
                📤 Выгрузки
            </a>
        </div>
    </div>

    <!-- Форма добавления плана -->
    <div class="sp-card">
        <h2 class="sp-section-title">➕ Установить план</h2>

        <div class="sp-info-box">
            <p class="sp-info-text">
                Установите план продаж для менеджера или общий план компании на выбранный месяц.
                План рассчитывается по валовой прибыли.
            </p>
        </div>

        <form method="post" action="<?= $APPLICATION->GetCurPage() ?>">
            <?= bitrix_sessid_post() ?>

            <div class="sp-form-grid">
                <div class="sp-form-group">
                    <label class="sp-form-label">Менеджер</label>
                    <select name="user_id" class="sp-form-select" required>
                        <option value="0">🏢 Общий план компании</option>
                        <?php foreach ($managers as $manager): ?>
                            <option value="<?= $manager['ID'] ?>">
                                👤 <?= htmlspecialchars($manager['NAME']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label">Месяц</label>
                    <select name="month" class="sp-form-select" required>
                        <?php foreach (DateHelper::getAvailableMonths(12) as $month): ?>
                            <option value="<?= $month['value'] ?>" <?= $month['value'] == $currentMonth ? 'selected' : '' ?>>
                                <?= $month['label'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label">План (₽)</label>
                    <input type="number" name="plan" class="sp-form-input" min="0" step="1" required
                           placeholder="Введите сумму плана">
                </div>
            </div>

            <button type="submit" class="sp-btn sp-btn-primary">
                💾 Сохранить план
            </button>
        </form>
    </div>

    <!-- Текущие планы -->
    <div class="sp-card">
        <h2 class="sp-section-title">📋 Текущие планы</h2>

        <?php
        $currentMonthDate = DateHelper::getCurrentMonthStart()->format('Y-m-d');

        // Получаем планы
        $plans = [];
        try {
            $plans = PlansTable::getList([
                'filter' => ['MONTH_STR' => $currentMonthDate],
                'select' => ['ID', 'USER_ID', 'PERSONAL_PLAN', 'SHOW_WIDGET', 'EXCLUDE_FROM_CALCULATIONS', 'SHOW_ADMIN_WIDGET']
            ])->fetchAll();
        } catch (\Exception $e) {
            $plans = [];
        }

        $plansByUser = [];
        foreach ($plans as $plan) {
            $plansByUser[$plan['USER_ID']] = $plan;
        }

        // Добавляем план компании
        $companyPlan = isset($plansByUser[0]) ? floatval($plansByUser[0]['PERSONAL_PLAN']) : 0;
        $companyFact = CrmHelper::getCompanyDealsSum(null, null, $currentMonthDate);
        $companyPercent = $companyPlan > 0 ? round(($companyFact / $companyPlan) * 100, 1) : 0;
        ?>

        <table class="sp-table">
            <thead>
                <tr>
                    <th>Менеджер</th>
                    <th>План</th>
                    <th>Факт</th>
                    <th>Выполнение</th>
                    <th>Прогресс</th>
                    <th>Виджет</th>
                    <th>Исключить</th>
                    <th>Админ виджет</th>
                </tr>
            </thead>
            <tbody>
                <!-- План компании -->
                <tr style="background: #f9fafb; font-weight: 600;">
                    <td>🏢 ОБЩИЙ ПЛАН КОМПАНИИ</td>
                    <td><?= number_format($companyPlan, 0, ',', ' ') ?>₽</td>
                    <td><?= number_format($companyFact, 0, ',', ' ') ?>₽</td>
                    <td>
                        <span style="color: <?= $companyPercent >= 100 ? '#10b981' : ($companyPercent >= 75 ? '#f59e0b' : '#ef4444') ?>">
                            <?= $companyPercent ?>%
                        </span>
                    </td>
                    <td style="width: 200px;">
                        <div class="sp-progress-bar">
                            <div class="sp-progress-fill <?= $companyPercent >= 100 ? 'success' : ($companyPercent >= 75 ? 'warning' : 'danger') ?>"
                                 style="width: <?= min(100, $companyPercent) ?>%"></div>
                        </div>
                    </td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                </tr>

                <!-- Планы менеджеров -->
                <?php foreach ($managers as $manager): ?>
                    <?php
                    $userPlan = isset($plansByUser[$manager['ID']]) ? floatval($plansByUser[$manager['ID']]['PERSONAL_PLAN']) : 0;
                    $userFact = CrmHelper::getUserDealsSum($manager['ID']);
                    $userPercent = $userPlan > 0 ? round(($userFact / $userPlan) * 100, 1) : 0;
                    $showWidget = isset($plansByUser[$manager['ID']]['SHOW_WIDGET']) ? $plansByUser[$manager['ID']]['SHOW_WIDGET'] : 'Y';
                    $excludeFromCalc = isset($plansByUser[$manager['ID']]['EXCLUDE_FROM_CALCULATIONS']) ? $plansByUser[$manager['ID']]['EXCLUDE_FROM_CALCULATIONS'] : 'N';
                    $showAdminWidget = isset($plansByUser[$manager['ID']]['SHOW_ADMIN_WIDGET']) ? $plansByUser[$manager['ID']]['SHOW_ADMIN_WIDGET'] : 'N';
                    $planId = isset($plansByUser[$manager['ID']]['ID']) ? $plansByUser[$manager['ID']]['ID'] : 0;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($manager['NAME']) ?></td>
                        <td><?= number_format($userPlan, 0, ',', ' ') ?>₽</td>
                        <td><?= number_format($userFact, 0, ',', ' ') ?>₽</td>
                        <td>
                            <span style="color: <?= $userPercent >= 100 ? '#10b981' : ($userPercent >= 75 ? '#f59e0b' : '#ef4444') ?>">
                                <?= $userPercent ?>%
                            </span>
                        </td>
                        <td style="width: 200px;">
                            <div class="sp-progress-bar">
                                <div class="sp-progress-fill <?= $userPercent >= 100 ? 'success' : ($userPercent >= 75 ? 'warning' : 'danger') ?>"
                                     style="width: <?= min(100, $userPercent) ?>%"></div>
                            </div>
                        </td>
                        <td>
                            <label class="sp-toggle">
                                <input type="checkbox"
                                       <?= $showWidget === 'Y' ? 'checked' : '' ?>
                                       onchange="toggleSetting(<?= $manager['ID'] ?>, 'show_widget', this.checked)"
                                       title="Показывать виджет">
                                <span class="sp-toggle-slider"></span>
                            </label>
                        </td>
                        <td>
                            <label class="sp-toggle">
                                <input type="checkbox"
                                       <?= $excludeFromCalc === 'Y' ? 'checked' : '' ?>
                                       onchange="toggleSetting(<?= $manager['ID'] ?>, 'exclude_from_calculations', this.checked)"
                                       title="Исключить из расчетов">
                                <span class="sp-toggle-slider"></span>
                            </label>
                        </td>
                        <td>
                            <label class="sp-toggle">
                                <input type="checkbox"
                                       <?= $showAdminWidget === 'Y' ? 'checked' : '' ?>
                                       onchange="toggleSetting(<?= $manager['ID'] ?>, 'show_admin_widget', this.checked)"
                                       title="Показывать административный виджет">
                                <span class="sp-toggle-slider"></span>
                            </label>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleSetting(userId, setting, isChecked) {
    const value = isChecked ? 'Y' : 'N';
    const month = '<?= date('Y-m-01') ?>';

    // Отправляем AJAX запрос
    fetch('/local/modules/sales.progress/ajax.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=toggle_setting&user_id=' + userId + '&setting=' + setting + '&value=' + value + '&month=' + month + '&sessid=' + BX.bitrix_sessid()
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Показываем уведомление об успехе
            if (typeof BX !== 'undefined' && BX.UI && BX.UI.Notification) {
                BX.UI.Notification.Center.notify({
                    content: 'Настройка успешно обновлена',
                    position: 'top-right',
                    autoHideDelay: 2000
                });
            }
        } else {
            alert('Ошибка: ' + (data.error || 'Не удалось обновить настройку'));
            // Возвращаем чекбокс в прежнее состояние
            event.target.checked = !isChecked;
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Ошибка при обновлении настройки');
        // Возвращаем чекбокс в прежнее состояние
        event.target.checked = !isChecked;
    });
}
</script>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>