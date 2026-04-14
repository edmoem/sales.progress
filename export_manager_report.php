<?php
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);

require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Sales\Progress\ExcelExporter;

global $USER;

try {
    // Проверка авторизации
    if (!$USER->IsAuthorized()) {
        throw new \Exception('Необходима авторизация');
    }

    // Загрузка модуля
    if (!Loader::includeModule('sales.progress')) {
        throw new \Exception('Модуль sales.progress не установлен');
    }

    // Получение параметров
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
    $startDate = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-1 month'));
    $endDate = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
    $format = isset($_GET['format']) ? $_GET['format'] : 'xlsx';

    // Проверка валидности дат
    if (!strtotime($startDate) || !strtotime($endDate)) {
        throw new \Exception('Некорректные даты');
    }

    if (!$userId || $userId <= 0) {
        throw new \Exception('Не указан менеджер');
    }

    // Валидация формата
    if (!in_array($format, ['xlsx', 'csv'])) {
        $format = 'xlsx';
    }

    // Экспорт отчета
    ExcelExporter::exportManagerReport($userId, $startDate, $endDate, $format);

} catch (\Exception $e) {
    echo '<h1>Ошибка экспорта</h1>';
    echo '<p>' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<h2>Трассировка:</h2>';
    echo '<pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>';
}
?>
