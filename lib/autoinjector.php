<?php

namespace Sales\Progress;

use Bitrix\Main\Page\Asset;
use Bitrix\Main\Page\AssetLocation;

/**
 * Автоматическое внедрение виджета в интерфейс
 */
class AutoInjector
{
    /**
     * Автоматически добавляет виджет в интерфейс
     */
    public static function injectWidget(&$content)
    {
        global $USER, $APPLICATION;

        // Базовые проверки
        if (!$USER || !$USER->IsAuthorized()) {
            return;
        }

        if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
            return;
        }

        if ($_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            return;
        }

        // Проверяем видимость
        if (!\Bitrix\Main\Loader::includeModule('sales.progress')) {
            return;
        }

        $userId = $USER->GetID();
        if (!PlansTable::shouldShowWidget($userId)) {
            return;
        }

        // Определяем где мы находимся
        $currentPage = $APPLICATION->GetCurPage(false);
        $allowedPages = ['/', '/company/', '/workgroups/', '/crm/', '/tasks/', '/calendar/'];

        $isAllowed = false;
        foreach ($allowedPages as $page) {
            if ($currentPage === $page || strpos($currentPage, $page) === 0) {
                $isAllowed = true;
                break;
            }
        }

        if (!$isAllowed) {
            return;
        }

        // Получаем HTML виджета
        $widgetHtml = self::getWidgetHtml();

        // Ищем место для вставки виджета
        // Вариант 1: После открытия body
        if (strpos($content, '<body') !== false) {
            $content = preg_replace('/(<body[^>]*>)/i', '$1' . $widgetHtml, $content, 1);
            return;
        }

        // Вариант 2: В конец страницы перед </body>
        if (strpos($content, '</body>') !== false) {
            $content = str_replace('</body>', $widgetHtml . '</body>', $content);
            return;
        }

