<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;

/**
 * Класс для аналитики лидов с учетом телефонии
 */
class LeadsAnalytics
{
    /**
     * Получить динамику лидов по месяцам
     */
    public static function getLeadsTrendByMonth($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        // Правильное преобразование дат с учетом времени
        if (is_string($startDate)) {
            $startDateObj = new DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        } else {
            $startDateObj = clone $startDate;
            $startDateObj->setTime(0, 0, 0);
        }

        if (is_string($endDate)) {
            $endDateObj = new DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');
        } else {
            $endDateObj = clone $endDate;
            $endDateObj->setTime(23, 59, 59);
        }

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => [
                '>=DATE_CREATE' => $startDateObj,
                '<=DATE_CREATE' => $endDateObj
            ],
            'select' => ['ID', 'DATE_CREATE'],
            'order' => ['DATE_CREATE' => 'ASC']
        ])->fetchAll();

        // Группируем по месяцам
        $grouped = [];
        foreach ($leads as $lead) {
            $monthKey = $lead['DATE_CREATE']->format('Y-m');
            if (!isset($grouped[$monthKey])) {
                $grouped[$monthKey] = 0;
            }
            $grouped[$monthKey]++;
        }

        $result = [];
        foreach ($grouped as $month => $count) {
            $result[] = [
                'month' => $month,
                'leads_count' => $count
            ];
        }

        return $result;
    }

    /**
     * Получить статистику по менеджерам (кто как работает)
     */
    public static function getManagersStats($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        // Правильное преобразование дат с учетом времени
        if (is_string($startDate)) {
            $startDateObj = new DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        } else {
            $startDateObj = clone $startDate;
            $startDateObj->setTime(0, 0, 0);
        }

        if (is_string($endDate)) {
            $endDateObj = new DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');
        } else {
            $endDateObj = clone $endDate;
            $endDateObj->setTime(23, 59, 59);
        }

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => [
                '>=DATE_CREATE' => $startDateObj,
                '<=DATE_CREATE' => $endDateObj
            ],
            'select' => ['ID', 'ASSIGNED_BY_ID', 'STATUS_SEMANTIC_ID'],
            'runtime' => [
                new \Bitrix\Main\Entity\ReferenceField(
                    'USER',
                    '\Bitrix\Main\User',
                    ['=this.ASSIGNED_BY_ID' => 'ref.ID']
                )
            ]
        ])->fetchAll();

        // Группируем по менеджерам
        $stats = [];
        foreach ($leads as $lead) {
            $userId = $lead['ASSIGNED_BY_ID'];
            if (!isset($stats[$userId])) {
                $userName = self::getUserName($userId);
                $stats[$userId] = [
                    'user_id' => $userId,
                    'user_name' => $userName,
                    'assigned_leads' => 0,
                    'in_progress' => 0,
                    'successful' => 0,
                    'failed' => 0,
                    'conversion' => 0
                ];
            }

            $stats[$userId]['assigned_leads']++;

            if ($lead['STATUS_SEMANTIC_ID'] == 'P') {
                $stats[$userId]['in_progress']++;
            } elseif ($lead['STATUS_SEMANTIC_ID'] == 'S') {
                $stats[$userId]['successful']++;
            } else {
                $stats[$userId]['failed']++;
            }
        }

        // Рассчитываем конверсию
        foreach ($stats as &$stat) {
            if ($stat['assigned_leads'] > 0) {
                $stat['conversion'] = round(($stat['successful'] / $stat['assigned_leads']) * 100, 1);
            }
        }

        // Сортируем по количеству лидов
        usort($stats, function($a, $b) {
            return $b['assigned_leads'] <=> $a['assigned_leads'];
        });

        return $stats;
    }

    /**
     * Получить рейтинг отказных стадий
     */
    public static function getFailedStagesStats($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        // Правильное преобразование дат с учетом времени
        if (is_string($startDate)) {
            $startDateObj = new DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        } else {
            $startDateObj = clone $startDate;
            $startDateObj->setTime(0, 0, 0);
        }

        if (is_string($endDate)) {
            $endDateObj = new DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');
        } else {
            $endDateObj = clone $endDate;
            $endDateObj->setTime(23, 59, 59);
        }

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => [
                '>=DATE_CREATE' => $startDateObj,
                '<=DATE_CREATE' => $endDateObj,
                'STATUS_SEMANTIC_ID' => 'F' // Только провальные
            ],
            'select' => ['ID', 'STATUS_ID'],
            'runtime' => [
                new \Bitrix\Main\Entity\ReferenceField(
                    'STATUS',
                    '\Bitrix\Crm\StatusTable',
                    ['=this.STATUS_ID' => 'ref.STATUS_ID', '=ref.ENTITY_ID' => ['?', 'STATUS']]
                )
            ]
        ])->fetchAll();

        // Группируем по стадиям
        $stages = [];
        foreach ($leads as $lead) {
            $statusId = $lead['STATUS_ID'];
            $statusName = self::getStatusName($statusId);

            if (!isset($stages[$statusName])) {
                $stages[$statusName] = 0;
            }
            $stages[$statusName]++;
        }

        $result = [];
        foreach ($stages as $name => $count) {
            $result[] = [
                'stage_name' => $name,
                'leads_count' => $count
            ];
        }

        // Сортируем по количеству
        usort($result, function($a, $b) {
            return $b['leads_count'] <=> $a['leads_count'];
        });

        return array_slice($result, 0, 1000);
    }

    /**
     * Получить статистику по источникам лидов
     */
    public static function getSourcesStats($startDate, $endDate)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        // Правильное преобразование дат с учетом времени
        if (is_string($startDate)) {
            $startDateObj = new DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        } else {
            $startDateObj = clone $startDate;
            $startDateObj->setTime(0, 0, 0);
        }

        if (is_string($endDate)) {
            $endDateObj = new DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');
        } else {
            $endDateObj = clone $endDate;
            $endDateObj->setTime(23, 59, 59);
        }

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => [
                '>=DATE_CREATE' => $startDateObj,
                '<=DATE_CREATE' => $endDateObj
            ],
            'select' => ['ID', 'SOURCE_ID']
        ])->fetchAll();

        // Группируем по источникам
        $sources = [];
        foreach ($leads as $lead) {
            $sourceId = $lead['SOURCE_ID'];
            $sourceName = self::getSourceName($sourceId);

            if (!isset($sources[$sourceName])) {
                $sources[$sourceName] = 0;
            }
            $sources[$sourceName]++;
        }

        $result = [];
        foreach ($sources as $name => $count) {
            $result[] = [
                'source_name' => $name,
                'leads_count' => $count
            ];
        }

        // Сортируем по количеству
        usort($result, function($a, $b) {
            return $b['leads_count'] <=> $a['leads_count'];
        });

        return $result;
    }

    /**
     * Получить детализированный список лидов
     */
    public static function getLeadsDetails($startDate, $endDate, $limit = 50000, $includeTelephony = false)
    {
        if (!Loader::includeModule('crm')) {
            return [];
        }

        // Если запрошена телефония и таблица доступна, используем SQL
        if ($includeTelephony && TelephonyHelper::isTelephonyAvailable()) {
            return self::getLeadsDetailsWithTelephony($startDate, $endDate, $limit);
        }

        // Иначе стандартный запрос через ORM
        // Правильное преобразование дат с учетом времени
        if (is_string($startDate)) {
            $startDateObj = new DateTime($startDate . ' 00:00:00', 'Y-m-d H:i:s');
        } else {
            $startDateObj = clone $startDate;
            $startDateObj->setTime(0, 0, 0);
        }

        if (is_string($endDate)) {
            $endDateObj = new DateTime($endDate . ' 23:59:59', 'Y-m-d H:i:s');
        } else {
            $endDateObj = clone $endDate;
            $endDateObj->setTime(23, 59, 59);
        }

        $leads = \Bitrix\Crm\LeadTable::getList([
            'filter' => [
                '>=DATE_CREATE' => $startDateObj,
                '<=DATE_CREATE' => $endDateObj
            ],
            'select' => [
                'ID',
                'TITLE',
                'ASSIGNED_BY_ID',
                'DATE_CREATE',
                'DATE_CLOSED',
                'STATUS_ID',
                'UTM_SOURCE',
                'UTM_CAMPAIGN'
            ],
            'order' => ['DATE_CREATE' => 'DESC'],
            'limit' => $limit
        ])->fetchAll();

        $result = [];
        foreach ($leads as $lead) {
            $result[] = [
                'id' => $lead['ID'],
                'assigned_by_name' => self::getUserName($lead['ASSIGNED_BY_ID']),
                'date_create' => $lead['DATE_CREATE']->format('d.m.Y H:i'),
                'date_closed' => $lead['DATE_CLOSED'] ? $lead['DATE_CLOSED']->format('d.m.Y H:i') : 'N/A',
                'status_name' => self::getStatusName($lead['STATUS_ID']),
                'utm_source' => $lead['UTM_SOURCE'] ?? 'N/A',
                'utm_campaign' => $lead['UTM_CAMPAIGN'] ?? 'N/A',
                'lead_url' => 'https://yourdomain.bitrix24.ru/crm/lead/details/' . $lead['ID'] . '/'
            ];
        }

        return $result;
    }

    /**
     * Получить детализированный список лидов с телефонией (SQL)
     */
    private static function getLeadsDetailsWithTelephony($startDate, $endDate, $limit)
    {
        $leads = TelephonyHelper::getLeadsWithCalls($startDate, $endDate, $limit);

        $result = [];
        foreach ($leads as $lead) {
            $result[] = [
                'id' => $lead['lead_id'],
                'assigned_by_name' => self::getUserName($lead['ASSIGNED_BY_ID']),
                'date_create' => date('d.m.Y H:i', strtotime($lead['date_create'])),
                'date_closed' => $lead['date_closed'] ? date('d.m.Y H:i', strtotime($lead['date_closed'])) : 'N/A',
                'status_name' => self::getStatusName($lead['STATUS_ID']),
                'utm_source' => $lead['utm_source'] ?? 'N/A',
                'utm_campaign' => $lead['utm_campaign'] ?? 'N/A',
                'lead_url' => 'https://yourdomain.bitrix24.ru/crm/lead/details/' . $lead['lead_id'] . '/',
                // Данные телефонии
                'incoming_call_datetime' => $lead['incoming_call_datetime'] ?? null,
                'incoming_call_duration' => $lead['incoming_call_duration'] ?? 0,
                'minutes_to_first_incoming_call' => $lead['minutes_to_first_incoming_call'] ?? null,
                'outgoing_call_datetime' => $lead['outgoing_call_datetime'] ?? null,
                'outgoing_call_duration' => $lead['outgoing_call_duration'] ?? 0,
                'minutes_to_first_outgoing_call' => $lead['minutes_to_first_outgoing_call'] ?? null
            ];
        }

        return $result;
    }

    /**
     * Получить полную аналитику для дашборда
     */
    public static function getDashboardAnalytics($startDate, $endDate, $includeTelephony = false)
    {
        $analytics = [
            'trends' => self::getLeadsTrendByMonth($startDate, $endDate),
            'managers' => self::getManagersStats($startDate, $endDate),
            'failed_stages' => self::getFailedStagesStats($startDate, $endDate),
            'sources' => self::getSourcesStats($startDate, $endDate),
            'details' => self::getLeadsDetails($startDate, $endDate, 50000, $includeTelephony)
        ];

        // Добавляем статистику телефонии если запрошена
        if ($includeTelephony && TelephonyHelper::isTelephonyAvailable()) {
            $analytics['telephony'] = [
                'response_time_stats' => TelephonyHelper::getResponseTimeStats($startDate, $endDate),
                'managers_call_stats' => TelephonyHelper::getManagersCallStats($startDate, $endDate)
            ];
        }

        return $analytics;
    }

    /**
     * Вспомогательный метод: получить имя пользователя
     */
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

    /**
     * Вспомогательный метод: получить название статуса
     */
    public static function getStatusName($statusId)
    {
        static $cache = [];

        if (!isset($cache[$statusId])) {
            if (Loader::includeModule('crm')) {
                $status = \Bitrix\Crm\StatusTable::getList([
                    'filter' => [
                        'STATUS_ID' => $statusId,
                        'ENTITY_ID' => 'STATUS'
                    ],
                    'select' => ['NAME']
                ])->fetch();

                $cache[$statusId] = $status ? $status['NAME'] : $statusId;
            } else {
                $cache[$statusId] = $statusId;
            }
        }

        return $cache[$statusId];
    }

    /**
     * Вспомогательный метод: получить название источника
     */
    private static function getSourceName($sourceId)
    {
        static $cache = [];

        if (!isset($cache[$sourceId])) {
            if (Loader::includeModule('crm')) {
                $source = \Bitrix\Crm\StatusTable::getList([
                    'filter' => [
                        'STATUS_ID' => $sourceId,
                        'ENTITY_ID' => 'SOURCE'
                    ],
                    'select' => ['NAME']
                ])->fetch();

                $cache[$sourceId] = $source ? $source['NAME'] : 'Не указан';
            } else {
                $cache[$sourceId] = 'Не указан';
            }
        }

        return $cache[$sourceId];
    }
}
