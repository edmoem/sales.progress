<?php

namespace Sales\Progress;

use Bitrix\Main\Page\Asset;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;

class WidgetManager
{
    /**
     * Регистрирует виджет на странице
     */
    public static function registerWidget()
    {
        global $USER, $APPLICATION;

        // Проверки безопасности
        if (!$USER || !$USER->IsAuthorized()) {
            return false;
        }

        if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
            return false;
        }

        // Проверяем видимость виджета
        try {
            $userId = $USER->GetID();
            if (!PlansTable::shouldShowWidget($userId)) {
                return false;
            }
        } catch (\Exception $e) {
            // В случае ошибки показываем виджет по умолчанию
        }

        // Проверяем текущую страницу
        $currentPage = $APPLICATION->GetCurPage(false);
        $allowedPages = [
            '/',
            '/company/',
            '/workgroups/',
            '/crm/',
            '/tasks/',
            '/calendar/'
        ];

        $isAllowedPage = false;
        foreach ($allowedPages as $allowedPage) {
            if ($currentPage === $allowedPage || strpos($currentPage, $allowedPage) === 0) {
                $isAllowedPage = true;
                break;
            }
        }

        if (!$isAllowedPage) {
            return false;
        }

        // Регистрируем ресурсы
        Asset::getInstance()->addJs('/local/modules/sales.progress/assets/js/widget.js');
        Asset::getInstance()->addCss('/local/modules/sales.progress/assets/css/widget.css');

        return true;
    }

    /**
     * Проверяет, нужно ли показывать виджет на текущей странице
     */
    public static function shouldShowOnCurrentPage()
    {
        global $APPLICATION;

        $currentPage = $APPLICATION->GetCurPage(false);

        // Список страниц где показываем виджет
        $allowedPages = [
            '/',
            '/company/',
            '/workgroups/',
            '/crm/',
            '/tasks/',
            '/calendar/'
        ];

        foreach ($allowedPages as $allowedPage) {
            if ($currentPage === $allowedPage || strpos($currentPage, $allowedPage) === 0) {
                return true;
            }
        }

        return false;
    }
}