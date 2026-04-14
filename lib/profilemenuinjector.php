<?php

namespace Sales\Progress;

use Bitrix\Main\Page\Asset;
use Bitrix\Main\Loader;

/**
 * Внедрение виджета в выпадающее меню профиля
 */
class ProfileMenuInjector
{
    /**
     * Инжектим виджет в меню профиля
     */
    public static function injectToProfileMenu(&$content)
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
        if (!Loader::includeModule('sales.progress')) {
            return;
        }

        $userId = $USER->GetID();
        if (!PlansTable::shouldShowWidget($userId)) {
            return;
        }

        // Проверяем текущую страницу
        $currentPage = $APPLICATION->GetCurPage(false);
        $allowedPages = ['/', '/company/', '/workgroups/', '/crm/', '/tasks/', '/calendar/', '/stream/'];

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

        // Добавляем CSS и JS
        Asset::getInstance()->addCss('/local/modules/sales.progress/assets/css/profile-widget.css');
        Asset::getInstance()->addJs('/local/modules/sales.progress/assets/js/profile-widget.js');

        // Добавляем скрытый контейнер с данными для JS
        $widgetData = self::getWidgetData();
        $widgetDataJson = \Bitrix\Main\Web\Json::encode($widgetData);

        // Вставляем данные в конец body
        $dataScript = '
        <script type="text/javascript">
            window.SalesProgressData = ' . $widgetDataJson . ';
        </script>
        <div id="sales-progress-widget-data" style="display:none;"
             data-ajax-url="/local/modules/sales.progress/ajax.php"
             data-user-id="' . $userId . '"></div>
        ';

        // Ищем закрывающий тег body и вставляем перед ним
        if (strpos($content, '</body>') !== false) {
            $content = str_replace('</body>', $dataScript . '</body>', $content);
        } else {
            $content .= $dataScript;
        }
    }

    /**
     * Получает данные для виджета
     */
    private static function getWidgetData()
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

        $monthNames = [
            1 => 'Январь', 2 => 'Февраль', 3 => 'Март',
            4 => 'Апрель', 5 => 'Май', 6 => 'Июнь',
            7 => 'Июль', 8 => 'Август', 9 => 'Сентябрь',
            10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
        ];

        return [
            'month' => $monthNames[date('n')],
            'personal' => [
                'plan' => $personalPlan,
                'fact' => $personalFact,
                'percent' => $personalPercent
            ],
            'company' => [
                'plan' => $companyPlan,
                'fact' => $companyFact,
                'percent' => $companyPercent
            ]
        ];
    }
}