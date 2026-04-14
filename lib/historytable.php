<?php

namespace Sales\Progress;

use Bitrix\Main\Entity;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Loader;

class HistoryTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'b_sales_progress_history';
    }

    public static function getMap()
    {
        return [
            'ID' => [
                'data_type' => 'integer',
                'primary' => true,
                'autocomplete' => true
            ],
            'USER_ID' => [
                'data_type' => 'integer',
                'required' => true
            ],
            'DATE_SNAPSHOT' => [
                'data_type' => 'date',
                'required' => true
            ],
            'MONTH_STR' => [
                'data_type' => 'string',
                'required' => true
            ],
            'PLAN_AMOUNT' => [
                'data_type' => 'float',
                'default_value' => 0
            ],
            'FACT_AMOUNT' => [
                'data_type' => 'float',
                'default_value' => 0
            ],
            'PERCENT_COMPLETE' => [
                'data_type' => 'float',
                'default_value' => 0
            ],
            'DEALS_COUNT' => [
                'data_type' => 'integer',
                'default_value' => 0
            ],
            'DATE_CREATE' => [
                'data_type' => 'datetime'
            ]
        ];
    }

    // Сохранить текущую статистику пользователя
    public static function saveUserStats($userId, $month = null)
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        $today = date('Y-m-d');

        // Получаем план
        $plan = PlansTable::getUserPlan($userId, $month);

        // Считаем факт
        $fact = CrmHelper::getUserDealsSum($userId);

        // Считаем количество сделок
        $dealsCount = CrmHelper::getUserDealsCount($userId);

        // Считаем процент
        $percent = $plan > 0 ? round(($fact / $plan) * 100, 2) : 0;

        // Проверяем есть ли уже запись на сегодня
        $existing = self::getList([
            'filter' => [
                'USER_ID' => $userId,
                'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($today, 'Y-m-d')
            ],
            'select' => ['ID'],
            'limit' => 1
        ])->fetch();

        $data = [
            'USER_ID' => $userId,
            'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($today, 'Y-m-d'),
            'MONTH_STR' => $month,
            'PLAN_AMOUNT' => $plan,
            'FACT_AMOUNT' => $fact,
            'PERCENT_COMPLETE' => $percent,
            'DEALS_COUNT' => $dealsCount
        ];

        if ($existing) {
            // Обновляем существующую запись
            return self::update($existing['ID'], $data);
        } else {
            // Создаем новую запись
            return self::add($data);
        }
    }

    // Получить актуальную статистику из истории
    public static function getUserCurrentStats($userId, $month = null)
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        $result = self::getList([
            'filter' => [
                'USER_ID' => $userId,
                'MONTH_STR' => $month
            ],
            'select' => ['PLAN_AMOUNT', 'FACT_AMOUNT', 'PERCENT_COMPLETE', 'DEALS_COUNT'],
            'order' => ['DATE_SNAPSHOT' => 'DESC'],
            'limit' => 1
        ])->fetch();

        if ($result) {
            return [
                'plan' => floatval($result['PLAN_AMOUNT']),
                'current' => floatval($result['FACT_AMOUNT']),
                'percent' => floatval($result['PERCENT_COMPLETE']),
                'deals_count' => intval($result['DEALS_COUNT'])
            ];
        }

        return [
            'plan' => 0,
            'current' => 0,
            'percent' => 0,
            'deals_count' => 0
        ];
    }

    // Сохранить статистику всех активных пользователей
    public static function saveAllUsersStats($month = null)
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        // Получаем всех менеджеров
        $managers = CrmHelper::getSalesManagers();

        foreach ($managers as $manager) {
            self::saveUserStats($manager['ID'], $month);
        }

        // Сохраняем общую статистику компании (USER_ID = 0)
        self::saveCompanyStats($month);

        return true;
    }

    // Сохранить общую статистику компании
    public static function saveCompanyStats($month = null)
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        $today = date('Y-m-d');

        // Получаем план компании
        $plan = PlansTable::getUserPlan(0, $month);

        // Считаем общий факт
        $fact = CrmHelper::getCompanyDealsSum();

        // Считаем общее количество сделок
        $dealsCount = CrmHelper::getCompanyDealsCount();

        // Считаем процент
        $percent = $plan > 0 ? round(($fact / $plan) * 100, 2) : 0;

        // Проверяем есть ли уже запись на сегодня
        $existing = self::getList([
            'filter' => [
                'USER_ID' => 0,
                'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($today, 'Y-m-d')
            ],
            'select' => ['ID'],
            'limit' => 1
        ])->fetch();

        $data = [
            'USER_ID' => 0,
            'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($today, 'Y-m-d'),
            'MONTH_STR' => $month,
            'PLAN_AMOUNT' => $plan,
            'FACT_AMOUNT' => $fact,
            'PERCENT_COMPLETE' => $percent,
            'DEALS_COUNT' => $dealsCount
        ];

        if ($existing) {
            return self::update($existing['ID'], $data);
        } else {
            return self::add($data);
        }
    }

    // Импортировать историческую статистику за период
    public static function importHistoricalData($startDate, $endDate, $saveByDay = true)
    {
        if (!Loader::includeModule('crm')) {
            return ['error' => 'CRM модуль не установлен'];
        }

        $imported = 0;
        $errors = [];

        // Конвертируем даты
        $start = DateHelper::createFromString($startDate . ' 00:00:00');
        $end = DateHelper::createFromString($endDate . ' 23:59:59');

        // Если сохраняем по дням
        if ($saveByDay) {
            $current = clone $start;
            while ($current <= $end) {
                $dayStart = clone $current;
                $dayStart->setTime(0, 0, 0);

                $dayEnd = clone $current;
                $dayEnd->setTime(23, 59, 59);

                // Получаем менеджеров
                $managers = CrmHelper::getSalesManagers();

                foreach ($managers as $manager) {
                    $result = self::saveHistoricalUserStats(
                        $manager['ID'],
                        $dayStart->format('Y-m-d'),
                        $dayStart,
                        $dayEnd
                    );
                    if ($result->isSuccess()) {
                        $imported++;
                    } else {
                        $errors[] = "Ошибка для менеджера {$manager['ID']} за {$dayStart->format('Y-m-d')}";
                    }
                }

                // Сохраняем общую статистику компании
                $result = self::saveHistoricalCompanyStats(
                    $dayStart->format('Y-m-d'),
                    $dayStart,
                    $dayEnd
                );
                if ($result->isSuccess()) {
                    $imported++;
                }

                // Переходим к следующему дню
                $current->add('+1 day');
            }
        } else {
            // Сохраняем агрегированно за весь период
            $managers = CrmHelper::getSalesManagers();

            foreach ($managers as $manager) {
                // Группируем по месяцам
                $monthStart = clone $start;
                while ($monthStart <= $end) {
                    $monthEnd = clone $monthStart;
                    $monthEnd->setDate($monthEnd->format('Y'), $monthEnd->format('n') + 1, 1);
                    $monthEnd->add('-1 day');
                    $monthEnd->setTime(23, 59, 59);

                    if ($monthEnd > $end) {
                        $monthEnd = clone $end;
                    }

                    $result = self::saveHistoricalUserStats(
                        $manager['ID'],
                        $monthEnd->format('Y-m-d'),
                        $monthStart,
                        $monthEnd
                    );

                    if ($result->isSuccess()) {
                        $imported++;
                    }

                    // Переходим к следующему месяцу
                    $monthStart->setDate($monthStart->format('Y'), $monthStart->format('n') + 1, 1);
                    $monthStart->setTime(0, 0, 0);
                }
            }
        }

        return [
            'imported' => $imported,
            'errors' => $errors
        ];
    }

    // Сохранить историческую статистику пользователя
    protected static function saveHistoricalUserStats($userId, $snapshotDate, $startDate, $endDate)
    {
        $month = DateHelper::createFromString($snapshotDate)->format('Y-m-01');

        // Получаем план на месяц
        $plan = PlansTable::getUserPlan($userId, $month);

        // Считаем факт за период
        $fact = CrmHelper::getUserDealsSum($userId, $startDate, $endDate);

        // Считаем количество сделок за период
        $dealsCount = CrmHelper::getUserDealsCount($userId, $startDate, $endDate);

        // Считаем процент
        $percent = $plan > 0 ? round(($fact / $plan) * 100, 2) : 0;

        // Проверяем есть ли уже запись
        $existing = self::getList([
            'filter' => [
                'USER_ID' => $userId,
                'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($snapshotDate, 'Y-m-d')
            ],
            'select' => ['ID'],
            'limit' => 1
        ])->fetch();

        $data = [
            'USER_ID' => $userId,
            'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($snapshotDate, 'Y-m-d'),
            'MONTH_STR' => $month,
            'PLAN_AMOUNT' => $plan,
            'FACT_AMOUNT' => $fact,
            'PERCENT_COMPLETE' => $percent,
            'DEALS_COUNT' => $dealsCount
        ];

        if ($existing) {
            return self::update($existing['ID'], $data);
        } else {
            return self::add($data);
        }
    }

    // Сохранить историческую статистику компании
    protected static function saveHistoricalCompanyStats($snapshotDate, $startDate, $endDate)
    {
        $month = DateHelper::createFromString($snapshotDate)->format('Y-m-01');

        // Получаем план компании
        $plan = PlansTable::getUserPlan(0, $month);

        // Считаем общий факт за период
        $fact = CrmHelper::getCompanyDealsSum($startDate, $endDate);

        // Считаем общее количество сделок
        $dealsCount = CrmHelper::getCompanyDealsCount($startDate, $endDate);

        // Считаем процент
        $percent = $plan > 0 ? round(($fact / $plan) * 100, 2) : 0;

        // Проверяем есть ли уже запись
        $existing = self::getList([
            'filter' => [
                'USER_ID' => 0,
                'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($snapshotDate, 'Y-m-d')
            ],
            'select' => ['ID'],
            'limit' => 1
        ])->fetch();

        $data = [
            'USER_ID' => 0,
            'DATE_SNAPSHOT' => new \Bitrix\Main\Type\Date($snapshotDate, 'Y-m-d'),
            'MONTH_STR' => $month,
            'PLAN_AMOUNT' => $plan,
            'FACT_AMOUNT' => $fact,
            'PERCENT_COMPLETE' => $percent,
            'DEALS_COUNT' => $dealsCount
        ];

        if ($existing) {
            return self::update($existing['ID'], $data);
        } else {
            return self::add($data);
        }
    }
}
?>