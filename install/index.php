<?php

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Application;
use Bitrix\Main\IO\Directory;
use Bitrix\Main\EventManager;

Loc::loadMessages(__FILE__);

class sales_progress extends CModule
{
    var $MODULE_ID = 'sales.progress';
    var $MODULE_VERSION;
    var $MODULE_VERSION_DATE;
    var $MODULE_NAME;
    var $MODULE_DESCRIPTION;

    function __construct()
    {
        $arModuleVersion = array();
        include(dirname(__FILE__) . "/version.php");

        $this->MODULE_VERSION = $arModuleVersion["VERSION"];
        $this->MODULE_VERSION_DATE = $arModuleVersion["VERSION_DATE"];
        $this->MODULE_NAME = "Прогресс продаж";
        $this->MODULE_DESCRIPTION = "Модуль для отображения прогресса продаж в меню профиля";
        $this->PARTNER_NAME = "Внутренняя разработка";
    }

    function InstallDB()
    {
        global $APPLICATION;

        $connection = Application::getConnection();

        try {
            // Создаем таблицу планов
            if (!$connection->isTableExists('b_sales_progress_plans')) {
                $connection->queryExecute("
                    CREATE TABLE `b_sales_progress_plans` (
                        `ID` int(11) NOT NULL AUTO_INCREMENT,
                        `USER_ID` int(11) NOT NULL,
                        `MONTH_STR` varchar(10) NOT NULL,
                        `PERSONAL_PLAN` decimal(18,2) DEFAULT 0.00,
                        `SHOW_WIDGET` char(1) DEFAULT 'Y',
                        `EXCLUDE_FROM_CALCULATIONS` char(1) DEFAULT 'N',
                        `SHOW_ADMIN_WIDGET` char(1) DEFAULT 'N',
                        `EMOJI` varchar(10) DEFAULT '',
                        PRIMARY KEY (`ID`),
                        KEY `IX_USER_MONTH` (`USER_ID`, `MONTH_STR`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
                ");
            } else {
                // Если таблица уже существует, обновляем её структуру
                try {
                    // Добавляем новое поле MONTH_STR и копируем данные
                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `MONTH_STR` varchar(10)");
                        $connection->queryExecute("UPDATE `b_sales_progress_plans` SET `MONTH_STR` = `MONTH` WHERE `MONTH` IS NOT NULL");
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` MODIFY COLUMN `MONTH_STR` varchar(10) NOT NULL");
                    } catch (\Exception $e) {}

                    // Пытаемся удалить старые поля
                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `MONTH`");
                    } catch (\Exception $e) {}

                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_CREATE`");
                    } catch (\Exception $e) {}

                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_UPDATE`");
                    } catch (\Exception $e) {}

                    // Добавляем новое поле для управления видимостью виджета
                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `SHOW_WIDGET` char(1) DEFAULT 'Y'");
                    } catch (\Exception $e) {}
                } catch (\Exception $e) {
                    // Если не получается изменить, пересоздаём таблицу
                    try {
                        $connection->queryExecute("DROP TABLE IF EXISTS `b_sales_progress_plans_backup`");
                        $connection->queryExecute("RENAME TABLE `b_sales_progress_plans` TO `b_sales_progress_plans_backup`");

                        $connection->queryExecute("
                            CREATE TABLE `b_sales_progress_plans` (
                                `ID` int(11) NOT NULL AUTO_INCREMENT,
                                `USER_ID` int(11) NOT NULL,
                                `MONTH_STR` varchar(10) NOT NULL,
                                `PERSONAL_PLAN` decimal(18,2) DEFAULT 0.00,
                                `SHOW_WIDGET` char(1) DEFAULT 'Y',
                                `EXCLUDE_FROM_CALCULATIONS` char(1) DEFAULT 'N',
                                `SHOW_ADMIN_WIDGET` char(1) DEFAULT 'N',
                                PRIMARY KEY (`ID`),
                                KEY `IX_USER_MONTH` (`USER_ID`, `MONTH_STR`)
                            ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
                        ");

                        // Копируем данные из старой таблицы (только корректные записи)
                        $connection->queryExecute("
                            INSERT INTO `b_sales_progress_plans` (USER_ID, MONTH_STR, PERSONAL_PLAN, SHOW_WIDGET)
                            SELECT USER_ID, MONTH, PERSONAL_PLAN, 'Y'
                            FROM `b_sales_progress_plans_backup`
                            WHERE MONTH IS NOT NULL AND MONTH != '' AND MONTH != '0000-00-00'
                        ");
                    } catch (\Exception $e2) {
                        // В крайнем случае просто игнорируем
                    }
                }
            }

            // Создаем таблицу настроек
            if (!$connection->isTableExists('b_sales_progress_settings')) {
                $connection->queryExecute("
                    CREATE TABLE `b_sales_progress_settings` (
                        `ID` int(11) NOT NULL AUTO_INCREMENT,
                        `NAME` varchar(255) NOT NULL,
                        `VALUE` text,
                        PRIMARY KEY (`ID`),
                        UNIQUE KEY `UX_NAME` (`NAME`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
                ");
            }

            // Создаем таблицу истории
            if (!$connection->isTableExists('b_sales_progress_history')) {
                $connection->queryExecute("
                    CREATE TABLE `b_sales_progress_history` (
                        `ID` int(11) NOT NULL AUTO_INCREMENT,
                        `USER_ID` int(11) NOT NULL,
                        `DATE_SNAPSHOT` date NOT NULL,
                        `MONTH_STR` varchar(10) NOT NULL,
                        `PLAN_AMOUNT` decimal(18,2) DEFAULT 0.00,
                        `FACT_AMOUNT` decimal(18,2) DEFAULT 0.00,
                        `PERCENT_COMPLETE` decimal(5,2) DEFAULT 0.00,
                        `DEALS_COUNT` int(11) DEFAULT 0,
                        `DATE_CREATE` timestamp DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (`ID`),
                        UNIQUE KEY `UX_USER_DATE` (`USER_ID`, `DATE_SNAPSHOT`),
                        KEY `IX_MONTH` (`MONTH_STR`),
                        KEY `IX_DATE` (`DATE_SNAPSHOT`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
                ");
            }

            return true;
        } catch (Exception $e) {
            $APPLICATION->ThrowException("Ошибка создания таблиц: " . $e->getMessage());
            return false;
        }
    }

    function UnInstallDB()
    {
        $connection = Application::getConnection();
        $connection->queryExecute("DROP TABLE IF EXISTS `b_sales_progress_plans`");
        $connection->queryExecute("DROP TABLE IF EXISTS `b_sales_progress_settings`");
        $connection->queryExecute("DROP TABLE IF EXISTS `b_sales_progress_history`");
        return true;
    }

    function InstallEvents()
    {
        $eventManager = EventManager::getInstance();

        // Регистрируем событие для подключения JS
        $eventManager->registerEventHandler(
            'main',
            'OnEndBufferContent',
            $this->MODULE_ID,
            'Sales\\Progress\\Events',
            'onEndBufferContent'
        );

        // События CRM отключены по умолчанию для производительности
        // Их можно включить в настройках модуля
        /*
        $eventManager->registerEventHandler(
            'crm',
            'OnAfterCrmDealAdd',
            $this->MODULE_ID,
            'Sales\\Progress\\CrmEvents',
            'onCrmDealAdd'
        );

        $eventManager->registerEventHandler(
            'crm',
            'OnAfterCrmDealUpdate',
            $this->MODULE_ID,
            'Sales\\Progress\\CrmEvents',
            'onCrmDealUpdate'
        );

        $eventManager->registerEventHandler(
            'crm',
            'OnAfterCrmDealDelete',
            $this->MODULE_ID,
            'Sales\\Progress\\CrmEvents',
            'onCrmDealDelete'
        );
        */

        return true;
    }

    function UnInstallEvents()
    {
        $eventManager = EventManager::getInstance();

        $eventManager->unRegisterEventHandler(
            'main',
            'OnEndBufferContent',
            $this->MODULE_ID
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'OnAfterCrmDealAdd',
            $this->MODULE_ID
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'OnAfterCrmDealUpdate',
            $this->MODULE_ID
        );

        $eventManager->unRegisterEventHandler(
            'crm',
            'OnAfterCrmDealDelete',
            $this->MODULE_ID
        );

        return true;
    }

    function InstallFiles()
    {
        // Копируем админские файлы
        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_plans_new.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_plans_new.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_settings.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_settings.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_dashboard.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_dashboard.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_advanced_reports.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_advanced_reports.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_exports.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_exports.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_salary_settings.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_salary_settings.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_leads_analytics.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_leads_analytics.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_calls_analytics.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_calls_analytics.php",
            true,
            true
        );

        CopyDirFiles(
            dirname(__FILE__) . "/admin/sales_progress_manager_report.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/admin/sales_progress_manager_report.php",
            true,
            true
        );

        // Копируем файл меню
        CopyDirFiles(
            dirname(__FILE__) . "/../admin/menu.php",
            $_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/admin/menu/sales_progress.php",
            true,
            true
        );

        return true;
    }

    function UnInstallFiles()
    {
        // Удаляем админские файлы
        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_plans_new.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_plans_new.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_settings.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_settings.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_dashboard.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_dashboard.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_advanced_reports.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_advanced_reports.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_exports.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_exports.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_salary_settings.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_salary_settings.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_leads_analytics.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_leads_analytics.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_calls_analytics.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_calls_analytics.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_manager_report.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/admin/sales_progress_manager_report.php');
        }

        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/menu/sales_progress.php')) {
            unlink($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/admin/menu/sales_progress.php');
        }

        return true;
    }

    function DoInstall()
    {
        global $APPLICATION;

        if ($this->InstallDB() && $this->InstallEvents() && $this->InstallFiles()) {
            ModuleManager::registerModule($this->MODULE_ID);
            $APPLICATION->IncludeAdminFile("Установка модуля " . $this->MODULE_NAME, dirname(__FILE__) . "/step.php");
        } else {
            $APPLICATION->IncludeAdminFile("Установка модуля " . $this->MODULE_NAME, dirname(__FILE__) . "/unstep.php");
        }
    }

    function DoUninstall()
    {
        global $APPLICATION;

        if ($this->UnInstallEvents() && $this->UnInstallFiles() && $this->UnInstallDB()) {
            ModuleManager::unRegisterModule($this->MODULE_ID);
            $APPLICATION->IncludeAdminFile("Удаление модуля " . $this->MODULE_NAME, dirname(__FILE__) . "/unstep.php");
        } else {
            $APPLICATION->IncludeAdminFile("Удаление модуля " . $this->MODULE_NAME, dirname(__FILE__) . "/step.php");
        }
    }
}