        // Вариант 3: Просто в конец
        $content .= $widgetHtml;
    }

    /**
     * Генерирует HTML виджета
     */
    private static function getWidgetHtml()
    {
        global $USER;

        $userId = $USER->GetID();
        $currentMonth = date('Y-m-01');

        // Получаем данные
        $personalPlan = PlansTable::getUserPlan($userId, $currentMonth);
        $personalFact = CrmHelper::getUserDealsSum($userId);
        $personalPercent = $personalPlan > 0 ? round(($personalFact / $personalPlan) * 100, 1) : 0;

        $companyPlan = PlansTable::getUserPlan(0, $currentMonth);
        $companyFact = CrmHelper::getCompanyDealsSum();
        $companyPercent = $companyPlan > 0 ? round(($companyFact / $companyPlan) * 100, 1) : 0;

        $monthName = [
            1 => 'Январь', 2 => 'Февраль', 3 => 'Март',
            4 => 'Апрель', 5 => 'Май', 6 => 'Июнь',
            7 => 'Июль', 8 => 'Август', 9 => 'Сентябрь',
            10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
        ][date('n')];

        ob_start();
        ?>
        <style>
        .sales-progress-auto-widget {
            position: fixed;
            right: 20px;
            bottom: 20px;
            width: 320px;
            background: white;
            border: 1px solid #e8e9ec;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            padding: 16px;
            z-index: 9999;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            transition: transform 0.3s ease;
        }
        .sales-progress-auto-widget.minimized {
            transform: translateY(calc(100% - 40px));
        }
        .spaw-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            cursor: pointer;
        }
        .spaw-title {
            font-size: 14px;
            font-weight: 600;
            color: #2e3338;
        }
        .spaw-toggle {
            background: none;
            border: none;
            font-size: 16px;
            cursor: pointer;
            color: #828b95;
            padding: 0;
            width: 20px;
            height: 20px;
            line-height: 1;
        }
        .spaw-content {
            transition: opacity 0.3s ease;
        }
        .sales-progress-auto-widget.minimized .spaw-content {
            opacity: 0;
            height: 0;
            overflow: hidden;
        }
        .spaw-item {
            margin-bottom: 12px;
        }
        .spaw-item-label {
            font-size: 12px;
            color: #525c69;
            margin-bottom: 4px;
        }
        .spaw-progress-bar {
            height: 20px;
            background: #f5f7fa;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
            margin-bottom: 4px;
        }
        .spaw-progress-fill {
            height: 100%;
            border-radius: 10px;
            transition: width 0.5s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
        }
        .spaw-progress-fill.personal {
            background: linear-gradient(90deg, #4caf50, #81c784);
        }
        .spaw-progress-fill.company {
            background: linear-gradient(90deg, #2196f3, #64b5f6);
        }
        .spaw-progress-text {
            color: white;
            font-size: 11px;
            font-weight: 600;
        }
        .spaw-values {
            font-size: 11px;
            color: #828b95;
            text-align: right;
        }
        @media (max-width: 480px) {
            .sales-progress-auto-widget {
                width: calc(100% - 20px);
                right: 10px;
                bottom: 10px;
            }
        }
        </style>

        <div class="sales-progress-auto-widget" id="sales-progress-auto-widget">
            <div class="spaw-header" onclick="toggleSalesWidget()">
                <span class="spaw-title">📊 Прогресс <?= $monthName ?></span>
                <button class="spaw-toggle">▼</button>
            </div>

            <div class="spaw-content">
                <!-- Личный план -->
                <div class="spaw-item">
                    <div class="spaw-item-label">💼 Личный план</div>
                    <div class="spaw-progress-bar">
                        <div class="spaw-progress-fill personal" style="width: <?= min(100, $personalPercent) ?>%">
                            <span class="spaw-progress-text"><?= $personalPercent ?>%</span>
                        </div>
                    </div>
                    <div class="spaw-values">
                        <?= number_format($personalFact, 0, ',', ' ') ?> / <?= number_format($personalPlan, 0, ',', ' ') ?>₽
                    </div>
                </div>

                <!-- План компании -->
                <div class="spaw-item">
                    <div class="spaw-item-label">🏢 План компании</div>
                    <div class="spaw-progress-bar">
                        <div class="spaw-progress-fill company" style="width: <?= min(100, $companyPercent) ?>%">
                            <span class="spaw-progress-text"><?= $companyPercent ?>%</span>
                        </div>
                    </div>
                    <div class="spaw-values">
                        <?= number_format($companyFact, 0, ',', ' ') ?> / <?= number_format($companyPlan, 0, ',', ' ') ?>₽
                    </div>
                </div>
            </div>
        </div>

        <script>
        function toggleSalesWidget() {
            const widget = document.getElementById('sales-progress-auto-widget');
            const toggle = widget.querySelector('.spaw-toggle');

            if (widget.classList.contains('minimized')) {
                widget.classList.remove('minimized');
                toggle.textContent = '▼';
                localStorage.setItem('sales_widget_minimized', 'false');
            } else {
                widget.classList.add('minimized');
                toggle.textContent = '▲';
                localStorage.setItem('sales_widget_minimized', 'true');
            }
        }

        // Восстанавливаем состояние из localStorage
        document.addEventListener('DOMContentLoaded', function() {
            if (localStorage.getItem('sales_widget_minimized') === 'true') {
                const widget = document.getElementById('sales-progress-auto-widget');
                if (widget) {
                    widget.classList.add('minimized');
                    widget.querySelector('.spaw-toggle').textContent = '▲';
                }
            }

            // Автообновление каждые 30 секунд
            setInterval(function() {
                fetch('/local/modules/sales.progress/ajax.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: 'action=get_widget_data'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        updateAutoWidget(data.data);
                    }
                });
            }, 30000);
        });

        function updateAutoWidget(data) {
            const widget = document.getElementById('sales-progress-auto-widget');
            if (!widget) return;

            // Обновляем личный план
            const personalFill = widget.querySelector('.spaw-progress-fill.personal');
            personalFill.style.width = Math.min(100, data.personal.percent) + '%';
            personalFill.querySelector('.spaw-progress-text').textContent = data.personal.percent + '%';

            const personalValues = widget.querySelectorAll('.spaw-values')[0];
            personalValues.textContent = formatNumber(data.personal.current) + ' / ' + formatNumber(data.personal.plan) + '₽';

            // Обновляем план компании
            const companyFill = widget.querySelector('.spaw-progress-fill.company');
            companyFill.style.width = Math.min(100, data.company.percent) + '%';
            companyFill.querySelector('.spaw-progress-text').textContent = data.company.percent + '%';

            const companyValues = widget.querySelectorAll('.spaw-values')[1];
            companyValues.textContent = formatNumber(data.company.current) + ' / ' + formatNumber(data.company.plan) + '₽';
        }

        function formatNumber(num) {
            return Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        }
        </script>
        <?php
        return ob_get_clean();
    }
}