<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\TelephonyAnalytics;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Аналитика по звонкам");
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Получение параметров
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-1 month'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Получение данных
try {
    $overviewStats = TelephonyAnalytics::getCallsOverviewStats($startDate, $endDate);
    $managersStats = TelephonyAnalytics::getManagersCallStats($startDate, $endDate);
    $callsDetails = TelephonyAnalytics::getCallsDetails($startDate, $endDate, 50);
} catch (Exception $e) {
    $overviewStats = [];
    $managersStats = [];
    $callsDetails = ['calls' => [], 'total' => 0];
    ShowError("Ошибка загрузки данных: " . $e->getMessage());
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">📞</span>
            Аналитика по звонкам
        </h1>
        <div class="sp-nav">
            <form method="get" style="display: flex; gap: 10px; align-items: center;">
                <input type="date" name="start_date" value="<?= htmlspecialchars($startDate) ?>"
                       class="sp-form-input" style="background: rgba(255,255,255,0.2); color: white; border-color: rgba(255,255,255,0.3);">
                <span style="color: white;">—</span>
                <input type="date" name="end_date" value="<?= htmlspecialchars($endDate) ?>"
                       class="sp-form-input" style="background: rgba(255,255,255,0.2); color: white; border-color: rgba(255,255,255,0.3);">
                <button type="submit" class="sp-nav-btn">Обновить</button>
            </form>

            <?php
            $exportUrl = "/local/modules/sales.progress/export_calls.php?start_date=$startDate&end_date=$endDate&format=xlsx";
            ?>
            <a href="<?= $exportUrl ?>" class="sp-nav-btn" style="background-color: #10b981;">
                📥 Скачать Excel
            </a>
            <a href="/bitrix/admin/sales_progress_leads_analytics.php" class="sp-nav-btn">
                📊 Аналитика лидов
            </a>
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
        </div>
    </div>

    <!-- Общая статистика -->
    <?php if (!empty($overviewStats)): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">📊 Общая статистика по звонкам</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
            <div style="background: #f0f9ff; padding: 15px; border-radius: 8px; border-left: 4px solid #0ea5e9;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Всего звонков</div>
                <div style="font-size: 24px; font-weight: bold; color: #0369a1;"><?= number_format($overviewStats['count_all'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #fef3c7; padding: 15px; border-radius: 8px; border-left: 4px solid #f59e0b;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Эфирное время, мин</div>
                <div style="font-size: 24px; font-weight: bold; color: #d97706;"><?= number_format($overviewStats['airtime'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #f0fdf4; padding: 15px; border-radius: 8px; border-left: 4px solid #10b981;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Средняя продолжительность, мин</div>
                <div style="font-size: 24px; font-weight: bold; color: #059669;"><?= number_format($overviewStats['avg_duration'], 2) ?></div>
            </div>
            <div style="background: #dbeafe; padding: 15px; border-radius: 8px; border-left: 4px solid #3b82f6;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во вход. звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #2563eb;"><?= number_format($overviewStats['count_in'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #dcfce7; padding: 15px; border-radius: 8px; border-left: 4px solid #22c55e;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во вх. эффект. звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #16a34a;"><?= number_format($overviewStats['count_effective_in'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #fee2e2; padding: 15px; border-radius: 8px; border-left: 4px solid #ef4444;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во пропущ-ых звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #dc2626;"><?= number_format($overviewStats['count_fail_in'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #f3e8ff; padding: 15px; border-radius: 8px; border-left: 4px solid #a855f7;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во успешных звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #9333ea;"><?= number_format($overviewStats['count_won'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #e0e7ff; padding: 15px; border-radius: 8px; border-left: 4px solid #6366f1;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во исх. звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #4f46e5;"><?= number_format($overviewStats['count_out'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #d1fae5; padding: 15px; border-radius: 8px; border-left: 4px solid #10b981;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во исх. эффект. звонков, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #059669;"><?= number_format($overviewStats['count_effective_out'], 0, ',', ' ') ?></div>
            </div>
            <div style="background: #fecaca; padding: 15px; border-radius: 8px; border-left: 4px solid #f87171;">
                <div style="font-size: 12px; color: #64748b; margin-bottom: 5px;">Кол-во недозвонов, шт</div>
                <div style="font-size: 24px; font-weight: bold; color: #ef4444;"><?= number_format($overviewStats['count_fail_out'], 0, ',', ' ') ?></div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Статистика по менеджерам -->
    <?php if (!empty($managersStats)): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">👥 Звонки по менеджерам</h2>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Менеджер</th>
                    <th>Всего звонков</th>
                    <th>Исходящих</th>
                    <th>Входящих</th>
                    <th>Эффективных</th>
                    <th>Эффект. исх.</th>
                    <th>Эффект. вх.</th>
                    <th>Эфир, мин</th>
                    <th>Эфир исх., мин</th>
                    <th>Эфир вх., мин</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($managersStats as $manager): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($manager['portal_user']) ?></strong></td>
                    <td><?= number_format($manager['stats']['count_all'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['count_out'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['count_in'], 0, ',', ' ') ?></td>
                    <td style="color: #10b981;"><strong><?= number_format($manager['stats']['count_effective'], 0, ',', ' ') ?></strong></td>
                    <td><?= number_format($manager['stats']['count_effective_out'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['count_effective_in'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['airtime'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['airtime_out'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['stats']['airtime_in'], 0, ',', ' ') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Детализация по звонкам -->
    <?php if (!empty($callsDetails['calls'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">📋 Детализация по звонкам</h2>
        <p style="margin-bottom: 20px; color: #6b7280;">
            Показано первых <?= count($callsDetails['calls']) ?> из <?= number_format($callsDetails['total'], 0, ',', ' ') ?> звонков
        </p>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Дата звонка</th>
                    <th>Телефон клиента</th>
                    <th>Статус звонка</th>
                    <th>Сотрудник</th>
                    <th>Тип звонка</th>
                    <th>Длительность звонка</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($callsDetails['calls'] as $call): ?>
                <tr>
                    <td><?= htmlspecialchars($call['call_start_time']) ?></td>
                    <td><?= htmlspecialchars($call['phone_number']) ?></td>
                    <td>
                        <span style="color: <?= $call['status'] === 'Успешный' ? '#10b981' : '#ef4444' ?>">
                            <?= htmlspecialchars($call['status']) ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($call['portal_user']) ?></td>
                    <td>
                        <span style="color: <?= $call['type'] === 'Исходящий' ? '#3b82f6' : '#f59e0b' ?>">
                            <?= htmlspecialchars($call['type']) ?>
                        </span>
                    </td>
                    <td><?= $call['call_duration'] ?> сек</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>
