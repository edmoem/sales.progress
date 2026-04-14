<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Sales\Progress\PlansTable;
use Sales\Progress\CrmHelper;

class SalesProgressWidgetComponent extends CBitrixComponent
{
    public function executeComponent()
    {
        global $USER;

        if (!$USER || !$USER->IsAuthorized()) {
            return;
        }

        if (!Loader::includeModule('sales.progress')) {
            return;
        }

        // Отключаем кеш компонента для отладки
        $this->arParams["CACHE_TIME"] = 0;

        $userId = $USER->GetID();
        $currentMonth = date('Y-m-01');

        // Очистка кеша если запрошена
        if ($_GET['clear_cache'] === 'Y') {
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cache->cleanDir('/sales_progress/deals/');
        }

        // Получаем данные
        $personalPlan = PlansTable::getUserPlan($userId, $currentMonth);
        $currentSum = CrmHelper::getUserDealsSum($userId);

        // Fallback к общим данным компании
        $companyPlan = PlansTable::getUserPlan(0, $currentMonth);
        $companySum = CrmHelper::getCompanyDealsSum();

        $displayPlan = $personalPlan > 0 ? $personalPlan : $companyPlan;
        $displaySum = $personalPlan > 0 ? $currentSum : $companySum;

        $percent = $displayPlan > 0 ? round(($displaySum / $displayPlan) * 100, 1) : 0;

        // Определяем цвет
        $progressColor = '#e0e0e0';
        if ($percent >= 100) $progressColor = '#4caf50';
        elseif ($percent >= 75) $progressColor = '#2196f3';
        elseif ($percent >= 50) $progressColor = '#ff9800';
        else $progressColor = '#f44336';

        $this->arResult = [
            'PLAN' => $displayPlan,
            'FACT' => $displaySum,
            'PERCENT' => $percent,
            'PROGRESS_COLOR' => $progressColor,
            'FORMATTED_PLAN' => number_format($displayPlan, 0, '.', ' '),
            'FORMATTED_FACT' => number_format($displaySum, 0, '.', ' '),
            'LAST_UPDATE' => date('H:i:s'), // Для отладки
            'USER_ID' => $userId // Для отладки
        ];

        $this->includeComponentTemplate();
    }
}
?>