<?php

use Bitrix\Main\Loader;

// Автозагрузка классов
Loader::registerAutoLoadClasses('sales.progress', [
    'Sales\\Progress\\PlansTable' => 'lib/planstable.php',
    'Sales\\Progress\\SettingsTable' => 'lib/settingstable.php',
    'Sales\\Progress\\HistoryTable' => 'lib/historytable.php',
    'Sales\\Progress\\CrmHelper' => 'lib/crmhelper.php',
    'Sales\\Progress\\CrmEvents' => 'lib/crmevents.php',
    'Sales\\Progress\\AjaxController' => 'lib/ajaxcontroller.php',
    'Sales\\Progress\\ExcelExporter' => 'lib/excelexporter.php',
    'Sales\\Progress\\Events' => 'lib/events.php',
    'Sales\\Progress\\SalaryConfig' => 'lib/salaryconfig.php',
    'Sales\\Progress\\TelephonyAnalytics' => 'lib/telephonyanalytics.php',
]);