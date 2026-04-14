<?php

IncludeModuleLangFile(__FILE__);

$SALES_RIGHT = $APPLICATION->GetGroupRight("sales.progress");

if ($SALES_RIGHT != "D") {
    $aMenu = array(
        "parent_menu" => "global_menu_services",
        "section" => "sales_progress",
        "sort" => 1200,
        "text" => "📊 Прогресс продаж",
        "title" => "Управление планами продаж",
        "icon" => "sales_progress_menu_icon",
        "page_icon" => "sales_progress_page_icon",
        "items_id" => "menu_sales_progress",
        "items" => array(
            array(
                "text" => "📊 Сводный дашборд",
                "url" => "sales_progress_dashboard.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_dashboard.php"),
                "title" => "Интерактивная панель с ключевыми метриками"
            ),
            array(
                "text" => "📈 Расширенные отчеты",
                "url" => "sales_progress_advanced_reports.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_advanced_reports.php"),
                "title" => "Комбинированные отчеты и воронка продаж"
            ),
            array(
                "text" => "🎯 Аналитика лидов",
                "url" => "sales_progress_leads_analytics.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_leads_analytics.php"),
                "title" => "Детальная аналитика по лидам с динамикой и источниками"
            ),
            array(
                "text" => "📞 Аналитика звонков",
                "url" => "sales_progress_calls_analytics.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_calls_analytics.php"),
                "title" => "Статистика и аналитика телефонных звонков"
            ),
            array(
                "text" => "👤 Отчет по менеджеру",
                "url" => "sales_progress_manager_report.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_manager_report.php"),
                "title" => "Объединенный отчет по лидам и звонкам менеджера"
            ),
            array(
                "text" => "💼 Управление планами",
                "url" => "sales_progress_plans_new.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_plans_new.php"),
                "title" => "Управление планами продаж"
            ),
            array(
                "text" => "📤 Выгрузка отчетов",
                "url" => "sales_progress_exports.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_exports.php"),
                "title" => "Экспорт данных в Excel и CSV"
            ),
            array(
                "text" => "⚙️ Настройки модуля",
                "url" => "sales_progress_settings.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_settings.php"),
                "title" => "Основные настройки модуля"
            ),
            array(
                "text" => "💰 Настройки зарплаты",
                "url" => "sales_progress_salary_settings.php?lang=" . LANGUAGE_ID,
                "more_url" => array("sales_progress_salary_settings.php"),
                "title" => "Параметры расчета зарплаты и премий"
            ),
        )
    );

    return $aMenu;
}

return false;