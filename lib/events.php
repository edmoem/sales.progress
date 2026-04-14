<?php

namespace Sales\Progress;

use Bitrix\Main\Page\Asset;

class Events
{
    public static function onEndBufferContent(&$content)
    {
        global $USER, $APPLICATION;

        // Подключаем только для авторизованных пользователей
        if (!$USER || !$USER->IsAuthorized()) {
            return;
        }

        // Не подключаем в админке
        if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
            return;
        }

        // Не подключаем для AJAX запросов
        if ($_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest') {
            return;
        }

        // Подключаем JS и CSS на главных страницах Bitrix24
        $currentPage = $APPLICATION->GetCurPage(false);

        // Подключаем на главной странице и в основных разделах
        if ($currentPage === '/' ||
            strpos($currentPage, '/company/') === 0 ||
            strpos($currentPage, '/workgroups/') === 0 ||
            strpos($currentPage, '/crm/') === 0 ||
            strpos($currentPage, '/tasks/') === 0 ||
            strpos($currentPage, '/calendar/') === 0) {

            // Добавляем скрипт в конец страницы
            $content .= '
                <script type="text/javascript" src="/local/modules/sales.progress/assets/js/widget.js"></script>
                <link rel="stylesheet" type="text/css" href="/local/modules/sales.progress/assets/css/widget.css">
            ';
        }
    }
}