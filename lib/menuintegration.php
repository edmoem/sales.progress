<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;

/**
 * Интеграция в меню через события Битрикс
 */
class MenuIntegration
{
    /**
     * Обработчик события построения меню
     */
    public static function onBuildGlobalMenu(&$aGlobalMenu, &$aModuleMenu)
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return;
        }

        if (!Loader::includeModule('sales.progress')) {
            return;
        }

        $userId = $USER->GetID();
        if (!PlansTable::shouldShowWidget($userId)) {
            return;
        }

        // Добавляем пункт меню
        $aModuleMenu[] = [
            "parent_menu" => "global_menu_desktop",
            "section" => "sales_progress",
            "sort" => 100,
            "text" => "Прогресс продаж",
            "title" => "Прогресс выполнения плана продаж",
            "icon" => "sales_progress_menu_icon",
            "page_icon" => "sales_progress_page_icon",
            "items_id" => "menu_sales_progress",
            "items" => [
                [
                    "text" => self::getProgressHTML(),
                    "html" => true,
                    "dynamic" => true
                ]
            ]
        ];
    }

    /**
     * Для события OnProlog - добавление в глобальные переменные
     */
    public static function onProlog()
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return;
        }

        if (!Loader::includeModule('sales.progress')) {
            return;
        }

        $userId = $USER->GetID();
        if (!PlansTable::shouldShowWidget($userId)) {
            return;
        }

        // Добавляем HTML прогресса в глобальную переменную
        if (!isset($GLOBALS['APPLICATION_CUSTOM_BLOCKS'])) {
            $GLOBALS['APPLICATION_CUSTOM_BLOCKS'] = [];
        }

        $GLOBALS['APPLICATION_CUSTOM_BLOCKS']['sales_progress'] = self::getProgressHTML();

        // Для нового интерфейса Битрикс24
        if (defined('SITE_TEMPLATE_ID') && SITE_TEMPLATE_ID === 'bitrix24') {
            // Добавляем в контекст страницы
            \Bitrix\Main\UI\Extension::load('sales.progress');
        }
    }

    /**
     * HTML виджета прогресса
     */
    private static function getProgressHTML()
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
        <div class="sales-progress-menu-widget">
            <style>
                .sales-progress-menu-widget {
                    padding: 12px;
                    background: #f8f9fa;
                    border-radius: 8px;
                    margin: 8px;
                    min-width: 280px;
                }
                .spmw-header {
                    font-size: 14px;
                    font-weight: 600;
                    margin-bottom: 12px;
                    color: #333;
                }
                .spmw-item {
                    margin-bottom: 10px;
                }
                .spmw-label {
                    font-size: 12px;
                    color: #666;
                    margin-bottom: 4px;
                }
                .spmw-progress {
                    height: 18px;
                    background: #e0e0e0;
                    border-radius: 9px;
                    overflow: hidden;
                }
                .spmw-fill {
                    height: 100%;
                    background: #4caf50;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: white;
                    font-size: 11px;
                    font-weight: 600;
                }
                .spmw-fill.company {
                    background: #2196f3;
                }
                .spmw-value {
                    font-size: 11px;
                    color: #999;
                    margin-top: 2px;
                }
            </style>

            <div class="spmw-header">📊 Прогресс <?= $monthName ?></div>

            <div class="spmw-item">
                <div class="spmw-label">💼 Личный план</div>
                <div class="spmw-progress">
                    <div class="spmw-fill" style="width: <?= min(100, $personalPercent) ?>%">
                        <?= $personalPercent ?>%
                    </div>
                </div>
                <div class="spmw-value">
                    <?= number_format($personalFact, 0, ',', ' ') ?> / <?= number_format($personalPlan, 0, ',', ' ') ?>₽
                </div>
            </div>

            <div class="spmw-item">
                <div class="spmw-label">🏢 План компании</div>
                <div class="spmw-progress">
                    <div class="spmw-fill company" style="width: <?= min(100, $companyPercent) ?>%">
                        <?= $companyPercent ?>%
                    </div>
                </div>
                <div class="spmw-value">
                    <?= number_format($companyFact, 0, ',', ' ') ?> / <?= number_format($companyPlan, 0, ',', ' ') ?>₽
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}