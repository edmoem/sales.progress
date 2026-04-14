<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Sales\Progress\PlansTable;
use Sales\Progress\CrmHelper;

class SalesProgressWidgetComponent extends CBitrixComponent
{
    public function executeComponent()
    {
        global $USER;

        // Проверки
        if (!$USER->IsAuthorized()) {
            return;
        }

        if (!Loader::includeModule('sales.progress')) {
            return;
        }

        // Проверяем видимость виджета
        $userId = $USER->GetID();
        if (!PlansTable::shouldShowWidget($userId)) {
            return;
        }

        // Получаем данные
        $currentMonth = date('Y-m-01');

        $this->arResult = [
            'USER_ID' => $userId,
            'MONTH' => date('n'),
            'MONTH_NAME' => $this->getMonthName(date('n')),
            'PERSONAL_PLAN' => PlansTable::getUserPlan($userId, $currentMonth),
            'PERSONAL_FACT' => CrmHelper::getUserDealsSum($userId),
            'COMPANY_PLAN' => PlansTable::getUserPlan(0, $currentMonth),
            'COMPANY_FACT' => CrmHelper::getCompanyDealsSum(),
            'AJAX_URL' => '/local/modules/sales.progress/ajax.php'
        ];

        // Вычисляем проценты
        $this->arResult['PERSONAL_PERCENT'] = $this->arResult['PERSONAL_PLAN'] > 0
            ? round(($this->arResult['PERSONAL_FACT'] / $this->arResult['PERSONAL_PLAN']) * 100, 1)
            : 0;

        $this->arResult['COMPANY_PERCENT'] = $this->arResult['COMPANY_PLAN'] > 0
            ? round(($this->arResult['COMPANY_FACT'] / $this->arResult['COMPANY_PLAN']) * 100, 1)
            : 0;

        $this->includeComponentTemplate();
    }

    private function getMonthName($monthNumber)
    {
        $months = [
            1 => 'Январь',
            2 => 'Февраль',
            3 => 'Март',
            4 => 'Апрель',
            5 => 'Май',
            6 => 'Июнь',
            7 => 'Июль',
            8 => 'Август',
            9 => 'Сентябрь',
            10 => 'Октябрь',
            11 => 'Ноябрь',
            12 => 'Декабрь'
        ];

        return $months[$monthNumber] ?? '';
    }
}