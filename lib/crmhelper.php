<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;
use Bitrix\Crm\DealTable;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;

class CrmHelper
{
    public static function getSalesManagers()
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        $managers = [];

        try {
            $dealUsers = DealTable::getList([
                'select' => ['ASSIGNED_BY_ID'],
                'group' => ['ASSIGNED_BY_ID'],
                'filter' => [
                    '>ASSIGNED_BY_ID' => 0
                ]
            ])->fetchAll();

            $userIds = array_column($dealUsers, 'ASSIGNED_BY_ID');

            if (!empty($userIds)) {
                $users = UserTable::getList([
                    'filter' => [
                        'ID' => $userIds,
                        'ACTIVE' => 'Y'
                    ],
                    'select' => ['ID', 'NAME', 'LAST_NAME', 'EMAIL']
                ])->fetchAll();

                foreach ($users as $user) {
                    $managers[] = [
                        'ID' => $user['ID'],
                        'NAME' => trim($user['NAME'] . ' ' . $user['LAST_NAME']),
                        'EMAIL' => $user['EMAIL']
                    ];
                }
            }
        } catch (\Exception $e) {
            // В случае ошибки возвращаем пустой массив
        }

        return $managers;
    }

    public static function getUserDealsSum($userId, $startDate = null, $endDate = null)
    {
        if (!Loader::includeModule('crm')) {
            return 0;
        }

        try {
            if (!$startDate) {
                $startDate = new DateTime();
                $startDate->setDate(date('Y'), date('n'), 1);
                $startDate->setTime(0, 0, 0);
            }

            if (!$endDate) {
                $endDate = new DateTime();
                $endDate->setDate(date('Y'), date('n') + 1, 1);
                $endDate->setTime(0, 0, 0);
                $endDate->add('-1 day');
            }

            // Отключаем кеш для отладки - включить позже
            // $cache = \Bitrix\Main\Data\Cache::createInstance();
            // $cacheTime = 30; // 30 секунд
            // $cacheId = 'user_deals_sum_' . $userId . '_' . $startDate->format('Y-m-d') . '_' . $endDate->format('Y-m-d');
            // $cacheDir = '/sales_progress/deals/';

            // if ($cache->initCache($cacheTime, $cacheId, $cacheDir)) {
            //     return $cache->getVars()['sum'];
            // }

            $filter = [
                'ASSIGNED_BY_ID' => intval($userId),
                '>=CLOSEDATE' => $startDate,
                '<=CLOSEDATE' => $endDate,
                'STAGE_SEMANTIC_ID' => 'S'
            ];

            $totalSum = 0;
            $deals = DealTable::getList([
                'filter' => $filter,
                'select' => ['UF_CRM_1757843066715'],
                // Кеш отключен для отладки
            ]);

            while ($deal = $deals->fetch()) {
                $totalSum += floatval($deal['UF_CRM_1757843066715']);
            }

            // Логирование для отладки
            // AddMessage2Log("CrmHelper - Sum: $totalSum, Time: " . date('H:i:s'), "sales_progress");

            return $totalSum;
        } catch (\Exception $e) {
            return 0;
        }
    }

    public static function getCompanyDealsSum($startDate = null, $endDate = null, $month = null)
    {
        if (!Loader::includeModule('crm')) {
            return 0;
        }

        try {
            if (!$startDate) {
                $startDate = new DateTime();
                $startDate->setDate(date('Y'), date('n'), 1);
                $startDate->setTime(0, 0, 0);
            }

            if (!$endDate) {
                $endDate = new DateTime();
                $endDate->setDate(date('Y'), date('n') + 1, 1);
                $endDate->setTime(0, 0, 0);
                $endDate->add('-1 day');
            }

            if (!$month) {
                $month = date('Y-m-01');
            }

            // Получаем список пользователей, которых нужно исключить из расчетов
            $excludedUsers = self::getExcludedUsers($month);

            // Кеширование результата на 5 минут
            $cache = \Bitrix\Main\Data\Cache::createInstance();
            $cacheTime = 300; // 5 минут
            $cacheId = 'company_deals_sum_' . $startDate->format('Y-m-d') . '_' . $endDate->format('Y-m-d') . '_' . md5(serialize($excludedUsers));
            $cacheDir = '/sales_progress/deals/';

            if ($cache->initCache($cacheTime, $cacheId, $cacheDir)) {
                return $cache->getVars()['sum'];
            }

            $filter = [
                '>=CLOSEDATE' => $startDate,
                '<=CLOSEDATE' => $endDate,
                'STAGE_SEMANTIC_ID' => 'S'
            ];

            // Исключаем пользователей с флагом EXCLUDE_FROM_CALCULATIONS
            if (!empty($excludedUsers)) {
                $filter['!ASSIGNED_BY_ID'] = $excludedUsers;
            }

            $totalSum = 0;
            $deals = DealTable::getList([
                'filter' => $filter,
                'select' => ['UF_CRM_1757843066715'],
            ]);

            while ($deal = $deals->fetch()) {
                $totalSum += floatval($deal['UF_CRM_1757843066715']);
            }

            // Сохраняем в кеш
            $cache->startDataCache();
            $cache->endDataCache(['sum' => $totalSum]);

            return $totalSum;
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Получить список ID пользователей, исключенных из расчетов
     */
    public static function getExcludedUsers($month = null)
    {
        if (!$month) {
            $month = date('Y-m-01');
        }

        try {
            $excluded = PlansTable::getList([
                'filter' => [
                    'MONTH_STR' => $month,
                    'EXCLUDE_FROM_CALCULATIONS' => 'Y'
                ],
                'select' => ['USER_ID']
            ])->fetchAll();

            return array_column($excluded, 'USER_ID');
        } catch (\Exception $e) {
            return [];
        }
    }

    // Получить количество сделок пользователя
    public static function getUserDealsCount($userId, $startDate = null, $endDate = null)
    {
        if (!Loader::includeModule('crm')) {
            return 0;
        }

        try {
            if (!$startDate) {
                $startDate = new DateTime();
                $startDate->setDate(date('Y'), date('n'), 1);
                $startDate->setTime(0, 0, 0);
            }

            if (!$endDate) {
                $endDate = new DateTime();
                $endDate->setDate(date('Y'), date('n') + 1, 1);
                $endDate->setTime(0, 0, 0);
                $endDate->add('-1 day');
            }

            $filter = [
                'ASSIGNED_BY_ID' => intval($userId),
                '>=CLOSEDATE' => $startDate,
                '<=CLOSEDATE' => $endDate,
                'STAGE_SEMANTIC_ID' => 'S'
            ];

            $count = DealTable::getCount($filter);
            return $count;
        } catch (\Exception $e) {
            return 0;
        }
    }

    // Получить общее количество сделок компании
    public static function getCompanyDealsCount($startDate = null, $endDate = null, $month = null)
    {
        if (!Loader::includeModule('crm')) {
            return 0;
        }

        try {
            if (!$startDate) {
                $startDate = new DateTime();
                $startDate->setDate(date('Y'), date('n'), 1);
                $startDate->setTime(0, 0, 0);
            }

            if (!$endDate) {
                $endDate = new DateTime();
                $endDate->setDate(date('Y'), date('n') + 1, 1);
                $endDate->setTime(0, 0, 0);
                $endDate->add('-1 day');
            }

            if (!$month) {
                $month = date('Y-m-01');
            }

            // Получаем список пользователей, которых нужно исключить из расчетов
            $excludedUsers = self::getExcludedUsers($month);

            $filter = [
                '>=CLOSEDATE' => $startDate,
                '<=CLOSEDATE' => $endDate,
                'STAGE_SEMANTIC_ID' => 'S'
            ];

            // Исключаем пользователей с флагом EXCLUDE_FROM_CALCULATIONS
            if (!empty($excludedUsers)) {
                $filter['!ASSIGNED_BY_ID'] = $excludedUsers;
            }

            $count = DealTable::getCount($filter);
            return $count;
        } catch (\Exception $e) {
            return 0;
        }
    }
}