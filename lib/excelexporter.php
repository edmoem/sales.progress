<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;

class ExcelExporter
{
    public static function exportMonthlyReport($month = null, $format = 'xlsx')
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        // Получаем данные
        $managers = CrmHelper::getSalesManagers();
        $data = [];

        // Общий план компании
        $companyPlan = PlansTable::getUserPlan(0, $month);
        $companyCurrent = CrmHelper::getCompanyDealsSum();
        $companyPercent = $companyPlan > 0 ? round(($companyCurrent / $companyPlan) * 100, 1) : 0;

        $data[] = [
            'Пользователь' => 'ОБЩИЙ ПЛАН КОМПАНИИ',
            'План (руб)' => $companyPlan,
            'Факт (руб)' => $companyCurrent,
            'Выполнение (%)' => $companyPercent,
            'Статус' => self::getStatusText($companyPercent)
        ];

        // Планы менеджеров
        foreach ($managers as $manager) {
            $plan = PlansTable::getUserPlan($manager['ID'], $month);
            $current = CrmHelper::getUserDealsSum($manager['ID']);
            $percent = $plan > 0 ? round(($current / $plan) * 100, 1) : 0;

            $data[] = [
                'Пользователь' => $manager['NAME'],
                'План (руб)' => $plan,
                'Факт (руб)' => $current,
                'Выполнение (%)' => $percent,
                'Статус' => self::getStatusText($percent)
            ];
        }

        // Генерируем файл
        $filename = 'sales_report_' . date('Y_m', strtotime($month)) . '.' . $format;

