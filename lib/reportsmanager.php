<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;
use Bitrix\Crm\DealTable;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Data\Cache;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportsManager
{
    const CACHE_TIME = 300; // 5 минут кэша для отчетов
    const CACHE_DIR = '/sales.progress/reports/';

    /**
     * Получить данные для сводного дашборда
     */
    public static function getDashboardData($startDate = null, $endDate = null)
    {
        // Проверка кэша
        $cacheId = 'dashboard_' . md5(serialize([$startDate, $endDate]));
        $cache = Cache::createInstance();

        if ($cache->initCache(self::CACHE_TIME, $cacheId, self::CACHE_DIR)) {
            return $cache->getVars();
        }

        $cache->startDataCache();

        if (!$startDate) {
            $startDate = DateHelper::getCurrentMonthStart();
        } elseif (is_string($startDate)) {
            $startDate = DateHelper::createFromString($startDate);
        }

        if (!$endDate) {
            $endDate = DateHelper::getCurrentMonthEnd();
        } elseif (is_string($endDate)) {
            $endDate = DateHelper::createFromString($endDate);
        }

        $managers = CrmHelper::getSalesManagers();
        $result = [
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
                'month_name' => self::getMonthName($startDate->format('m'))
            ],
            'summary' => [],
            'managers' => [],
            'trends' => [],
            'analytics' => []
        ];

        // Общая статистика компании
        $companyPlan = PlansTable::getUserPlan(0, $startDate->format('Y-m-01'));
        $companyFact = CrmHelper::getCompanyDealsSum($startDate, $endDate);
        $companyPercent = $companyPlan > 0 ? round(($companyFact / $companyPlan) * 100, 1) : 0;

        $result['summary'] = [
            'plan' => $companyPlan,
            'fact' => $companyFact,
            'percent' => $companyPercent,
            'remaining_days' => self::getRemainingDaysInMonth(),
            'daily_target' => self::getDailyTarget($companyPlan, $companyFact),
            'status' => self::getStatus($companyPercent)
        ];

        // Данные по менеджерам
        foreach ($managers as $manager) {
            $userPlan = PlansTable::getUserPlan($manager['ID'], $startDate->format('Y-m-01'));
            $userFact = CrmHelper::getUserDealsSum($manager['ID'], $startDate, $endDate);
            $userPercent = $userPlan > 0 ? round(($userFact / $userPlan) * 100, 1) : 0;

            $result['managers'][] = [
                'id' => $manager['ID'],
                'name' => $manager['NAME'],
                'plan' => $userPlan,
                'fact' => $userFact,
                'percent' => $userPercent,
                'status' => self::getStatus($userPercent),
                'daily_target' => self::getDailyTarget($userPlan, $userFact)
            ];
        }

        // Сортируем менеджеров по проценту выполнения
        usort($result['managers'], function($a, $b) {
            return $b['percent'] <=> $a['percent'];
        });

        // Тренды за последние 6 месяцев
        $result['trends'] = self::getTrendsData(6);

        // Аналитика
        $result['analytics'] = self::getAnalyticsData($startDate, $endDate);

        $cache->endDataCache($result);
        return $result;
    }

    /**
     * Получить комбинированный отчет
     */
    public static function getCombinedReport($params = [])
    {
        $startDate = isset($params['start_date']) ? DateHelper::createFromString($params['start_date']) : DateHelper::getCurrentMonthStart();
        $endDate = isset($params['end_date']) ? DateHelper::createFromString($params['end_date']) : DateHelper::getCurrentMonthEnd();
        $userIds = isset($params['user_ids']) ? $params['user_ids'] : [];
        $groupBy = isset($params['group_by']) ? $params['group_by'] : 'month';
        $includeForecast = isset($params['include_forecast']) ? $params['include_forecast'] : false;

        $managers = CrmHelper::getSalesManagers();
        if (!empty($userIds)) {
            $managers = array_filter($managers, function($m) use ($userIds) {
                return in_array($m['ID'], $userIds);
            });
        }

        $result = [
            'params' => $params,
            'period' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d')
            ],
            'data' => [],
            'totals' => [
                'plan' => 0,
                'fact' => 0,
                'forecast' => 0
            ]
        ];

        // Группировка данных по периодам
        $periods = self::generatePeriods($startDate, $endDate, $groupBy);

        foreach ($periods as $period) {
            $periodStart = DateHelper::createFromString($period['start']);
            $periodEnd = DateHelper::createFromString($period['end']);

            $periodData = [
                'period' => $period['label'],
                'start' => $period['start'],
                'end' => $period['end'],
                'managers' => [],
                'totals' => ['plan' => 0, 'fact' => 0, 'forecast' => 0]
            ];

            foreach ($managers as $manager) {
                $plan = PlansTable::getUserPlan($manager['ID'], $periodStart->format('Y-m-01'));
                $fact = CrmHelper::getUserDealsSum($manager['ID'], $periodStart, $periodEnd);
                $forecast = $includeForecast ? self::calculateForecast($manager['ID'], $plan, $fact, $periodStart, $periodEnd) : 0;

                $managerData = [
                    'id' => $manager['ID'],
                    'name' => $manager['NAME'],
                    'plan' => $plan,
                    'fact' => $fact,
                    'forecast' => $forecast,
                    'percent' => $plan > 0 ? round(($fact / $plan) * 100, 1) : 0
                ];

                $periodData['managers'][] = $managerData;
                $periodData['totals']['plan'] += $plan;
                $periodData['totals']['fact'] += $fact;
                $periodData['totals']['forecast'] += $forecast;
            }

            $periodData['totals']['percent'] = $periodData['totals']['plan'] > 0 ?
                round(($periodData['totals']['fact'] / $periodData['totals']['plan']) * 100, 1) : 0;

            $result['data'][] = $periodData;
            $result['totals']['plan'] += $periodData['totals']['plan'];
            $result['totals']['fact'] += $periodData['totals']['fact'];
            $result['totals']['forecast'] += $periodData['totals']['forecast'];
        }

        $result['totals']['percent'] = $result['totals']['plan'] > 0 ?
            round(($result['totals']['fact'] / $result['totals']['plan']) * 100, 1) : 0;

        return $result;
    }

    /**
     * Получить воронку продаж
     */
    public static function getSalesFunnel($startDate = null, $endDate = null, $userIds = [])
    {
        if (!Loader::includeModule('crm')) {
            return ['error' => 'CRM модуль не загружен'];
        }

        if (!$startDate) {
            $startDate = DateHelper::getCurrentMonthStart();
        } elseif (is_string($startDate)) {
            $startDate = DateHelper::createFromString($startDate);
        }

        if (!$endDate) {
            $endDate = DateHelper::getCurrentMonthEnd();
        } elseif (is_string($endDate)) {
            $endDate = DateHelper::createFromString($endDate);
        }

        $filter = [
            '>=DATE_CREATE' => $startDate,
            '<=DATE_CREATE' => $endDate
        ];

        if (!empty($userIds)) {
            $filter['ASSIGNED_BY_ID'] = $userIds;
        }

        // Получаем все сделки за период
        $deals = DealTable::getList([
            'filter' => $filter,
            'select' => ['ID', 'STAGE_ID', 'OPPORTUNITY', 'STAGE_SEMANTIC_ID']
        ])->fetchAll();

        $funnel = [
            'stages' => [],
            'totals' => [
                'count' => 0,
                'sum' => 0,
                'conversion' => 0
            ]
        ];

        // Группируем по стадиям
        $stages = [];
        $stageNames = self::getStageNames();

        foreach ($deals as $deal) {
            $stageId = $deal['STAGE_ID'];
            if (!isset($stages[$stageId])) {
                $stages[$stageId] = [
                    'count' => 0,
                    'sum' => 0,
                    'semantic' => $deal['STAGE_SEMANTIC_ID']
                ];
            }
            $stages[$stageId]['count']++;
            $stages[$stageId]['sum'] += floatval($deal['OPPORTUNITY']);
        }

        // Сортируем стадии по порядку воронки
        $stageOrder = self::getStageOrder();
        $sortedStages = [];
        foreach ($stageOrder as $stageId) {
            if (isset($stages[$stageId])) {
                $sortedStages[$stageId] = $stages[$stageId];
            }
        }
        foreach ($stages as $stageId => $data) {
            if (!isset($sortedStages[$stageId])) {
                $sortedStages[$stageId] = $data;
            }
        }

        $totalDeals = count($deals);
        foreach ($sortedStages as $stageId => $data) {
            $funnel['stages'][] = [
                'stage_id' => $stageId,
                'stage_name' => $stageNames[$stageId] ?? $stageId,
                'count' => $data['count'],
                'sum' => $data['sum'],
                'conversion' => $totalDeals > 0 ? round(($data['count'] / $totalDeals) * 100, 1) : 0,
                'semantic' => $data['semantic']
            ];
        }

        $funnel['totals']['count'] = $totalDeals;
        $funnel['totals']['sum'] = array_sum(array_column($sortedStages, 'sum'));

        // Успешные сделки
        $wonDeals = array_filter($deals, function($deal) {
            return $deal['STAGE_SEMANTIC_ID'] == 'S';
        });
        $funnel['totals']['conversion'] = $totalDeals > 0 ? round((count($wonDeals) / $totalDeals) * 100, 1) : 0;

        return $funnel;
    }

    /**
     * Экспорт расширенного отчета
     */
    public static function exportAdvancedReport($params, $format = 'xlsx')
    {
        $reportType = $params['report_type'] ?? 'combined';

        switch ($reportType) {
            case 'dashboard':
                $data = self::getDashboardData($params['start_date'] ?? null, $params['end_date'] ?? null);
                return self::exportDashboard($data, $format);

            case 'combined':
                $data = self::getCombinedReport($params);
                return self::exportCombined($data, $format);

            case 'funnel':
                $data = self::getSalesFunnel(
                    $params['start_date'] ?? null,
                    $params['end_date'] ?? null,
                    $params['user_ids'] ?? []
                );
                return self::exportFunnel($data, $format);

            default:
                throw new \Exception("Неизвестный тип отчета: " . $reportType);
        }
    }

    /**
     * Экспорт дашборда в Excel
     */
    private static function exportDashboard($data, $format)
    {
        if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            // Если нет библиотеки, экспортируем в CSV
            return self::exportDashboardCsv($data);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Дашборд');

        // Заголовки
        $sheet->setCellValue('A1', 'Дашборд продаж');
        $sheet->setCellValue('A2', 'Период: ' . $data['period']['start'] . ' - ' . $data['period']['end']);

        // Общие показатели
        $sheet->setCellValue('A4', 'Общие показатели компании');
        $sheet->setCellValue('A5', 'План');
        $sheet->setCellValue('B5', $data['summary']['plan']);
        $sheet->setCellValue('A6', 'Факт');
        $sheet->setCellValue('B6', $data['summary']['fact']);
        $sheet->setCellValue('A7', 'Процент выполнения');
        $sheet->setCellValue('B7', $data['summary']['percent'] . '%');

        // Менеджеры
        $row = 10;
        $sheet->setCellValue('A9', 'Показатели менеджеров');
        $sheet->setCellValue('A' . $row, 'Менеджер');
        $sheet->setCellValue('B' . $row, 'План');
        $sheet->setCellValue('C' . $row, 'Факт');
        $sheet->setCellValue('D' . $row, 'Процент');

        foreach ($data['managers'] as $manager) {
            $row++;
            $sheet->setCellValue('A' . $row, $manager['name']);
            $sheet->setCellValue('B' . $row, $manager['plan']);
            $sheet->setCellValue('C' . $row, $manager['fact']);
            $sheet->setCellValue('D' . $row, $manager['percent'] . '%');
        }

        // Отправка файла
        $fileName = 'dashboard_' . date('Y-m-d_H-i-s') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Экспорт дашборда в CSV
     */
    private static function exportDashboardCsv($data)
    {
        $fileName = 'dashboard_' . date('Y-m-d_H-i-s') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');

        // BOM для корректного отображения в Excel
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');

        // Заголовок
        fputcsv($output, ['Дашборд продаж'], ';');
        fputcsv($output, ['Период', $data['period']['start'] . ' - ' . $data['period']['end']], ';');
        fputcsv($output, [], ';');

        // Общие показатели
        fputcsv($output, ['Общие показатели компании'], ';');
        fputcsv($output, ['План', $data['summary']['plan']], ';');
        fputcsv($output, ['Факт', $data['summary']['fact']], ';');
        fputcsv($output, ['Процент выполнения', $data['summary']['percent'] . '%'], ';');
        fputcsv($output, [], ';');

        // Менеджеры
        fputcsv($output, ['Менеджер', 'План', 'Факт', 'Процент'], ';');
        foreach ($data['managers'] as $manager) {
            fputcsv($output, [
                $manager['name'],
                $manager['plan'],
                $manager['fact'],
                $manager['percent'] . '%'
            ], ';');
        }

        fclose($output);
        exit();
    }

    // Вспомогательные методы
    private static function getMonthName($month)
    {
        $months = [
            '01' => 'Январь', '02' => 'Февраль', '03' => 'Март',
            '04' => 'Апрель', '05' => 'Май', '06' => 'Июнь',
            '07' => 'Июль', '08' => 'Август', '09' => 'Сентябрь',
            '10' => 'Октябрь', '11' => 'Ноябрь', '12' => 'Декабрь'
        ];
        return $months[$month] ?? $months[intval($month)] ?? 'Неизвестно';
    }

    private static function getRemainingDaysInMonth()
    {
        $currentDay = (int)date('j');
        $totalDays = (int)date('t');
        return max(1, $totalDays - $currentDay + 1);
    }

    private static function getDailyTarget($plan, $fact)
    {
        $remainingDays = self::getRemainingDaysInMonth();
        if ($remainingDays <= 0) return 0;

        $remaining = max(0, $plan - $fact);
        return round($remaining / $remainingDays, 0);
    }

    private static function getStatus($percent)
    {
        if ($percent >= 100) return 'success';
        if ($percent >= 75) return 'warning';
        if ($percent >= 50) return 'info';
        return 'danger';
    }

    private static function getTrendsData($months)
    {
        $trends = [];
        $currentDate = new DateTime();

        for ($i = $months - 1; $i >= 0; $i--) {
            $date = clone $currentDate;
            $date->add("-{$i} months");

            $monthStart = DateHelper::getMonthStart($date->format('Y-m-01'));
            $monthEnd = DateHelper::getMonthEnd($date->format('Y-m-01'));

            $plan = PlansTable::getUserPlan(0, $monthStart->format('Y-m-01'));
            $fact = CrmHelper::getCompanyDealsSum($monthStart, $monthEnd);

            $trends[] = [
                'month' => $date->format('Y-m'),
                'month_name' => self::getMonthName($date->format('m')),
                'plan' => $plan,
                'fact' => $fact,
                'percent' => $plan > 0 ? round(($fact / $plan) * 100, 1) : 0
            ];
        }
        return $trends;
    }

    private static function getAnalyticsData($startDate, $endDate)
    {
        return [
            'avg_deal_size' => self::getAverageDealSize($startDate, $endDate),
            'conversion_rate' => self::getConversionRate($startDate, $endDate),
            'top_managers' => self::getTopManagers($startDate, $endDate),
            'deals_by_source' => []
        ];
    }

    private static function generatePeriods($startDate, $endDate, $groupBy)
    {
        $periods = [];
        $current = clone $startDate;

        while ($current <= $endDate) {
            $periodStart = clone $current;
            $periodEnd = clone $current;

            switch ($groupBy) {
                case 'day':
                    $label = $current->format('d.m.Y');
                    $current->add('+1 day');
                    break;

                case 'week':
                    $periodEnd->add('+6 days');
                    if ($periodEnd > $endDate) $periodEnd = clone $endDate;
                    $label = 'Неделя ' . $current->format('W');
                    $current->add('+7 days');
                    break;

                case 'month':
                default:
                    $periodEnd = DateHelper::getMonthEnd($current->format('Y-m-01'));
                    if ($periodEnd > $endDate) $periodEnd = clone $endDate;
                    $label = self::getMonthName($current->format('m')) . ' ' . $current->format('Y');
                    $current->add('+1 month');
                    break;
            }

            $periods[] = [
                'start' => $periodStart->format('Y-m-d'),
                'end' => $periodEnd->format('Y-m-d'),
                'label' => $label
            ];

            if ($current > $endDate) break;
        }

        return $periods;
    }

    private static function calculateForecast($userId, $plan, $currentFact, $periodStart, $periodEnd)
    {
        $now = new DateTime();

        if ($now < $periodStart) {
            return 0;
        }

        if ($now >= $periodEnd) {
            return $currentFact;
        }

        $daysTotal = $periodStart->diff($periodEnd)->days + 1;
        $daysPassed = $periodStart->diff($now)->days + 1;

        if ($daysPassed <= 0 || $daysPassed >= $daysTotal) {
            return $currentFact;
        }

        $dailyRate = $currentFact / $daysPassed;
        return round($dailyRate * $daysTotal, 0);
    }

    private static function getStageNames()
    {
        if (!Loader::includeModule('crm')) return [];

        // Стандартные стадии сделок
        return [
            'NEW' => 'Новая',
            'PREPARATION' => 'Подготовка',
            'PREPAYMENT_INVOICE' => 'Счет на предоплату',
            'EXECUTING' => 'В работе',
            'FINAL_INVOICE' => 'Финальный счет',
            'WON' => 'Успешная',
            'LOSE' => 'Провал',
            'APOLOGY' => 'Отказ'
        ];
    }

    private static function getStageOrder()
    {
        return [
            'NEW',
            'PREPARATION',
            'PREPAYMENT_INVOICE',
            'EXECUTING',
            'FINAL_INVOICE',
            'WON',
            'LOSE',
            'APOLOGY'
        ];
    }

    private static function getAverageDealSize($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) return 0;

        $deals = DealTable::getList([
            'filter' => [
                '>=CLOSEDATE' => $startDate,
                '<=CLOSEDATE' => $endDate,
                'STAGE_SEMANTIC_ID' => 'S'
            ],
            'select' => ['OPPORTUNITY']
        ])->fetchAll();

        if (empty($deals)) return 0;

        $total = array_sum(array_column($deals, 'OPPORTUNITY'));
        return round($total / count($deals), 0);
    }

    private static function getConversionRate($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) return 0;

        $totalDeals = DealTable::getCount([
            '>=DATE_CREATE' => $startDate,
            '<=DATE_CREATE' => $endDate
        ]);

        $wonDeals = DealTable::getCount([
            '>=CLOSEDATE' => $startDate,
            '<=CLOSEDATE' => $endDate,
            'STAGE_SEMANTIC_ID' => 'S'
        ]);

        return $totalDeals > 0 ? round(($wonDeals / $totalDeals) * 100, 1) : 0;
    }

    private static function getTopManagers($startDate, $endDate, $limit = 5)
    {
        $managers = CrmHelper::getSalesManagers();
        $results = [];

        foreach ($managers as $manager) {
            $sum = CrmHelper::getUserDealsSum($manager['ID'], $startDate, $endDate);
            $results[] = [
                'id' => $manager['ID'],
                'name' => $manager['NAME'],
                'sum' => $sum,
                'fact' => $sum  // Добавляем поле fact для совместимости с дашбордом
            ];
        }

        // Сортируем по сумме продаж
        usort($results, function($a, $b) {
            return $b['sum'] <=> $a['sum'];
        });

        return array_slice($results, 0, $limit);
    }

    // Экспорт остальных типов отчетов
    private static function exportCombined($data, $format)
    {
        if ($format === 'xlsx' && class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            return self::exportCombinedXlsx($data);
        } else {
            return self::exportCombinedCsv($data);
        }
    }

    private static function exportFunnel($data, $format)
    {
        if ($format === 'xlsx' && class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
            return self::exportFunnelXlsx($data);
        } else {
            return self::exportFunnelCsv($data);
        }
    }

    /**
     * Экспорт комбинированного отчета в XLSX
     */
    private static function exportCombinedXlsx($data)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Комбинированный отчет');

        // Заголовки
        $sheet->setCellValue('A1', 'Комбинированный отчет продаж');
        $sheet->setCellValue('A2', 'Период: ' . $data['period']['start'] . ' - ' . $data['period']['end']);

        $row = 4;
        $sheet->setCellValue('A' . $row, 'Период');
        $sheet->setCellValue('B' . $row, 'Менеджер / Сделка');
        $sheet->setCellValue('C' . $row, 'План / Дата');
        $sheet->setCellValue('D' . $row, 'Факт / Сумма');
        $sheet->setCellValue('E' . $row, 'Процент / Стадия');

        $row++;

        // Данные по периодам
        foreach ($data['data'] as $period) {
            foreach ($period['managers'] as $manager) {
                $sheet->setCellValue('A' . $row, $period['period']);
                $sheet->setCellValue('B' . $row, $manager['name']);
                $sheet->setCellValue('C' . $row, $manager['plan']);
                $sheet->setCellValue('D' . $row, $manager['fact']);
                $sheet->setCellValue('E' . $row, $manager['percent'] . '%');
                $row++;

                // Добавляем детальную информацию о сделках для этого менеджера
                $deals = self::getManagerDealsDetails($manager['id'], $period['start'], $period['end']);
                if (!empty($deals)) {
                    foreach ($deals as $deal) {
                        $row++;
                        $sheet->setCellValue('A' . $row, '');
                        $sheet->setCellValue('B' . $row, '  → ' . $deal['title']);
                        $sheet->setCellValue('C' . $row, $deal['date']);
                        $sheet->setCellValue('D' . $row, $deal['sum']);
                        $sheet->setCellValue('E' . $row, $deal['stage']);
                    }
                    $row++; // Пустая строка после сделок
                }
            }
        }

        // Итоги
        $row += 2;
        $sheet->setCellValue('A' . $row, 'ИТОГО');
        $sheet->setCellValue('C' . $row, $data['totals']['plan']);
        $sheet->setCellValue('D' . $row, $data['totals']['fact']);
        $sheet->setCellValue('E' . $row, $data['totals']['percent'] . '%');

        // Отправка файла
        $fileName = 'combined_report_' . date('Y-m-d_H-i-s') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Экспорт комбинированного отчета в CSV
     */
    private static function exportCombinedCsv($data)
    {
        $fileName = 'combined_report_' . date('Y-m-d_H-i-s') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');

        // BOM для корректного отображения в Excel
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');

        // Заголовок
        fputcsv($output, ['Комбинированный отчет продаж'], ';');
        fputcsv($output, ['Период', $data['period']['start'] . ' - ' . $data['period']['end']], ';');
        fputcsv($output, [], ';');

        // Заголовки колонок
        fputcsv($output, ['Период', 'Менеджер / Сделка', 'План / Дата', 'Факт / Сумма', 'Процент / Стадия'], ';');

        // Данные
        foreach ($data['data'] as $period) {
            foreach ($period['managers'] as $manager) {
                fputcsv($output, [
                    $period['period'],
                    $manager['name'],
                    $manager['plan'],
                    $manager['fact'],
                    $manager['percent'] . '%'
                ], ';');

                // Добавляем детальную информацию о сделках
                $deals = self::getManagerDealsDetails($manager['id'], $period['start'], $period['end']);
                if (!empty($deals)) {
                    foreach ($deals as $deal) {
                        fputcsv($output, [
                            '',
                            '  → ' . $deal['title'],
                            $deal['date'],
                            $deal['sum'],
                            $deal['stage']
                        ], ';');
                    }
                    fputcsv($output, ['', '', '', '', ''], ';'); // Пустая строка после сделок
                }
            }
        }

        // Итоги
        fputcsv($output, [], ';');
        fputcsv($output, ['ИТОГО', '', $data['totals']['plan'], $data['totals']['fact'], $data['totals']['percent'] . '%'], ';');

        fclose($output);
        exit();
    }

    /**
     * Экспорт воронки продаж в XLSX
     */
    private static function exportFunnelXlsx($data)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Воронка продаж');

        // Заголовки
        $sheet->setCellValue('A1', 'Воронка продаж');

        $row = 3;
        $sheet->setCellValue('A' . $row, 'Стадия');
        $sheet->setCellValue('B' . $row, 'Количество');
        $sheet->setCellValue('C' . $row, 'Сумма');
        $sheet->setCellValue('D' . $row, 'Конверсия');

        $row++;

        // Данные по стадиям
        if (isset($data['stages'])) {
            foreach ($data['stages'] as $stage) {
                $sheet->setCellValue('A' . $row, $stage['name'] ?? '');
                $sheet->setCellValue('B' . $row, $stage['count'] ?? 0);
                $sheet->setCellValue('C' . $row, $stage['sum'] ?? 0);
                $sheet->setCellValue('D' . $row, ($stage['conversion'] ?? 0) . '%');
                $row++;
            }
        }

        // Итоги
        if (isset($data['totals'])) {
            $row += 2;
            $sheet->setCellValue('A' . $row, 'ИТОГО');
            $sheet->setCellValue('B' . $row, $data['totals']['count']);
            $sheet->setCellValue('C' . $row, $data['totals']['sum']);
        }

        // Отправка файла
        $fileName = 'funnel_report_' . date('Y-m-d_H-i-s') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Экспорт воронки продаж в CSV
     */
    private static function exportFunnelCsv($data)
    {
        $fileName = 'funnel_report_' . date('Y-m-d_H-i-s') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');

        // BOM для корректного отображения в Excel
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');

        // Заголовок
        fputcsv($output, ['Воронка продаж'], ';');
        fputcsv($output, [], ';');

        // Заголовки колонок
        fputcsv($output, ['Стадия', 'Количество', 'Сумма', 'Конверсия'], ';');

        // Данные
        if (isset($data['stages'])) {
            foreach ($data['stages'] as $stage) {
                fputcsv($output, [
                    $stage['name'] ?? '',
                    $stage['count'] ?? 0,
                    $stage['sum'] ?? 0,
                    ($stage['conversion'] ?? 0) . '%'
                ], ';');
            }
        }

        // Итоги
        if (isset($data['totals'])) {
            fputcsv($output, [], ';');
            fputcsv($output, ['ИТОГО', $data['totals']['count'], $data['totals']['sum'], ''], ';');
        }

        fclose($output);
        exit();
    }

    /**
     * Получить детальную информацию о сделках менеджера за период
     */
    private static function getManagerDealsDetails($userId, $startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        $startDateObj = DateHelper::createFromString($startDate);
        $endDateObj = DateHelper::createFromString($endDate);

        $filter = [
            'ASSIGNED_BY_ID' => $userId,
            '>=DATE_CREATE' => $startDateObj,
            '<=DATE_CREATE' => $endDateObj,
            '>UF_CRM_1757843066715' => 0 // Только сделки с валовой прибылью
        ];

        $deals = DealTable::getList([
            'filter' => $filter,
            'select' => [
                'ID',
                'TITLE',
                'DATE_CREATE',
                'UF_CRM_1757843066715',
                'STAGE_ID',
                'OPPORTUNITY'
            ],
            'order' => ['DATE_CREATE' => 'DESC']
        ])->fetchAll();

        $result = [];
        foreach ($deals as $deal) {
            $result[] = [
                'title' => $deal['TITLE'] ?: 'Сделка #' . $deal['ID'],
                'date' => $deal['DATE_CREATE']->format('d.m.Y'),
                'sum' => number_format($deal['UF_CRM_1757843066715'], 0, ',', ' ') . '₽',
                'stage' => self::getStageTitle($deal['STAGE_ID'])
            ];
        }

        return $result;
    }

    /**
     * Получить название стадии по ID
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
            'LOSE' => 'Закрыто и не реализовано'
        ];

        return $stageNames[$stageId] ?? $stageId;
    }
}