<?php
/**
 * Обработчик экспорта дашборда в Excel
 */

require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\ExcelExporter;

// Проверка авторизации
global $USER;
if (!$USER->IsAuthorized()) {
    die('Access denied');
}

// Загрузка модуля
if (!Loader::includeModule('sales.progress')) {
    die('Module sales.progress not found');
}

// Получение параметров
$month = $_GET['month'] ?? date('Y-m-01');
$format = $_GET['format'] ?? 'xlsx';

// Валидация месяца
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m-01');
} else {
    $month = $month . '-01';
}

// Валидация формата
if (!in_array($format, ['xlsx', 'csv'])) {
    $format = 'xlsx';
}

try {
    // Экспорт дашборда
    ExcelExporter::exportDashboardDetailed($month, $format);
} catch (Exception $e) {
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ошибка при экспорте: ' . $e->getMessage();
    exit();
}