        if ($format === 'xlsx') {
            return self::generateXLSX($data, $filename, $month);
        } else {
            return self::generateCSV($data, $filename, $month);
        }
    }

    public static function exportHistoryReport($startDate, $endDate, $userId = null, $format = 'xlsx')
    {
        // Конвертируем строки в объекты DateTime правильно
        try {
            if (is_string($startDate)) {
                $startDateObj = DateHelper::createFromString($startDate);
            } else {
                $startDateObj = $startDate;
            }

            if (is_string($endDate)) {
                $endDateObj = DateHelper::createFromString($endDate);
            } else {
                $endDateObj = $endDate;
            }
        } catch (\Exception $e) {
            // Fallback к текущему месяцу
            $startDateObj = DateHelper::getCurrentMonthStart();
            $endDateObj = DateHelper::getCurrentMonthEnd();
        }

        $filter = [
            '>=DATE_SNAPSHOT' => $startDateObj,
            '<=DATE_SNAPSHOT' => $endDateObj
        ];

        if ($userId !== null && $userId !== '') {
            $filter['USER_ID'] = intval($userId);
        }

        $history = HistoryTable::getList([
            'filter' => $filter,
            'order' => ['DATE_SNAPSHOT' => 'ASC', 'USER_ID' => 'ASC'],
            'select' => ['*']
        ])->fetchAll();

        $data = [];
        foreach ($history as $record) {
            $userName = $record['USER_ID'] == 0 ? 'ОБЩИЙ ПЛАН КОМПАНИИ' :
                       self::getUserName($record['USER_ID']);

            $data[] = [
                'Дата' => $record['DATE_SNAPSHOT'],
                'Пользователь' => $userName,
                'Месяц' => $record['MONTH_STR'],
                'План (руб)' => $record['PLAN_AMOUNT'],
                'Факт (руб)' => $record['FACT_AMOUNT'],
                'Выполнение (%)' => $record['PERCENT_COMPLETE'],
                'Количество сделок' => $record['DEALS_COUNT'],
                'Статус' => self::getStatusText($record['PERCENT_COMPLETE'])
            ];
        }

        $filename = 'sales_history_' . date('Y_m_d') . '.' . $format;

        if ($format === 'xlsx') {
            return self::generateXLSX($data, $filename, "История с $startDate по $endDate");
        } else {
            return self::generateCSV($data, $filename, "История с $startDate по $endDate");
        }
    }

    // Новый метод для выгрузки сделок напрямую из CRM за любой период
    public static function exportDealsReport($startDate, $endDate, $userId = null, $format = 'xlsx')
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Конвертируем строки в объекты DateTime правильно
        try {
            if (is_string($startDate)) {
                $startDateObj = DateHelper::createFromString($startDate);
                $startDateObj->setTime(0, 0, 0);
            } else {
                $startDateObj = $startDate;
            }

            if (is_string($endDate)) {
                $endDateObj = DateHelper::createFromString($endDate);
                $endDateObj->setTime(23, 59, 59);
            } else {
                $endDateObj = $endDate;
            }
        } catch (\Exception $e) {
            // Fallback к текущему месяцу
            $startDateObj = DateHelper::getCurrentMonthStart();
            $endDateObj = DateHelper::getCurrentMonthEnd();
        }

        $filter = [
            '>=CLOSEDATE' => $startDateObj,
            '<=CLOSEDATE' => $endDateObj,
            'STAGE_SEMANTIC_ID' => 'S' // Только успешные сделки
        ];

        if ($userId !== null && $userId !== '' && $userId > 0) {
            $filter['ASSIGNED_BY_ID'] = intval($userId);
        }

        $deals = \Bitrix\Crm\DealTable::getList([
            'filter' => $filter,
            'select' => [
                'ID',
                'TITLE',
                'UF_CRM_1757843066715',
                'CURRENCY_ID',
                'CLOSEDATE',
                'ASSIGNED_BY_ID',
                'STAGE_ID',
                'COMPANY_ID',
                'CONTACT_ID'
            ],
            'order' => ['CLOSEDATE' => 'ASC']
        ])->fetchAll();

        // Группируем сделки по менеджерам и месяцам
        $groupedData = [];
        $totals = ['deals_count' => 0, 'sum' => 0];

        foreach ($deals as $deal) {
            $managerId = $deal['ASSIGNED_BY_ID'];
            $monthKey = $deal['CLOSEDATE']->format('Y-m');

            if (!isset($groupedData[$managerId])) {
                $groupedData[$managerId] = [];
            }
            if (!isset($groupedData[$managerId][$monthKey])) {
                $groupedData[$managerId][$monthKey] = [
                    'deals' => [],
                    'sum' => 0,
                    'count' => 0
                ];
            }

            $groupedData[$managerId][$monthKey]['deals'][] = $deal;
            $groupedData[$managerId][$monthKey]['sum'] += floatval($deal['UF_CRM_1757843066715']);
            $groupedData[$managerId][$monthKey]['count']++;

            $totals['deals_count']++;
            $totals['sum'] += floatval($deal['UF_CRM_1757843066715']);
        }

        // Формируем данные для экспорта
        $data = [];

        // Сводка по менеджерам
        foreach ($groupedData as $managerId => $months) {
            $managerName = self::getUserName($managerId);
            foreach ($months as $monthKey => $monthData) {
                $data[] = [
                    'Менеджер' => $managerName,
                    'Месяц' => $monthKey,
                    'Количество сделок' => $monthData['count'],
                    'Сумма (руб)' => $monthData['sum'],
                    'План (руб)' => PlansTable::getUserPlan($managerId, $monthKey . '-01'),
                    'Выполнение (%)' => PlansTable::getUserPlan($managerId, $monthKey . '-01') > 0
                        ? round(($monthData['sum'] / PlansTable::getUserPlan($managerId, $monthKey . '-01')) * 100, 1)
                        : 0
                ];
            }
        }

        // Добавляем итоги
        $data[] = [
            'Менеджер' => 'ИТОГО',
            'Месяц' => "$startDate - $endDate",
            'Количество сделок' => $totals['deals_count'],
            'Сумма (руб)' => $totals['sum'],
            'План (руб)' => '-',
            'Выполнение (%)' => '-'
        ];

        $filename = 'deals_report_' . date('Y_m_d') . '.' . $format;

        if ($format === 'xlsx') {
            return self::generateXLSX($data, $filename, "Сделки с $startDate по $endDate");
        } else {
            return self::generateCSV($data, $filename, "Сделки с $startDate по $endDate");
        }
    }

    // Метод для выгрузки детального отчета по сделкам
    public static function exportDetailedDealsReport($startDate, $endDate, $userId = null, $format = 'xlsx')
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Конвертируем строки в объекты DateTime
        $startDateObj = new \Bitrix\Main\Type\DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        $endDateObj = new \Bitrix\Main\Type\DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');

        $filter = [
            '>=CLOSEDATE' => $startDateObj,
            '<=CLOSEDATE' => $endDateObj,
            'STAGE_SEMANTIC_ID' => 'S' // Только успешные сделки
        ];

        if ($userId !== null && $userId !== '' && $userId > 0) {
            $filter['ASSIGNED_BY_ID'] = intval($userId);
        }

        $deals = \Bitrix\Crm\DealTable::getList([
            'filter' => $filter,
            'select' => [
                'ID',
                'TITLE',
                'UF_CRM_1757843066715',
                'CURRENCY_ID',
                'CLOSEDATE',
                'DATE_CREATE',
                'ASSIGNED_BY_ID',
                'STAGE_ID',
                'COMPANY_ID',
                'CONTACT_ID',
                'SOURCE_ID',
                'TYPE_ID'
            ],
            'order' => ['CLOSEDATE' => 'ASC']
        ])->fetchAll();

        $data = [];
        foreach ($deals as $deal) {
            $data[] = [
                'ID сделки' => $deal['ID'],
                'Название' => $deal['TITLE'],
                'Валовая прибыль' => floatval($deal['UF_CRM_1757843066715']),
                'Валюта' => $deal['CURRENCY_ID'],
                'Дата закрытия' => $deal['CLOSEDATE']->format('d.m.Y'),
                'Дата создания' => $deal['DATE_CREATE']->format('d.m.Y'),
                'Менеджер' => self::getUserName($deal['ASSIGNED_BY_ID']),
                'Стадия' => $deal['STAGE_ID'],
                'Компания ID' => $deal['COMPANY_ID'],
                'Контакт ID' => $deal['CONTACT_ID'],
                'Источник' => $deal['SOURCE_ID'],
                'Тип' => $deal['TYPE_ID']
            ];
        }

        $filename = 'deals_detailed_' . date('Y_m_d') . '.' . $format;

        if ($format === 'xlsx') {
            return self::generateXLSX($data, $filename, "Детальный отчет по сделкам с $startDate по $endDate");
        } else {
            return self::generateCSV($data, $filename, "Детальный отчет по сделкам с $startDate по $endDate");
        }
    }

    private static function generateXLSX($data, $filename, $title)
    {
        return self::generateRealXLSX($data, $filename, $title);
    }

    private static function generateRealXLSX($data, $filename, $title)
    {
        $xlsx = new SimpleXLSX();

        // Формируем данные для листа
        $sheetData = [];

        // Заголовок
        $sheetData[] = ['Отчет по продажам: ' . $title];
        $sheetData[] = ['Дата создания: ' . date('d.m.Y H:i')];
        $sheetData[] = []; // Пустая строка

        // Заголовки колонок
        if (!empty($data)) {
            $sheetData[] = array_keys($data[0]);

            // Данные
            foreach ($data as $dataRow) {
                $sheetData[] = array_values($dataRow);
            }
        }

        $xlsx->addSheet(mb_substr($title, 0, 31), $sheetData);
        $xlsx->output($filename);
    }

    private static function generateCSV($data, $filename, $title)
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $output = fopen('php://output', 'w');

        // BOM для UTF-8
        fwrite($output, "\xEF\xBB\xBF");

        // Заголовок отчета
        fputcsv($output, ["Отчет по продажам: " . $title]);
        fputcsv($output, ["Дата создания: " . date('d.m.Y H:i')]);
        fputcsv($output, [""]); // Пустая строка

        // Заголовки колонок
        if (!empty($data)) {
            fputcsv($output, array_keys($data[0]));

            // Данные
            foreach ($data as $row) {
                fputcsv($output, $row);
            }
        }

        fclose($output);
        exit();
    }

    private static function getStatusText($percent)
    {
        if ($percent >= 100) return 'Отлично';
        if ($percent >= 75) return 'Хорошо';
        if ($percent >= 50) return 'Средне';
        return 'Низко';
    }

    private static function getUserName($userId)
    {
        static $cache = [];

        if (!isset($cache[$userId])) {
            if (Loader::includeModule('main')) {
                $user = \CUser::GetByID($userId)->Fetch();
                $cache[$userId] = $user ? trim($user['NAME'] . ' ' . $user['LAST_NAME']) : "Пользователь #$userId";
            } else {
                $cache[$userId] = "Пользователь #$userId";
            }
        }

        return $cache[$userId];
    }

    public static function exportAllData($format = 'xlsx')
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Получаем все сделки за последние 12 месяцев
        $startDate = date('Y-m-01', strtotime('-12 months'));
        $endDate = date('Y-m-t');

        // Создаем объекты DateTime правильно
        try {
            $startDateObj = DateHelper::createFromString($startDate);
            $startDateObj->setTime(0, 0, 0);

            $endDateObj = DateHelper::createFromString($endDate);
            $endDateObj->setTime(23, 59, 59);
        } catch (\Exception $e) {
            $startDateObj = DateHelper::getCurrentMonthStart();
            $endDateObj = DateHelper::getCurrentMonthEnd();
        }

        $filter = [
            '>=CLOSEDATE' => $startDateObj,
            '<=CLOSEDATE' => $endDateObj,
            'STAGE_SEMANTIC_ID' => 'S' // Только успешные сделки
        ];

        $deals = \Bitrix\Crm\DealTable::getList([
            'filter' => $filter,
            'select' => [
                'ID',
                'TITLE',
                'OPPORTUNITY',
                'UF_CRM_1703228002276', // Оплачено
                'CURRENCY_ID',
                'CLOSEDATE',
                'DATE_CREATE',
                'ASSIGNED_BY_ID',
                'STAGE_ID',
                'COMPANY_ID',
                'CONTACT_ID',
                'SOURCE_ID',
                'TYPE_ID'
            ],
            'order' => ['CLOSEDATE' => 'ASC']
        ])->fetchAll();

        $data = [];
        foreach ($deals as $deal) {
            $paidAmount = isset($deal['UF_CRM_1703228002276']) ? floatval($deal['UF_CRM_1703228002276']) : 0;

            $data[] = [
                'ID сделки' => $deal['ID'],
                'Название' => $deal['TITLE'],
                'Сумма сделки' => floatval($deal['OPPORTUNITY']),
                'Оплачено' => $paidAmount,
                'Валюта' => $deal['CURRENCY_ID'],
                'Дата закрытия' => $deal['CLOSEDATE']->format('d.m.Y'),
                'Дата создания' => $deal['DATE_CREATE']->format('d.m.Y'),
                'Менеджер' => self::getUserName($deal['ASSIGNED_BY_ID']),
                'Стадия' => $deal['STAGE_ID'],
                'Компания ID' => $deal['COMPANY_ID'],
                'Контакт ID' => $deal['CONTACT_ID'],
                'Источник' => $deal['SOURCE_ID'],
                'Тип' => $deal['TYPE_ID']
            ];
        }

        $filename = 'sales_full_export_' . date('Y_m_d') . '.' . $format;

        if ($format === 'xlsx') {
            return self::generateXLSX($data, $filename, "Полная выгрузка данных за 12 месяцев");
        } else {
            return self::generateCSV($data, $filename, "Полная выгрузка данных за 12 месяцев");
        }
    }

    /**
     * Экспорт детального дашборда с таблицами, как на скриншоте
     */
    public static function exportDashboardDetailed($month = null, $format = 'xlsx')
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Получаем данные дашборда
        $startDate = DateHelper::getMonthStart($month);
        $endDate = DateHelper::getMonthEnd($month);
        $dashboardData = ReportsManager::getDashboardData($startDate, $endDate);

        if ($format === 'xlsx') {
            return self::generateDashboardXLSX($dashboardData, $month);
        } else {
            return self::generateDashboardCSV($dashboardData, $month);
        }
    }

    /**
     * Генерация детального дашборда в XLSX с несколькими листами
     */
    private static function generateDashboardXLSX($dashboardData, $month)
    {
        $xlsx = new SimpleXLSX();

        // Лист 1: Динамика лидов (данные для графиков)
        $trendsCharts = self::prepareTrendsChartsData($dashboardData);
        $xlsx->addSheet('Динамика лидов', $trendsCharts);

        // Лист 2: Менеджеры
        $managersData = self::prepareManagersData($dashboardData);
        $xlsx->addSheet('Менеджеры', $managersData);

        // Лист 3: Рейтинг отказов
        $trendsData = self::prepareTrendsData($dashboardData);
        $xlsx->addSheet('Рейтинг отказов', $trendsData);

        // Лист 4: Источники лидов
        $summaryData = self::prepareSummaryData($dashboardData);
        $xlsx->addSheet('Источники лидов', $summaryData);

        // Лист 5: Детализация лидов
        $dealsData = self::prepareDealsDetailData($dashboardData, $month);
        $xlsx->addSheet('Детализация лидов', $dealsData);

        // Отправка файла
        $filename = 'dashboard_detailed_' . date('Y_m', strtotime($month)) . '.xlsx';
        $xlsx->output($filename);
    }

    /**
     * Подготовка данных для листа сводки
     */
    private static function prepareSummaryData($data)
    {
        $sheetData = [];

        $sheetData[] = ['СВОДНЫЙ ДАШБОРД ПРОДАЖ'];
        $sheetData[] = ['Дата создания: ' . date('d.m.Y H:i')];
        $sheetData[] = ['Период: ' . ($data['period']['start'] ?? '') . ' - ' . ($data['period']['end'] ?? '')];
        $sheetData[] = [];

        $sheetData[] = ['ОБЩИЕ ПОКАЗАТЕЛИ КОМПАНИИ'];
        $sheetData[] = [];

        $summary = $data['summary'] ?? [];
        $sheetData[] = ['Показатель', 'Значение'];
        $sheetData[] = ['План компании', number_format($summary['plan'] ?? 0, 0, ',', ' ') . ' ₽'];
        $sheetData[] = ['Валовая прибыль (факт)', number_format($summary['fact'] ?? 0, 0, ',', ' ') . ' ₽'];
        $sheetData[] = ['Выполнение плана', ($summary['percent'] ?? 0) . ' %'];
        $sheetData[] = ['Дневная цель', number_format($summary['daily_target'] ?? 0, 0, ',', ' ') . ' ₽'];
        $sheetData[] = ['Осталось дней в месяце', $summary['remaining_days'] ?? 0];

        if (!empty($data['analytics'])) {
            $sheetData[] = [];
            $sheetData[] = ['АНАЛИТИКА'];
            $sheetData[] = [];
            $sheetData[] = ['Показатель', 'Значение'];
            $sheetData[] = ['Средний размер сделки', number_format($data['analytics']['avg_deal_size'] ?? 0, 0, ',', ' ') . ' ₽'];
            $sheetData[] = ['Конверсия', ($data['analytics']['conversion_rate'] ?? 0) . ' %'];
        }

        return $sheetData;
    }

    /**
     * Подготовка данных для листа с менеджерами
     */
    private static function prepareManagersData($data)
    {
        $sheetData = [];

        $sheetData[] = ['КТО КАК РАБОТАЕТ В ЦЕЛОМ?'];
        $sheetData[] = [];
        $sheetData[] = ['№', 'Менеджер', 'План (руб)', 'Факт (руб)', 'Выполнение (%)', 'Дневная цель (руб)', 'Статус'];

        $managers = $data['managers'] ?? [];
        $index = 1;
        foreach ($managers as $manager) {
            $sheetData[] = [
                $index++,
                $manager['name'],
                $manager['plan'],
                $manager['fact'],
                $manager['percent'],
                $manager['daily_target'] ?? 0,
                self::getStatusText($manager['percent'])
            ];
        }

        return $sheetData;
    }

    /**
     * Подготовка данных для листа с динамикой
     */
    private static function prepareTrendsData($data)
    {
        $sheetData = [];

        $sheetData[] = ['КАК ДЕЛА С ЛИДОГЕНЕРАЦИЕЙ В СРАВНЕНИИ С ПРОШЛЫМ ГОДОМ?'];
        $sheetData[] = [];
        $sheetData[] = ['Месяц', 'План (руб)', 'Факт (руб)', 'Выполнение (%)'];

        $trends = $data['trends'] ?? [];
        foreach ($trends as $trend) {
            $sheetData[] = [
                $trend['month_name'] . ' ' . substr($trend['month'], 0, 4),
                $trend['plan'],
                $trend['fact'],
                $trend['percent']
            ];
        }

        return $sheetData;
    }

    /**
     * Подготовка данных для листа с графиками
     */
    private static function prepareTrendsChartsData($data)
    {
        $trends = $data['trends'] ?? [];
        $sheetData = [];

        // Заголовок листа
        $sheetData[] = ['📊 ДАННЫЕ ДЛЯ ГРАФИКОВ ПРОДАЖ'];
        $sheetData[] = ['Выделите нужную таблицу → Вставка → Диаграмма → График с маркерами'];
        $sheetData[] = [];

        // График 1: Динамика лидогенерации (План vs Факт)
        $sheetData[] = ['ГРАФИК 1: Как дела с лидогенерацией в сравнении с прошлым годом?'];
        $sheetData[] = [];
        $sheetData[] = ['Месяц', 'Факт (руб)', 'План (руб)'];

        foreach ($trends as $trend) {
            $sheetData[] = [
                $trend['month_name'] . ' ' . substr($trend['month'], 0, 4),
                $trend['fact'],
                $trend['plan']
            ];
        }

        $sheetData[] = [];
        $sheetData[] = [];
        $sheetData[] = [];

        // График 2: Успех закрываемости (Процент выполнения)
        $sheetData[] = ['ГРАФИК 2: На сколько хорошо закрываем по сравнению с прошлым годом?'];
        $sheetData[] = [];
        $sheetData[] = ['Месяц', 'Выполнение (%)'];

        foreach ($trends as $trend) {
            $sheetData[] = [
                $trend['month_name'] . ' ' . substr($trend['month'], 0, 4),
                $trend['percent']
            ];
        }

        return $sheetData;
    }

    /**
     * Подготовка данных для листа с детализацией сделок
     */
    private static function prepareDealsDetailData($data, $month)
    {
        $sheetData = [];

        $sheetData[] = ['ДЕТАЛИЗАЦИЯ ПО СДЕЛКАМ'];
        $sheetData[] = [];
        $sheetData[] = ['ID', 'Сотрудник', 'Дата создания', 'Дата закрытия', 'Статус', 'Ссылка на лид', 'UTM Source', 'UTM Campaign'];

        // Получаем все сделки за месяц
        if (Loader::includeModule('crm')) {
            $startDate = DateHelper::getMonthStart($month);
            $endDate = DateHelper::getMonthEnd($month);

            $filter = [
                '>=DATE_CREATE' => $startDate,
                '<=DATE_CREATE' => $endDate
            ];

            $deals = \Bitrix\Crm\DealTable::getList([
                'filter' => $filter,
                'select' => [
                    'ID',
                    'TITLE',
                    'DATE_CREATE',
                    'CLOSEDATE',
                    'ASSIGNED_BY_ID',
                    'STAGE_ID',
                    'STAGE_SEMANTIC_ID',
                    'UTM_SOURCE',
                    'UTM_CAMPAIGN'
                ],
                'order' => ['DATE_CREATE' => 'DESC']
            ])->fetchAll();

            foreach ($deals as $deal) {
                $sheetData[] = [
                    $deal['ID'],
                    self::getUserName($deal['ASSIGNED_BY_ID']),
                    $deal['DATE_CREATE'] ? $deal['DATE_CREATE']->format('d.m.Y') : 'N/A',
                    $deal['CLOSEDATE'] ? $deal['CLOSEDATE']->format('d.m.Y') : 'N/A',
                    self::getStageTitle($deal['STAGE_ID']),
                    'https://yourdomain.bitrix24.ru/crm/deal/details/' . $deal['ID'] . '/',
                    $deal['UTM_SOURCE'] ?? 'N/A',
                    $deal['UTM_CAMPAIGN'] ?? 'N/A'
                ];
            }
        }

        return $sheetData;
    }

    /**
     * Генерация детального дашборда в CSV
     */
    private static function generateDashboardCSV($dashboardData, $month)
    {
        $filename = 'dashboard_detailed_' . date('Y_m', strtotime($month)) . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF"); // BOM для UTF-8

        // Сводка
        fputcsv($output, ['СВОДНЫЙ ДАШБОРД ПРОДАЖ']);
        fputcsv($output, ['Дата создания: ' . date('d.m.Y H:i')]);
        fputcsv($output, ['Период: ' . ($dashboardData['period']['start'] ?? '') . ' - ' . ($dashboardData['period']['end'] ?? '')]);
        fputcsv($output, []);

        // Общие показатели
        $summary = $dashboardData['summary'] ?? [];
        fputcsv($output, ['ОБЩИЕ ПОКАЗАТЕЛИ КОМПАНИИ']);
        fputcsv($output, ['План компании', number_format($summary['plan'] ?? 0, 0, ',', ' ') . ' ₽']);
        fputcsv($output, ['Валовая прибыль (факт)', number_format($summary['fact'] ?? 0, 0, ',', ' ') . ' ₽']);
        fputcsv($output, ['Выполнение плана', ($summary['percent'] ?? 0) . ' %']);
        fputcsv($output, ['Дневная цель', number_format($summary['daily_target'] ?? 0, 0, ',', ' ') . ' ₽']);
        fputcsv($output, []);

        // Менеджеры
        fputcsv($output, ['КТО КАК РАБОТАЕТ В ЦЕЛОМ?']);
        fputcsv($output, ['№', 'Менеджер', 'План (руб)', 'Факт (руб)', 'Выполнение (%)', 'Статус']);

        $managers = $dashboardData['managers'] ?? [];
        $index = 1;
        foreach ($managers as $manager) {
            fputcsv($output, [
                $index++,
                $manager['name'],
                $manager['plan'],
                $manager['fact'],
                $manager['percent'],
                self::getStatusText($manager['percent'])
            ]);
        }
        fputcsv($output, []);

        // Динамика
        fputcsv($output, ['ДИНАМИКА ЗА ПОСЛЕДНИЕ МЕСЯЦЫ']);
        fputcsv($output, ['Месяц', 'План (руб)', 'Факт (руб)', 'Выполнение (%)']);

        $trends = $dashboardData['trends'] ?? [];
        foreach ($trends as $trend) {
            fputcsv($output, [
                $trend['month_name'] . ' ' . substr($trend['month'], 0, 4),
                $trend['plan'],
                $trend['fact'],
                $trend['percent']
            ]);
        }

        fclose($output);
        exit();
    }

    /**
     * Получить название стадии сделки
     */
    private static function getStageTitle($stageId)
    {
        $stageNames = [
            'NEW' => 'Новая',
            'PREPARATION' => 'Подготовка',
            'PROPOSAL' => 'Коммерческое предложение',
            'NEGOTIATION' => 'Переговоры',
            'THINKING' => 'Принимает решение',
            'WON' => 'Успешно реализовано',
            'LOSE' => 'Закрыто и не реализовано',
            'APOLOGY' => 'Отказ'
        ];

        return $stageNames[$stageId] ?? $stageId;
    }

    /**
     * Экспорт полной аналитики по лидам (как на скриншоте)
     * ТОЛЬКО XLSX ФОРМАТ!
     */
    public static function exportLeadsAnalytics($startDate, $endDate, $format = 'xlsx', $includeTelephony = false)
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Получаем данные аналитики с телефонией если запрошено
        $analytics = LeadsAnalytics::getDashboardAnalytics($startDate, $endDate, $includeTelephony);

        // Используем SimpleXLSX (стабильная HTML версия)
        return self::generateSimpleXLSX($analytics, $startDate, $endDate, $includeTelephony);
    }

    /**
     * Генерация XLSX через простой генератор (без PhpSpreadsheet)
     */
    private static function generateSimpleXLSX($analytics, $startDate, $endDate, $includeTelephony = false)
    {
        // Возвращаемся к SimpleXLSX - он работает стабильно
        $xlsx = new SimpleXLSX();

        // Лист 1: Динамика лидов С ГРАФИКАМИ
        $sheet1Data = [];
        $sheet1Charts = [];

        // Таблица 1: Данные по лидам
        $sheet1Data[] = ['📊 ДИНАМИКА ЛИДОВ'];
        $sheet1Data[] = [];
        $sheet1Data[] = ['Месяц', 'Количество лидов'];

        $chartLabels = [];
        $chartLeadsValues = [];

        foreach ($analytics['trends'] as $trend) {
            $sheet1Data[] = [$trend['month'], $trend['leads_count']];
            $chartLabels[] = $trend['month'];
            $chartLeadsValues[] = $trend['leads_count'];
        }

        $sheet1Data[] = [];
        $sheet1Data[] = [];

        // Таблица 2: Данные по конверсии (из менеджеров)
        $sheet1Data[] = ['📈 УСПЕХ ЗАКРЫВАЕМОСТИ'];
        $sheet1Data[] = [];
        $sheet1Data[] = ['Месяц', '% Конверсии'];

        $chartConversionValues = [];
        // Берем среднюю конверсию по всем менеджерам за период
        $totalConversion = 0;
        $managersCount = count($analytics['managers']);
        if ($managersCount > 0) {
            foreach ($analytics['managers'] as $manager) {
                $totalConversion += floatval($manager['conversion']);
            }
            $avgConversion = round($totalConversion / $managersCount, 1);
        } else {
            $avgConversion = 0;
        }

        // Для каждого месяца используем среднюю конверсию (упрощенно)
        foreach ($chartLabels as $month) {
            $sheet1Data[] = [$month, $avgConversion];
            $chartConversionValues[] = $avgConversion;
        }

        // График 1: Динамика лидогенерации
        $sheet1Charts[] = [
            'title' => 'Как дела с лидогенерацией в сравнении с прошлым годом?',
            'type' => 'График с маркерами',
            'labels' => $chartLabels,
            'values' => $chartLeadsValues
        ];

        // График 2: Успех закрываемости
        $sheet1Charts[] = [
            'title' => 'На сколько хорошо закрываем по сравнению с прошлым годом?',
            'type' => 'График с маркерами',
            'labels' => $chartLabels,
            'values' => $chartConversionValues
        ];

        $xlsx->addSheet('Динамика лидов', $sheet1Data, $sheet1Charts);

        // Лист 2: Менеджеры
        $sheet2Data = [
            ['Сотрудник', 'Назначено лидов', 'Лиды в работе', 'Успешные лиды', '% Конверсии', 'Провальные лиды']
        ];
        foreach ($analytics['managers'] as $manager) {
            $sheet2Data[] = [
                $manager['user_name'],
                $manager['assigned_leads'],
                $manager['in_progress'],
                $manager['successful'],
                $manager['conversion'],
                $manager['failed']
            ];
        }
        $xlsx->addSheet('Менеджеры', $sheet2Data);

        // Лист 3: Рейтинг отказов
        $sheet3Data = [
            ['Отказная стадия', 'Лиды']
        ];
        foreach ($analytics['failed_stages'] as $stage) {
            $sheet3Data[] = [$stage['stage_name'], $stage['leads_count']];
        }
        $xlsx->addSheet('Рейтинг отказов', $sheet3Data);

        // Лист 4: Источники лидов
        $sheet4Data = [
            ['Источник лида', 'Лиды']
        ];
        foreach ($analytics['sources'] as $source) {
            $sheet4Data[] = [$source['source_name'], $source['leads_count']];
        }
        $xlsx->addSheet('Источники лидов', $sheet4Data);

        // Лист 5: Детализация лидов
        if ($includeTelephony && !empty($analytics['details'][0]['incoming_call_datetime'])) {
            // С телефонией
            $sheet5Data = [
                ['ID', 'Сотрудник', 'Дата создания', 'Дата закрытия', 'Статус',
                 'Входящий звонок', 'Длит. входящего (сек)', 'Мин до входящего',
                 'Исходящий звонок', 'Длит. исходящего (сек)', 'Мин до исходящего',
                 'UTM Source', 'UTM Campaign']
            ];
            foreach ($analytics['details'] as $lead) {
                $sheet5Data[] = [
                    $lead['id'],
                    $lead['assigned_by_name'],
                    $lead['date_create'],
                    $lead['date_closed'],
                    $lead['status_name'],
                    $lead['incoming_call_datetime'] ?? 'Нет',
                    $lead['incoming_call_duration'] ?? 0,
                    $lead['minutes_to_first_incoming_call'] ?? '-',
                    $lead['outgoing_call_datetime'] ?? 'Нет',
                    $lead['outgoing_call_duration'] ?? 0,
                    $lead['minutes_to_first_outgoing_call'] ?? '-',
                    $lead['utm_source'],
                    $lead['utm_campaign']
                ];
            }
        } else {
            // Без телефонии
            $sheet5Data = [
                ['ID', 'Сотрудник', 'Дата создания', 'Дата закрытия', 'Статус', 'UTM Source', 'UTM Campaign']
            ];
            foreach ($analytics['details'] as $lead) {
                $sheet5Data[] = [
                    $lead['id'],
                    $lead['assigned_by_name'],
                    $lead['date_create'],
                    $lead['date_closed'],
                    $lead['status_name'],
                    $lead['utm_source'],
                    $lead['utm_campaign']
                ];
            }
        }
        $xlsx->addSheet('Детализация лидов', $sheet5Data);

        // Формируем имя файла
        $filename = 'leads_analytics_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.xlsx';

        // Отдаем файл
        $xlsx->output($filename);
    }

    /**
     * Экспорт аналитики по счетам (crm_dynamic_items_31)
     */
    public static function exportInvoicesAnalytics($startDate, $endDate, $format = 'xlsx')
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Получаем данные счетов напрямую из базы
        $connection = \Bitrix\Main\Application::getConnection();

        // Пробуем найти правильную таблицу
        $tableId = null;
        foreach ([31, 176, 133, 134, 135] as $id) {
            $checkQuery = "SHOW TABLES LIKE 'b_crm_dynamic_items_{$id}'";
            $checkResult = $connection->query($checkQuery);
            if ($checkResult->fetch()) {
                $tableId = $id;
                break;
            }
        }

        if (!$tableId) {
            throw new \Exception('Таблица счетов не найдена. Проверьте настройки смарт-процессов.');
        }

        // Получаем данные счетов с JOIN к компаниям, пользователям и статусам
        $query = "SELECT
            i.ASSIGNED_BY_ID,
            i.STAGE_ID,
            i.CREATED_TIME,
            i.COMPANY_ID,
            i.OPPORTUNITY,
            COALESCE(c.TITLE, 'Не указано') as COMPANY_NAME,
            CONCAT(COALESCE(u.NAME, ''), ' ', COALESCE(u.LAST_NAME, '')) as MANAGER_NAME,
            COALESCE(s.NAME, i.STAGE_ID) as STAGE_NAME
        FROM b_crm_dynamic_items_{$tableId} i
        LEFT JOIN b_crm_company c ON c.ID = i.COMPANY_ID
        LEFT JOIN b_user u ON u.ID = i.ASSIGNED_BY_ID
        LEFT JOIN b_crm_status s ON s.STATUS_ID = i.STAGE_ID AND s.ENTITY_ID = 'SMART_INVOICE_STAGE_1'
        WHERE i.CREATED_TIME >= '{$startDate} 00:00:00'
        AND i.CREATED_TIME < '{$endDate} 23:59:59'
        ORDER BY i.CREATED_TIME DESC";

        $result = $connection->query($query);
        $invoicesData = $result->fetchAll();

        // Собираем статистику
        $byManager = [];
        $byCompany = [];
        $byStage = [];
        $byDay = [];
        $byManagerStage = []; // Pivot: менеджер -> стадия -> [count, sum]
        $allManagers = [];
        $allStages = [];
        $totalCount = count($invoicesData);
        $totalSum = 0;

        foreach ($invoicesData as $invoice) {
            $manager = trim($invoice['MANAGER_NAME']) ?: 'Не назначен';
            $company = $invoice['COMPANY_NAME'] ?: 'Не указано';
            $stage = $invoice['STAGE_NAME'] ?: 'Не указано';
            $day = date('Y-m-d', strtotime($invoice['CREATED_TIME']));
            $sum = floatval($invoice['OPPORTUNITY']);

            $allManagers[$manager] = true;
            $allStages[$stage] = true;

            if (!isset($byManager[$manager])) $byManager[$manager] = ['count' => 0, 'sum' => 0];
            $byManager[$manager]['count']++;
            $byManager[$manager]['sum'] += $sum;

            if (!isset($byCompany[$company])) $byCompany[$company] = 0;
            $byCompany[$company]++;

            if (!isset($byStage[$stage])) $byStage[$stage] = ['count' => 0, 'sum' => 0];
            $byStage[$stage]['count']++;
            $byStage[$stage]['sum'] += $sum;

            if (!isset($byDay[$day])) $byDay[$day] = 0;
            $byDay[$day]++;

            // Pivot table
            if (!isset($byManagerStage[$manager])) $byManagerStage[$manager] = [];
            if (!isset($byManagerStage[$manager][$stage])) $byManagerStage[$manager][$stage] = ['count' => 0, 'sum' => 0];
            $byManagerStage[$manager][$stage]['count']++;
            $byManagerStage[$manager][$stage]['sum'] += $sum;

            $totalSum += $sum;
        }

        $xlsx = new SimpleXLSX();

        // Лист 1: Счета по менеджерам
        $sheet1 = [];
        $sheet1[] = ['Менеджер', 'Количество счетов', 'Сумма (руб)'];
        arsort($byManager);
        foreach ($byManager as $mgr => $data) {
            $sheet1[] = [$mgr, $data['count'], $data['sum']];
        }
        $xlsx->addSheet('По менеджерам', $sheet1);

        // Лист 2: Счета по компаниям
        $sheet2 = [];
        $sheet2[] = ['Компания', 'Количество счетов'];
        arsort($byCompany);
        foreach (array_slice($byCompany, 0, 100, true) as $comp => $cnt) {
            $sheet2[] = [$comp, $cnt];
        }
        $xlsx->addSheet('По компаниям', $sheet2);

        // Лист 3: По дням
        $sheet3 = [];
        $sheet3[] = ['Дата', 'Количество счетов'];
        ksort($byDay);
        foreach ($byDay as $d => $cnt) {
            $sheet3[] = [$d, $cnt];
        }
        $xlsx->addSheet('По дням', $sheet3);

        // Лист 4: По стадиям
        $sheet4 = [];
        $sheet4[] = ['Стадия', 'Количество', 'Сумма'];
        foreach ($byStage as $st => $data) {
            $sheet4[] = [$st, $data['count'], $data['sum']];
        }
        $xlsx->addSheet('По стадиям', $sheet4);

        // Лист 5: Счета по менеджерам и стадиям (COUNT)
        $managers = array_keys($allManagers);
        $stages = array_keys($allStages);
        $sheet5 = [];
        $headerRow = ['Стадия'];
        foreach ($managers as $mgr) {
            $headerRow[] = $mgr;
        }
        $sheet5[] = $headerRow;

        foreach ($stages as $stage) {
            $row = [$stage];
            foreach ($managers as $mgr) {
                $count = isset($byManagerStage[$mgr][$stage]) ? $byManagerStage[$mgr][$stage]['count'] : 0;
                $row[] = $count;
            }
            $sheet5[] = $row;
        }
        $xlsx->addSheet('По менеджерам-стадиям (COUNT)', $sheet5);

        // Лист 6: Счета по менеджерам и стадиям (SUM)
        $sheet6 = [];
        $sheet6[] = $headerRow;

        foreach ($stages as $stage) {
            $row = [$stage];
            foreach ($managers as $mgr) {
                $sum = isset($byManagerStage[$mgr][$stage]) ? $byManagerStage[$mgr][$stage]['sum'] : 0;
                $row[] = $sum;
            }
            $sheet6[] = $row;
        }
        $xlsx->addSheet('По менеджерам-стадиям (SUM)', $sheet6);

        $filename = 'invoices_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.xlsx';
        $xlsx->output($filename);
    }

    /**
     * Экспорт объединенного отчета по менеджеру (лиды + звонки)
     */
    public static function exportManagerReport($userId, $startDate, $endDate, $format = 'xlsx')
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM модуль не установлен');
        }

        // Получаем данные по лидам
        $leadsAnalytics = LeadsAnalytics::getDashboardAnalytics($startDate, $endDate, false);

        // Фильтруем данные только по выбранному менеджеру
        $managerLeadsData = null;
        foreach ($leadsAnalytics['managers'] as $manager) {
            if ($manager['user_id'] == $userId) {
                $managerLeadsData = $manager;
                break;
            }
        }

        // Получаем данные по звонкам
        $callsOverview = TelephonyAnalytics::getCallsOverviewStats($startDate, $endDate);
        $managersCallsStats = TelephonyAnalytics::getManagersCallStats($startDate, $endDate);

        // Фильтруем статистику звонков только по выбранному менеджеру
        $managerCallsData = null;
        foreach ($managersCallsStats as $manager) {
            // Получаем ID пользователя из имени (можем сделать через getUserIdByName или напрямую из PORTAL_USER_ID)
            // Но у нас уже есть данные в структуре, просто найдем нужного менеджера
            // Нужно получить имя пользователя и сравнить
            if (strpos($manager['portal_user'], self::getUserName($userId)) !== false ||
                $manager['portal_user'] === self::getUserName($userId)) {
                $managerCallsData = $manager;
                break;
            }
        }

        // Получаем детализацию звонков менеджера (без лимита, все звонки)
        $connection = \Bitrix\Main\Application::getConnection();
        $startTimestamp = date('Y-m-d 00:00:00', strtotime($startDate));
        $endTimestamp = date('Y-m-d 23:59:59', strtotime($endDate));

        $sql = "SELECT
                    CALL_START_DATE,
                    PHONE_NUMBER,
                    CASE WHEN CALL_FAILED_CODE = '200' THEN 'Успешный' ELSE 'Неуспешный' END as status,
                    CASE WHEN INCOMING = '2' THEN 'Входящий' ELSE 'Исходящий' END as type,
                    CALL_DURATION
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND PORTAL_USER_ID = {$userId}
                ORDER BY CALL_START_DATE DESC";

        $result = $connection->query($sql);
        $managerCalls = [];
        while ($row = $result->fetch()) {
            $managerCalls[] = [
                'call_start_time' => $row['CALL_START_DATE'],
                'phone_number' => $row['PHONE_NUMBER'],
                'status' => $row['status'],
                'type' => $row['type'],
                'call_duration' => $row['CALL_DURATION']
            ];
        }

        // Получаем детализацию лидов менеджера
        $leadsFilter = [
            '>=DATE_CREATE' => new \Bitrix\Main\Type\DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s'),
            '<=DATE_CREATE' => new \Bitrix\Main\Type\DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s'),
            'ASSIGNED_BY_ID' => $userId
        ];

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => $leadsFilter,
            'select' => [
                'ID',
                'TITLE',
                'DATE_CREATE',
                'DATE_CLOSED',
                'STATUS_ID',
                'STATUS_SEMANTIC_ID',
                'UTM_SOURCE',
                'UTM_CAMPAIGN'
            ],
            'order' => ['DATE_CREATE' => 'DESC']
        ])->fetchAll();

        $managerLeads = [];
        foreach ($leads as $lead) {
            $statusName = LeadsAnalytics::getStatusName($lead['STATUS_ID']);
            $managerLeads[] = [
                'id' => $lead['ID'],
                'title' => $lead['TITLE'],
                'date_create' => $lead['DATE_CREATE'] ? $lead['DATE_CREATE']->format('d.m.Y H:i') : '',
                'date_closed' => $lead['DATE_CLOSED'] ? $lead['DATE_CLOSED']->format('d.m.Y H:i') : 'Не закрыт',
                'status_name' => $statusName,
                'utm_source' => $lead['UTM_SOURCE'] ?? 'Не указан',
                'utm_campaign' => $lead['UTM_CAMPAIGN'] ?? 'Не указана'
            ];
        }

        // Генерируем файл
        if ($format === 'xlsx') {
            return self::generateManagerReportXLSX(
                $userId,
                $startDate,
                $endDate,
                $managerLeadsData,
                $managerCallsData,
                $managerLeads,
                $managerCalls
            );
        } else {
            return self::generateManagerReportCSV(
                $userId,
                $startDate,
                $endDate,
                $managerLeadsData,
                $managerCallsData,
                $managerLeads,
                $managerCalls
            );
        }
    }

    /**
     * Генерация XLSX отчета по менеджеру
     */
    private static function generateManagerReportXLSX($userId, $startDate, $endDate, $managerLeadsData, $managerCallsData, $managerLeads, $managerCalls)
    {
        $xlsx = new SimpleXLSX();
        $userName = self::getUserName($userId);

        // Лист 1: Сводка по менеджеру
        $sheet1Data = [];
        $sheet1Data[] = ['ОТЧЕТ ПО МЕНЕДЖЕРУ: ' . $userName];
        $sheet1Data[] = ['Период: ' . $startDate . ' - ' . $endDate];
        $sheet1Data[] = [];

        $sheet1Data[] = ['=== СТАТИСТИКА ПО ЛИДАМ ==='];
        $sheet1Data[] = [];
        if ($managerLeadsData) {
            $sheet1Data[] = ['Назначено лидов', $managerLeadsData['assigned_leads'] ?? 0];
            $sheet1Data[] = ['Лиды в работе', $managerLeadsData['in_progress'] ?? 0];
            $sheet1Data[] = ['Успешные лиды', $managerLeadsData['successful'] ?? 0];
            $sheet1Data[] = ['Провальные лиды', $managerLeadsData['failed'] ?? 0];
            $sheet1Data[] = ['% Конверсии', ($managerLeadsData['conversion'] ?? 0) . '%'];
        } else {
            $sheet1Data[] = ['Нет данных по лидам'];
        }

        $sheet1Data[] = [];
        $sheet1Data[] = ['=== СТАТИСТИКА ПО ЗВОНКАМ ==='];
        $sheet1Data[] = [];
        if ($managerCallsData) {
            $stats = $managerCallsData['stats'];
            $sheet1Data[] = ['Всего звонков', $stats['count_all'] ?? 0];
            $sheet1Data[] = ['Исходящих', $stats['count_out'] ?? 0];
            $sheet1Data[] = ['Входящих', $stats['count_in'] ?? 0];
            $sheet1Data[] = ['Эффективных', $stats['count_effective'] ?? 0];
            $sheet1Data[] = ['Эфирное время (мин)', $stats['airtime'] ?? 0];
        } else {
            $sheet1Data[] = ['Нет данных по звонкам'];
        }

        $xlsx->addSheet('Сводка', $sheet1Data);

        // Лист 2: Детализация лидов
        $sheet2Data = [];
        $sheet2Data[] = ['ДЕТАЛИЗАЦИЯ ЛИДОВ'];
        $sheet2Data[] = [];
        $sheet2Data[] = ['ID', 'Название', 'Дата создания', 'Дата закрытия', 'Статус', 'UTM Source', 'UTM Campaign'];

        foreach ($managerLeads as $lead) {
            $sheet2Data[] = [
                $lead['id'],
                $lead['title'],
                $lead['date_create'],
                $lead['date_closed'],
                $lead['status_name'],
                $lead['utm_source'],
                $lead['utm_campaign']
            ];
        }

        $xlsx->addSheet('Лиды', $sheet2Data);

        // Лист 3: Детализация звонков
        $sheet3Data = [];
        $sheet3Data[] = ['ДЕТАЛИЗАЦИЯ ЗВОНКОВ'];
        $sheet3Data[] = [];
        $sheet3Data[] = ['Дата и время', 'Телефон', 'Тип', 'Длительность (сек)', 'Статус'];

        foreach ($managerCalls as $call) {
            $sheet3Data[] = [
                $call['call_start_time'],
                $call['phone_number'],
                $call['type'],
                $call['call_duration'],
                $call['status']
            ];
        }

        $xlsx->addSheet('Звонки', $sheet3Data);

        // Формируем имя файла
        $filename = 'manager_report_' . $userId . '_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.xlsx';

        // Отдаем файл
        $xlsx->output($filename);
    }

    /**
     * Генерация CSV отчета по менеджеру
     */
    private static function generateManagerReportCSV($userId, $startDate, $endDate, $managerLeadsData, $managerCallsData, $managerLeads, $managerCalls)
    {
        $userName = self::getUserName($userId);
        $filename = 'manager_report_' . $userId . '_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");

        // Сводка
        fputcsv($output, ['ОТЧЕТ ПО МЕНЕДЖЕРУ: ' . $userName]);
        fputcsv($output, ['Период: ' . $startDate . ' - ' . $endDate]);
        fputcsv($output, []);

        fputcsv($output, ['=== СТАТИСТИКА ПО ЛИДАМ ===']);
        fputcsv($output, []);
        if ($managerLeadsData) {
            fputcsv($output, ['Назначено лидов', $managerLeadsData['assigned_leads'] ?? 0]);
            fputcsv($output, ['Лиды в работе', $managerLeadsData['in_progress'] ?? 0]);
            fputcsv($output, ['Успешные лиды', $managerLeadsData['successful'] ?? 0]);
            fputcsv($output, ['Провальные лиды', $managerLeadsData['failed'] ?? 0]);
            fputcsv($output, ['% Конверсии', ($managerLeadsData['conversion'] ?? 0) . '%']);
        } else {
            fputcsv($output, ['Нет данных по лидам']);
        }

        fputcsv($output, []);
        fputcsv($output, ['=== СТАТИСТИКА ПО ЗВОНКАМ ===']);
        fputcsv($output, []);
        if ($managerCallsData) {
            $stats = $managerCallsData['stats'];
            fputcsv($output, ['Всего звонков', $stats['count_all'] ?? 0]);
            fputcsv($output, ['Исходящих', $stats['count_out'] ?? 0]);
            fputcsv($output, ['Входящих', $stats['count_in'] ?? 0]);
            fputcsv($output, ['Эффективных', $stats['count_effective'] ?? 0]);
            fputcsv($output, ['Эфирное время (мин)', $stats['airtime'] ?? 0]);
        } else {
            fputcsv($output, ['Нет данных по звонкам']);
        }

        fputcsv($output, []);
        fputcsv($output, []);
        fputcsv($output, ['ДЕТАЛИЗАЦИЯ ЛИДОВ']);
        fputcsv($output, []);
        fputcsv($output, ['ID', 'Название', 'Дата создания', 'Дата закрытия', 'Статус', 'UTM Source', 'UTM Campaign']);

        foreach ($managerLeads as $lead) {
            fputcsv($output, [
                $lead['id'],
                $lead['title'],
                $lead['date_create'],
                $lead['date_closed'],
                $lead['status_name'],
                $lead['utm_source'],
                $lead['utm_campaign']
            ]);
        }

        fputcsv($output, []);
        fputcsv($output, []);
        fputcsv($output, ['ДЕТАЛИЗАЦИЯ ЗВОНКОВ']);
        fputcsv($output, []);
        fputcsv($output, ['Дата и время', 'Телефон', 'Тип', 'Длительность (сек)', 'Статус']);

        foreach ($managerCalls as $call) {
            fputcsv($output, [
                $call['call_start_time'],
                $call['phone_number'],
                $call['type'],
                $call['call_duration'],
                $call['status']
            ]);
        }

        fclose($output);
        exit();
    }

    /**
     * Экспорт аналитики по звонкам
     */
    public static function exportCallsAnalytics($startDate, $endDate, $format = 'xlsx')
    {
        // Получаем данные аналитики по звонкам
        $overviewStats = TelephonyAnalytics::getCallsOverviewStats($startDate, $endDate);
        $managersStats = TelephonyAnalytics::getManagersCallStats($startDate, $endDate);
        $callsDetails = TelephonyAnalytics::getCallsDetails($startDate, $endDate, 999999); // Без лимита для экспорта

        if ($format === 'xlsx') {
            return self::generateCallsXLSX($overviewStats, $managersStats, $callsDetails, $startDate, $endDate);
        } else {
            return self::generateCallsCSV($overviewStats, $managersStats, $callsDetails, $startDate, $endDate);
        }
    }

    /**
     * Генерация XLSX для аналитики звонков
     */
    private static function generateCallsXLSX($overviewStats, $managersStats, $callsDetails, $startDate, $endDate)
    {
        $xlsx = new SimpleXLSX();

        // Лист 1: Общая статистика по звонкам
        $sheet1Data = [];
        $sheet1Data[] = ['ОБЩАЯ СТАТИСТИКА ПО ЗВОНКАМ'];
        $sheet1Data[] = ['Период: ' . $startDate . ' - ' . $endDate];
        $sheet1Data[] = [];
        $sheet1Data[] = ['Показатель', 'Значение'];
        $sheet1Data[] = ['Всего звонков', $overviewStats['count_all'] ?? 0];
        $sheet1Data[] = ['Входящих звонков', $overviewStats['count_in'] ?? 0];
        $sheet1Data[] = ['Исходящих звонков', $overviewStats['count_out'] ?? 0];
        $sheet1Data[] = ['Входящих эффективных (>30 сек)', $overviewStats['count_effective_in'] ?? 0];
        $sheet1Data[] = ['Исходящих эффективных (>30 сек)', $overviewStats['count_effective_out'] ?? 0];
        $sheet1Data[] = ['Успешных звонков', $overviewStats['count_won'] ?? 0];
        $sheet1Data[] = ['Пропущенных звонков', $overviewStats['count_fail_in'] ?? 0];
        $sheet1Data[] = ['Недозвонов исходящих', $overviewStats['count_fail_out'] ?? 0];
        $sheet1Data[] = ['Эфирное время (мин)', $overviewStats['airtime'] ?? 0];
        $sheet1Data[] = ['Средняя продолжительность (мин)', $overviewStats['avg_duration'] ?? 0];

        $xlsx->addSheet('Общая статистика', $sheet1Data);

        // Лист 2: Статистика по менеджерам
        $sheet2Data = [];
        $sheet2Data[] = ['СТАТИСТИКА ПО МЕНЕДЖЕРАМ'];
        $sheet2Data[] = [];
        $sheet2Data[] = [
            'Менеджер',
            'Всего звонков',
            'Исходящих',
            'Входящих',
            'Эффективных',
            'Эффект. исх.',
            'Эффект. вх.',
            'Эфир (мин)',
            'Эфир исх. (мин)',
            'Эфир вх. (мин)'
        ];

        foreach ($managersStats as $manager) {
            $sheet2Data[] = [
                $manager['portal_user'] ?? '',
                $manager['stats']['count_all'] ?? 0,
                $manager['stats']['count_out'] ?? 0,
                $manager['stats']['count_in'] ?? 0,
                $manager['stats']['count_effective'] ?? 0,
                $manager['stats']['count_effective_out'] ?? 0,
                $manager['stats']['count_effective_in'] ?? 0,
                $manager['stats']['airtime'] ?? 0,
                $manager['stats']['airtime_out'] ?? 0,
                $manager['stats']['airtime_in'] ?? 0
            ];
        }

        $xlsx->addSheet('Статистика по менеджерам', $sheet2Data);

        // Лист 3: Детализация звонков
        $sheet3Data = [];
        $sheet3Data[] = ['ДЕТАЛИЗАЦИЯ ЗВОНКОВ'];
        $sheet3Data[] = [];
        $sheet3Data[] = [
            'Дата и время звонка',
            'Номер телефона',
            'Тип звонка',
            'Длительность (сек)',
            'Менеджер',
            'Статус звонка'
        ];

        // callsDetails приходит как ['calls' => [...], 'total' => N]
        $calls = $callsDetails['calls'] ?? [];
        foreach ($calls as $call) {
            $sheet3Data[] = [
                $call['call_start_time'] ?? '',
                $call['phone_number'] ?? '',
                $call['type'] ?? '',
                $call['call_duration'] ?? 0,
                $call['portal_user'] ?? '',
                $call['status'] ?? ''
            ];
        }

        $xlsx->addSheet('Детализация звонков', $sheet3Data);

        // Формируем имя файла
        $filename = 'calls_analytics_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.xlsx';

        // Отдаем файл
        $xlsx->output($filename);
    }

    /**
     * Генерация CSV для аналитики звонков
     */
    private static function generateCallsCSV($overviewStats, $managersStats, $callsDetails, $startDate, $endDate)
    {
        $filename = 'calls_analytics_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF"); // BOM для UTF-8

        // Общая статистика
        fputcsv($output, ['ОБЩАЯ СТАТИСТИКА ПО ЗВОНКАМ']);
        fputcsv($output, ['Период: ' . $startDate . ' - ' . $endDate]);
        fputcsv($output, []);
        fputcsv($output, ['Показатель', 'Значение']);
        fputcsv($output, ['Всего звонков', $overviewStats['count_all'] ?? 0]);
        fputcsv($output, ['Входящих звонков', $overviewStats['count_in'] ?? 0]);
        fputcsv($output, ['Исходящих звонков', $overviewStats['count_out'] ?? 0]);
        fputcsv($output, ['Входящих эффективных (>30 сек)', $overviewStats['count_effective_in'] ?? 0]);
        fputcsv($output, ['Исходящих эффективных (>30 сек)', $overviewStats['count_effective_out'] ?? 0]);
        fputcsv($output, ['Успешных звонков', $overviewStats['count_won'] ?? 0]);
        fputcsv($output, ['Пропущенных звонков', $overviewStats['count_fail_in'] ?? 0]);
        fputcsv($output, ['Недозвонов исходящих', $overviewStats['count_fail_out'] ?? 0]);
        fputcsv($output, ['Эфирное время (мин)', $overviewStats['airtime'] ?? 0]);
        fputcsv($output, ['Средняя продолжительность (мин)', $overviewStats['avg_duration'] ?? 0]);
        fputcsv($output, []);

        // Статистика по менеджерам
        fputcsv($output, ['СТАТИСТИКА ПО МЕНЕДЖЕРАМ']);
        fputcsv($output, []);
        fputcsv($output, [
            'Менеджер',
            'Всего звонков',
            'Исходящих',
            'Входящих',
            'Эффективных',
            'Эффект. исх.',
            'Эффект. вх.',
            'Эфир (мин)',
            'Эфир исх. (мин)',
            'Эфир вх. (мин)'
        ]);

        foreach ($managersStats as $manager) {
            fputcsv($output, [
                $manager['portal_user'] ?? '',
                $manager['stats']['count_all'] ?? 0,
                $manager['stats']['count_out'] ?? 0,
                $manager['stats']['count_in'] ?? 0,
                $manager['stats']['count_effective'] ?? 0,
                $manager['stats']['count_effective_out'] ?? 0,
                $manager['stats']['count_effective_in'] ?? 0,
                $manager['stats']['airtime'] ?? 0,
                $manager['stats']['airtime_out'] ?? 0,
                $manager['stats']['airtime_in'] ?? 0
            ]);
        }
        fputcsv($output, []);

        // Детализация звонков
        fputcsv($output, ['ДЕТАЛИЗАЦИЯ ЗВОНКОВ']);
        fputcsv($output, []);
        fputcsv($output, [
            'Дата и время звонка',
            'Номер телефона',
            'Тип звонка',
            'Длительность (сек)',
            'Менеджер',
            'Статус звонка'
        ]);

        $calls = $callsDetails['calls'] ?? [];
        foreach ($calls as $call) {
            fputcsv($output, [
                $call['call_start_time'] ?? '',
                $call['phone_number'] ?? '',
                $call['type'] ?? '',
                $call['call_duration'] ?? 0,
                $call['portal_user'] ?? '',
                $call['status'] ?? ''
            ]);
        }

        fclose($output);
        exit();
    }

    /**
     * Генерация с PhpSpreadsheet и реальными графиками
     */
    private static function generateWithPhpSpreadsheet($analytics, $startDate, $endDate, $includeTelephony = false)
    {
        // ПОКА PhpSpreadsheet не работает стабильно - используем SimpleXLSX
        // TODO: доработать PhpSpreadsheet когда будут все зависимости
        error_log('PhpSpreadsheet temporarily disabled, using SimpleXLSX');
        return self::generateSimpleXLSX($analytics, $startDate, $endDate, $includeTelephony);

        /* Временно отключено
        // Загружаем PSR интерфейсы вручную ДО autoloader
        $vendorDir = __DIR__ . '/../vendor';

        // PSR-16 Simple Cache
        if (!interface_exists('Psr\\SimpleCache\\CacheInterface')) {
            require_once $vendorDir . '/psr/simple-cache/src/CacheInterface.php';
            require_once $vendorDir . '/psr/simple-cache/src/CacheException.php';
            require_once $vendorDir . '/psr/simple-cache/src/InvalidArgumentException.php';
        }

        // Подключаем autoloader
        $autoloadPath = $vendorDir . '/autoload.php';
        if (file_exists($autoloadPath)) {
            require_once $autoloadPath;
        }

        // Проверяем доступность PhpSpreadsheet
        if (!class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
            // Логируем для отладки
            error_log('PhpSpreadsheet not found, falling back to SimpleXLSX');
            // Fallback на SimpleXLSX
            return self::generateSimpleXLSX($analytics, $startDate, $endDate, $includeTelephony);
        }

        error_log('Using PhpSpreadsheet for export with charts');

        try {
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $spreadsheet->removeSheetByIndex(0);
        } catch (\Throwable $e) {
            error_log('PhpSpreadsheet initialization failed: ' . $e->getMessage());
            // Fallback на SimpleXLSX при любой ошибке
            return self::generateSimpleXLSX($analytics, $startDate, $endDate, $includeTelephony);
        }
        */

        // Лист 1: Динамика лидов с графиком
        $sheet1 = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Динамика лидов');
        $spreadsheet->addSheet($sheet1, 0);

        // Данные
        $sheet1->setCellValue('A1', 'Месяц');
        $sheet1->setCellValue('B1', 'Количество лидов');

        $row = 2;
        $chartLabels = [];
        foreach ($analytics['trends'] as $trend) {
            $sheet1->setCellValue('A' . $row, $trend['month']);
            $sheet1->setCellValue('B' . $row, $trend['leads_count']);
            $chartLabels[] = $trend['month'];
            $row++;
        }

        // График 1: Динамика лидогенерации
        $dataSeriesLabels = [
            new \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues(
                \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues::DATASERIES_TYPE_STRING,
                'Динамика лидов!$B$1',
                null,
                1
            ),
        ];

        $xAxisTickValues = [
            new \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues(
                \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues::DATASERIES_TYPE_STRING,
                'Динамика лидов!$A$2:$A$' . ($row - 1),
                null,
                count($chartLabels)
            ),
        ];

        $dataSeriesValues = [
            new \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues(
                \PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues::DATASERIES_TYPE_NUMBER,
                'Динамика лидов!$B$2:$B$' . ($row - 1),
                null,
                count($chartLabels)
            ),
        ];

        $series = new \PhpOffice\PhpSpreadsheet\Chart\DataSeries(
            \PhpOffice\PhpSpreadsheet\Chart\DataSeries::TYPE_LINECHART,
            null,
            range(0, count($dataSeriesValues) - 1),
            $dataSeriesLabels,
            $xAxisTickValues,
            $dataSeriesValues
        );

        $series->setPlotDirection(\PhpOffice\PhpSpreadsheet\Chart\DataSeries::DIRECTION_COL);

        $layout = new \PhpOffice\PhpSpreadsheet\Chart\Layout();
        $plotArea = new \PhpOffice\PhpSpreadsheet\Chart\PlotArea($layout, [$series]);

        $title = new \PhpOffice\PhpSpreadsheet\Chart\Title('Как дела с лидогенерацией в сравнении с прошлым годом?');
        $legend = new \PhpOffice\PhpSpreadsheet\Chart\Legend(\PhpOffice\PhpSpreadsheet\Chart\Legend::POSITION_RIGHT, null, false);

        $chart1 = new \PhpOffice\PhpSpreadsheet\Chart\Chart(
            'chart1',
            $title,
            $legend,
            $plotArea,
            true,
            \PhpOffice\PhpSpreadsheet\Chart\DataSeries::EMPTY_AS_GAP,
            null,
            null
        );

        $chart1->setTopLeftPosition('D2');
        $chart1->setBottomRightPosition('M20');
        $sheet1->addChart($chart1);

        // Лист 2: Менеджеры
        $sheet2 = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Менеджеры');
        $spreadsheet->addSheet($sheet2, 1);

        $sheet2->setCellValue('A1', 'Сотрудник');
        $sheet2->setCellValue('B1', 'Назначено лидов');
        $sheet2->setCellValue('C1', 'Лиды в работе');
        $sheet2->setCellValue('D1', 'Успешные лиды');
        $sheet2->setCellValue('E1', '% Конверсии');
        $sheet2->setCellValue('F1', 'Провальные лиды');

        $row = 2;
        foreach ($analytics['managers'] as $manager) {
            $sheet2->setCellValue('A' . $row, $manager['user_name']);
            $sheet2->setCellValue('B' . $row, $manager['assigned_leads']);
            $sheet2->setCellValue('C' . $row, $manager['in_progress']);
            $sheet2->setCellValue('D' . $row, $manager['successful']);
            $sheet2->setCellValue('E' . $row, $manager['conversion']);
            $sheet2->setCellValue('F' . $row, $manager['failed']);
            $row++;
        }

        // Лист 3: Рейтинг отказов
        $sheet3 = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Рейтинг отказов');
        $spreadsheet->addSheet($sheet3, 2);

        $sheet3->setCellValue('A1', 'Отказная стадия');
        $sheet3->setCellValue('B1', 'Лиды');

        $row = 2;
        foreach ($analytics['failed_stages'] as $stage) {
            $sheet3->setCellValue('A' . $row, $stage['stage_name']);
            $sheet3->setCellValue('B' . $row, $stage['leads_count']);
            $row++;
        }

        // Лист 4: Источники лидов
        $sheet4 = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Источники лидов');
        $spreadsheet->addSheet($sheet4, 3);

        $sheet4->setCellValue('A1', 'Источник лида');
        $sheet4->setCellValue('B1', 'Лиды');

        $row = 2;
        foreach ($analytics['sources'] as $source) {
            $sheet4->setCellValue('A' . $row, $source['source_name']);
            $sheet4->setCellValue('B' . $row, $source['leads_count']);
            $row++;
        }

        // Лист 5: Детализация лидов
        $sheet5 = new \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet($spreadsheet, 'Детализация лидов');
        $spreadsheet->addSheet($sheet5, 4);

        if ($includeTelephony && !empty($analytics['details'][0]['incoming_call_datetime'])) {
            $sheet5->setCellValue('A1', 'ID');
            $sheet5->setCellValue('B1', 'Сотрудник');
            $sheet5->setCellValue('C1', 'Дата создания');
            $sheet5->setCellValue('D1', 'Дата закрытия');
            $sheet5->setCellValue('E1', 'Статус');
            $sheet5->setCellValue('F1', 'Входящий звонок');
            $sheet5->setCellValue('G1', 'Длит. входящего (сек)');
            $sheet5->setCellValue('H1', 'Мин до входящего');
            $sheet5->setCellValue('I1', 'Исходящий звонок');
            $sheet5->setCellValue('J1', 'Длит. исходящего (сек)');
            $sheet5->setCellValue('K1', 'Мин до исходящего');
            $sheet5->setCellValue('L1', 'UTM Source');
            $sheet5->setCellValue('M1', 'UTM Campaign');

            $row = 2;
            foreach ($analytics['details'] as $lead) {
                $sheet5->setCellValue('A' . $row, $lead['id']);
                $sheet5->setCellValue('B' . $row, $lead['assigned_by_name']);
                $sheet5->setCellValue('C' . $row, $lead['date_create']);
                $sheet5->setCellValue('D' . $row, $lead['date_closed']);
                $sheet5->setCellValue('E' . $row, $lead['status_name']);
                $sheet5->setCellValue('F' . $row, $lead['incoming_call_datetime'] ?? 'Нет');
                $sheet5->setCellValue('G' . $row, $lead['incoming_call_duration'] ?? 0);
                $sheet5->setCellValue('H' . $row, $lead['minutes_to_first_incoming_call'] ?? '-');
                $sheet5->setCellValue('I' . $row, $lead['outgoing_call_datetime'] ?? 'Нет');
                $sheet5->setCellValue('J' . $row, $lead['outgoing_call_duration'] ?? 0);
                $sheet5->setCellValue('K' . $row, $lead['minutes_to_first_outgoing_call'] ?? '-');
                $sheet5->setCellValue('L' . $row, $lead['utm_source']);
                $sheet5->setCellValue('M' . $row, $lead['utm_campaign']);
                $row++;
            }
        } else {
            $sheet5->setCellValue('A1', 'ID');
            $sheet5->setCellValue('B1', 'Сотрудник');
            $sheet5->setCellValue('C1', 'Дата создания');
            $sheet5->setCellValue('D1', 'Дата закрытия');
            $sheet5->setCellValue('E1', 'Статус');
            $sheet5->setCellValue('F1', 'UTM Source');
            $sheet5->setCellValue('G1', 'UTM Campaign');

            $row = 2;
            foreach ($analytics['details'] as $lead) {
                $sheet5->setCellValue('A' . $row, $lead['id']);
                $sheet5->setCellValue('B' . $row, $lead['assigned_by_name']);
                $sheet5->setCellValue('C' . $row, $lead['date_create']);
                $sheet5->setCellValue('D' . $row, $lead['date_closed']);
                $sheet5->setCellValue('E' . $row, $lead['status_name']);
                $sheet5->setCellValue('F' . $row, $lead['utm_source']);
                $sheet5->setCellValue('G' . $row, $lead['utm_campaign']);
                $row++;
            }
        }

        // Сохранение и отправка файла
        $filename = 'leads_analytics_' . date('Y_m_d', strtotime($startDate)) . '_' . date('Y_m_d', strtotime($endDate)) . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->setIncludeCharts(true);
        $writer->save('php://output');
        exit();
    }

}
?>
