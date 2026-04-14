<?php
/**
 * Обработчик экспорта аналитики по звонкам в Excel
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
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-1 month'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$format = $_GET['format'] ?? 'xlsx';

// Валидация дат
if (!strtotime($startDate)) {
    $startDate = date('Y-m-d', strtotime('-1 month'));
}

if (!strtotime($endDate)) {
    $endDate = date('Y-m-d');
}

// Валидация формата
if (!in_array($format, ['xlsx', 'csv'])) {
    $format = 'xlsx';
}

try {
    // Включаем отображение ошибок для отладки
    ini_set('display_errors', 1);
    error_reporting(E_ALL);

    // Экспорт аналитики звонков
    ExcelExporter::exportCallsAnalytics($startDate, $endDate, $format);
} catch (Throwable $e) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "Ошибка экспорта:\n";
    echo $e->getMessage() . "\n\n";
    echo "Трассировка:\n";
    echo $e->getTraceAsString();
    exit;
}
