<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\LeadsAnalytics;
use Sales\Progress\TelephonyHelper;

if (!Loader::includeModule('sales.progress')) {
    ShowError("Модуль sales.progress не установлен");
    return;
}

$APPLICATION->SetTitle("Аналитика лидов");
$APPLICATION->AddHeadString('<link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/admin-style.css">');

// Получение параметров
$startDate = $_GET['start_date'] ?? date('Y-m-01', strtotime('-1 year'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$includeTelephony = isset($_GET['telephony']) && $_GET['telephony'] === 'Y';

// Проверка доступности телефонии
$telephonyAvailable = TelephonyHelper::isTelephonyAvailable();

// Получение данных
try {
    $analytics = LeadsAnalytics::getDashboardAnalytics($startDate, $endDate, $includeTelephony);
} catch (Exception $e) {
    $analytics = [
        'trends' => [],
        'managers' => [],
        'failed_stages' => [],
        'sources' => [],
        'details' => [],
        'telephony' => null
    ];
    ShowError("Ошибка загрузки данных: " . $e->getMessage());
}

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_after.php");
?>

<div class="sp-container">
    <div class="sp-header">
        <h1 class="sp-title">
            <span class="sp-title-icon">📊</span>
            Аналитика лидов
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
            $exportUrl = "/local/modules/sales.progress/export_leads.php?start_date=$startDate&end_date=$endDate&format=xlsx";
            if ($includeTelephony) {
                $exportUrl .= '&telephony=Y';
            }
            ?>
            <a href="<?= $exportUrl ?>" class="sp-nav-btn" style="background-color: #10b981;">
                📥 Скачать Excel<?= $includeTelephony ? ' (с телефонией)' : '' ?>
            </a>
            <a href="/bitrix/admin/sales_progress_calls_analytics.php?start_date=<?= $startDate ?>&end_date=<?= $endDate ?>" class="sp-nav-btn" style="background-color: #8b5cf6;">
                📞 Аналитика по звонкам
            </a>
            <a href="/bitrix/admin/sales_progress_dashboard.php" class="sp-nav-btn">
                📊 Дашборд
            </a>
        </div>
    </div>

    <!-- Динамика лидов по месяцам -->
    <?php if (!empty($analytics['trends'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">📈 Как дела с лидогенерацией в сравнении с прошлым годом?</h2>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Месяц</th>
                    <th>Лиды</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($analytics['trends'] as $trend): ?>
                <tr>
                    <td><?= htmlspecialchars($trend['month']) ?></td>
                    <td><strong><?= number_format($trend['leads_count'], 0, ',', ' ') ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Кто как работает -->
    <?php if (!empty($analytics['managers'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">👥 Кто как работает в целом?</h2>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Сотрудник</th>
                    <th>Назначено лидов</th>
                    <th>Лиды в работе</th>
                    <th>Успешные лиды</th>
                    <th>% Конверсии лиды в успех</th>
                    <th>Провальные лиды</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($analytics['managers'] as $manager): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($manager['user_name']) ?></strong></td>
                    <td><?= number_format($manager['assigned_leads'], 0, ',', ' ') ?></td>
                    <td><?= number_format($manager['in_progress'], 0, ',', ' ') ?></td>
                    <td style="color: #10b981;"><strong><?= number_format($manager['successful'], 0, ',', ' ') ?></strong></td>
                    <td>
                        <span style="color: <?= $manager['conversion'] >= 50 ? '#10b981' : ($manager['conversion'] >= 25 ? '#f59e0b' : '#ef4444') ?>">
                            <?= $manager['conversion'] ?>%
                        </span>
                    </td>
                    <td style="color: #ef4444;"><?= number_format($manager['failed'], 0, ',', ' ') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Рейтинг отказов -->
    <?php if (!empty($analytics['failed_stages'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">⚠️ Рейтинг отказов</h2>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Отказная стадия</th>
                    <th>Лиды</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($analytics['failed_stages'], 0, 20) as $stage): ?>
                <tr>
                    <td><?= htmlspecialchars($stage['stage_name']) ?></td>
                    <td><strong><?= number_format($stage['leads_count'], 0, ',', ' ') ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Источники лидов -->
    <?php if (!empty($analytics['sources'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">🔗 Источники лидов</h2>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>Источник лида</th>
                    <th>Лиды</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($analytics['sources'] as $source): ?>
                <tr>
                    <td><?= htmlspecialchars($source['source_name']) ?></td>
                    <td><strong><?= number_format($source['leads_count'], 0, ',', ' ') ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <!-- Детализация лидов -->
    <?php if (!empty($analytics['details'])): ?>
    <div class="sp-card">
        <h2 class="sp-section-title">📋 Здесь выводятся лиды, которые попадают под ваши фильтры</h2>
        <p style="margin-bottom: 20px; color: #6b7280;">Показано первых <?= min(count($analytics['details']), 50000) ?> лидов</p>
        <table class="sp-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Сотрудник</th>
                    <th>Дата создания</th>
                    <th>Дата закрытия</th>
                    <th>Статус</th>
                    <th>UTM Source</th>
                    <th>UTM Campaign</th>
                    <th>Ссылка</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (array_slice($analytics['details'], 0, 100) as $lead): ?>
                <tr>
                    <td><?= $lead['id'] ?></td>
                    <td><?= htmlspecialchars($lead['assigned_by_name']) ?></td>
                    <td><?= htmlspecialchars($lead['date_create']) ?></td>
                    <td><?= htmlspecialchars($lead['date_closed']) ?></td>
                    <td><?= htmlspecialchars($lead['status_name']) ?></td>
                    <td><?= htmlspecialchars($lead['utm_source']) ?></td>
                    <td><?= htmlspecialchars($lead['utm_campaign']) ?></td>
                    <td>
                        <a href="<?= htmlspecialchars($lead['lead_url']) ?>" target="_blank" style="color: #3b82f6;">
                            Открыть
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (count($analytics['details']) > 100): ?>
        <p style="margin-top: 20px; color: #6b7280; text-align: center;">
            ...и еще <?= number_format(count($analytics['details']) - 100, 0, ',', ' ') ?> лидов.
            Скачайте Excel для полного отчета.
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/epilog_admin.php");
?>
