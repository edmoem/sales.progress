<?php

namespace Sales\Progress;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;

/**
 * Класс для работы с данными телефонии Битрикс24
 * Использует прямые SQL запросы к таблице voximplant
 */
class TelephonyHelper
{
    /**
     * Получить данные о звонках для лидов
     *
     * @param array $leadIds Массив ID лидов
     * @return array Массив с данными о входящих и исходящих звонках
     */
    public static function getCallsDataForLeads($leadIds)
    {
        if (empty($leadIds)) {
            return [];
        }

        $connection = Application::getConnection();
        $sqlHelper = $connection->getSqlHelper();

        // Подготовка списка ID для SQL
        $leadIdsList = implode(',', array_map('intval', $leadIds));

        // Запрос для входящих звонков (INCOMING = '1')
        $sqlIncoming = "
            SELECT
                CRM_ENTITY_ID as crm_entity_id,
                CALL_START_DATE AS call_start_time,
                CALL_DURATION as call_duration,
                ROW_NUMBER() OVER (PARTITION BY CRM_ENTITY_ID ORDER BY CALL_START_DATE) AS rn
            FROM b_telephony_call
            WHERE CRM_ENTITY_TYPE = 'LEAD'
                AND INCOMING = '1'
                AND CALL_DURATION > 0
                AND CRM_ENTITY_ID IN ({$leadIdsList})
        ";

        // Запрос для исходящих звонков (INCOMING = '2')
        $sqlOutgoing = "
            SELECT
                CRM_ENTITY_ID as crm_entity_id,
                CALL_START_DATE AS call_start_time,
                CALL_DURATION as call_duration,
                ROW_NUMBER() OVER (PARTITION BY CRM_ENTITY_ID ORDER BY CALL_START_DATE) AS rn
            FROM b_telephony_call
            WHERE CRM_ENTITY_TYPE = 'LEAD'
                AND INCOMING = '2'
                AND CALL_DURATION > 0
                AND CRM_ENTITY_ID IN ({$leadIdsList})
        ";

        // Выполняем запросы
        $incomingResult = $connection->query($sqlIncoming);
        $outgoingResult = $connection->query($sqlOutgoing);

        // Собираем данные по входящим звонкам (только первый звонок)
        $incomingCalls = [];
        while ($row = $incomingResult->fetch()) {
            if ($row['rn'] == 1) { // Только первый звонок
                $incomingCalls[$row['crm_entity_id']] = [
                    'call_start_time' => $row['call_start_time'],
                    'call_duration' => $row['call_duration']
                ];
            }
        }

        // Собираем данные по исходящим звонкам (только первый звонок)
        $outgoingCalls = [];
        while ($row = $outgoingResult->fetch()) {
            if ($row['rn'] == 1) { // Только первый звонок
                $outgoingCalls[$row['crm_entity_id']] = [
                    'call_start_time' => $row['call_start_time'],
                    'call_duration' => $row['call_duration']
                ];
            }
        }

        return [
            'incoming' => $incomingCalls,
            'outgoing' => $outgoingCalls
        ];
    }

    /**
     * Получить полные данные о лидах со звонками
     *
     * @param string $startDate Дата начала периода
     * @param string $endDate Дата окончания периода
     * @param int $limit Лимит записей
     * @return array Массив лидов с данными о звонках
     */
    public static function getLeadsWithCalls($startDate, $endDate, $limit = 50000)
    {
        $connection = Application::getConnection();
        $sqlHelper = $connection->getSqlHelper();

        // Получаем название таблицы телефонии
        $telephonyTable = self::getTelephonyTableName();
        if (!$telephonyTable) {
            // Если таблица не найдена, возвращаем лиды без телефонии
            return self::getLeadsWithoutTelephony($startDate, $endDate, $limit);
        }

        // Экранируем даты
        $startDateEscaped = $sqlHelper->forSql($startDate);
        $endDateEscaped = $sqlHelper->forSql($endDate);

        // SQL запрос адаптированный под MySQL Битрикс
        $sql = "
            SELECT
                l.ID as lead_id,
                l.TITLE,
                l.DATE_CREATE as date_create,
                l.DATE_CLOSED as date_closed,
                l.STATUS_ID,
                l.ASSIGNED_BY_ID,
                l.SOURCE_ID,
                utm_source.VALUE as utm_source,
                utm_campaign.VALUE as utm_campaign,
                incoming.call_start_time AS incoming_call_datetime,
                incoming.call_duration AS incoming_call_duration,
                CASE
                    WHEN TIMESTAMPDIFF(SECOND, l.DATE_CREATE, incoming.call_start_time) < 60 THEN 0
                    ELSE FLOOR(TIMESTAMPDIFF(SECOND, l.DATE_CREATE, incoming.call_start_time) / 60)
                END AS minutes_to_first_incoming_call,
                outgoing.call_start_time AS outgoing_call_datetime,
                outgoing.call_duration AS outgoing_call_duration,
                CASE
                    WHEN TIMESTAMPDIFF(SECOND, l.DATE_CREATE, outgoing.call_start_time) < 60 THEN 0
                    ELSE FLOOR(TIMESTAMPDIFF(SECOND, l.DATE_CREATE, outgoing.call_start_time) / 60)
                END AS minutes_to_first_outgoing_call
            FROM b_crm_lead l
            LEFT JOIN b_crm_utm utm_source ON utm_source.ENTITY_TYPE_ID = 1 AND utm_source.ENTITY_ID = l.ID AND utm_source.CODE = 'UTM_SOURCE'
            LEFT JOIN b_crm_utm utm_campaign ON utm_campaign.ENTITY_TYPE_ID = 1 AND utm_campaign.ENTITY_ID = l.ID AND utm_campaign.CODE = 'UTM_CAMPAIGN'
            LEFT JOIN (
                SELECT t.*
                FROM (
                    SELECT
                        CRM_ENTITY_ID as crm_entity_id,
                        CALL_START_DATE as call_start_time,
                        CALL_DURATION as call_duration,
                        @rn := IF(@prev = CRM_ENTITY_ID, @rn + 1, 1) AS rn,
                        @prev := CRM_ENTITY_ID
                    FROM {$telephonyTable}
                    CROSS JOIN (SELECT @rn := 0, @prev := NULL) vars
                    WHERE CRM_ENTITY_TYPE = 'LEAD'
                        AND INCOMING = '1'
                        AND CALL_DURATION > 0
                    ORDER BY CRM_ENTITY_ID, CALL_START_DATE
                ) t
                WHERE t.rn = 1
            ) incoming ON l.ID = incoming.crm_entity_id
            LEFT JOIN (
                SELECT t.*
                FROM (
                    SELECT
                        CRM_ENTITY_ID as crm_entity_id,
                        CALL_START_DATE as call_start_time,
                        CALL_DURATION as call_duration,
                        @rn2 := IF(@prev2 = CRM_ENTITY_ID, @rn2 + 1, 1) AS rn,
                        @prev2 := CRM_ENTITY_ID
                    FROM {$telephonyTable}
                    CROSS JOIN (SELECT @rn2 := 0, @prev2 := NULL) vars
                    WHERE CRM_ENTITY_TYPE = 'LEAD'
                        AND INCOMING = '2'
                        AND CALL_DURATION > 0
                    ORDER BY CRM_ENTITY_ID, CALL_START_DATE
                ) t
                WHERE t.rn = 1
            ) outgoing ON l.ID = outgoing.crm_entity_id
            WHERE l.DATE_CREATE >= '{$startDateEscaped} 00:00:00'
                AND l.DATE_CREATE <= '{$endDateEscaped} 23:59:59'
            ORDER BY l.DATE_CREATE DESC
            LIMIT {$limit}
        ";

        $result = $connection->query($sql);

        $leads = [];
        while ($row = $result->fetch()) {
            $leads[] = $row;
        }

        return $leads;
    }

    /**
     * Получить лиды без данных телефонии (fallback)
     */
    private static function getLeadsWithoutTelephony($startDate, $endDate, $limit = 50000)
    {
        $connection = Application::getConnection();
        $sqlHelper = $connection->getSqlHelper();

        $startDateEscaped = $sqlHelper->forSql($startDate);
        $endDateEscaped = $sqlHelper->forSql($endDate);

        $sql = "
            SELECT
                l.ID as lead_id,
                l.TITLE,
                l.DATE_CREATE as date_create,
                l.DATE_CLOSED as date_closed,
                l.STATUS_ID,
                l.ASSIGNED_BY_ID,
                l.SOURCE_ID,
                utm_source.VALUE as utm_source,
                utm_campaign.VALUE as utm_campaign,
                NULL AS incoming_call_datetime,
                0 AS incoming_call_duration,
                NULL AS minutes_to_first_incoming_call,
                NULL AS outgoing_call_datetime,
                0 AS outgoing_call_duration,
                NULL AS minutes_to_first_outgoing_call
            FROM b_crm_lead l
            LEFT JOIN b_crm_utm utm_source ON utm_source.ENTITY_TYPE_ID = 1 AND utm_source.ENTITY_ID = l.ID AND utm_source.CODE = 'UTM_SOURCE'
            LEFT JOIN b_crm_utm utm_campaign ON utm_campaign.ENTITY_TYPE_ID = 1 AND utm_campaign.ENTITY_ID = l.ID AND utm_campaign.CODE = 'UTM_CAMPAIGN'
            WHERE l.DATE_CREATE >= '{$startDateEscaped} 00:00:00'
                AND l.DATE_CREATE <= '{$endDateEscaped} 23:59:59'
            ORDER BY l.DATE_CREATE DESC
            LIMIT {$limit}
        ";

        $result = $connection->query($sql);

        $leads = [];
        while ($row = $result->fetch()) {
            $leads[] = $row;
        }

        return $leads;
    }

    /**
     * Получить статистику по скорости обработки лидов
     *
     * @param string $startDate Дата начала периода
     * @param string $endDate Дата окончания периода
     * @return array Статистика по скорости ответа
     */
    public static function getResponseTimeStats($startDate, $endDate)
    {
        $leads = self::getLeadsWithCalls($startDate, $endDate);

        $stats = [
            'total_leads' => count($leads),
            'leads_with_incoming' => 0,
            'leads_with_outgoing' => 0,
            'avg_time_to_incoming' => 0,
            'avg_time_to_outgoing' => 0,
            'fast_response' => 0, // Ответ в течение 5 минут
            'medium_response' => 0, // Ответ 5-15 минут
            'slow_response' => 0, // Ответ > 15 минут
            'no_response' => 0 // Без ответа
        ];

        $incomingTimes = [];
        $outgoingTimes = [];

        foreach ($leads as $lead) {
            // Входящие звонки
            if (!empty($lead['incoming_call_datetime'])) {
                $stats['leads_with_incoming']++;
                $incomingTimes[] = $lead['minutes_to_first_incoming_call'];
            }

            // Исходящие звонки
            if (!empty($lead['outgoing_call_datetime'])) {
                $stats['leads_with_outgoing']++;
                $outgoingTimes[] = $lead['minutes_to_first_outgoing_call'];

                // Категории скорости ответа
                $minutes = $lead['minutes_to_first_outgoing_call'];
                if ($minutes <= 5) {
                    $stats['fast_response']++;
                } elseif ($minutes <= 15) {
                    $stats['medium_response']++;
                } else {
                    $stats['slow_response']++;
                }
            } else {
                $stats['no_response']++;
            }
        }

        // Средние значения
        if (!empty($incomingTimes)) {
            $stats['avg_time_to_incoming'] = round(array_sum($incomingTimes) / count($incomingTimes), 1);
        }

        if (!empty($outgoingTimes)) {
            $stats['avg_time_to_outgoing'] = round(array_sum($outgoingTimes) / count($outgoingTimes), 1);
        }

        return $stats;
    }

    /**
     * Получить статистику по менеджерам с учетом звонков
     *
     * @param string $startDate Дата начала периода
     * @param string $endDate Дата окончания периода
     * @return array Статистика по менеджерам
     */
    public static function getManagersCallStats($startDate, $endDate)
    {
        $leads = self::getLeadsWithCalls($startDate, $endDate);

        $managerStats = [];

        foreach ($leads as $lead) {
            $userId = $lead['ASSIGNED_BY_ID'];

            if (!isset($managerStats[$userId])) {
                $managerStats[$userId] = [
                    'user_id' => $userId,
                    'user_name' => self::getUserName($userId),
                    'total_leads' => 0,
                    'leads_with_incoming' => 0,
                    'leads_with_outgoing' => 0,
                    'fast_response' => 0,
                    'medium_response' => 0,
                    'slow_response' => 0,
                    'no_response' => 0,
                    'avg_response_time' => 0,
                    'total_incoming_duration' => 0,
                    'total_outgoing_duration' => 0
                ];
            }

            $managerStats[$userId]['total_leads']++;

            // Входящие звонки
            if (!empty($lead['incoming_call_datetime'])) {
                $managerStats[$userId]['leads_with_incoming']++;
                $managerStats[$userId]['total_incoming_duration'] += $lead['incoming_call_duration'];
            }

            // Исходящие звонки
            if (!empty($lead['outgoing_call_datetime'])) {
                $managerStats[$userId]['leads_with_outgoing']++;
                $managerStats[$userId]['total_outgoing_duration'] += $lead['outgoing_call_duration'];

                $minutes = $lead['minutes_to_first_outgoing_call'];
                if ($minutes <= 5) {
                    $managerStats[$userId]['fast_response']++;
                } elseif ($minutes <= 15) {
                    $managerStats[$userId]['medium_response']++;
                } else {
                    $managerStats[$userId]['slow_response']++;
                }
            } else {
                $managerStats[$userId]['no_response']++;
            }
        }

        // Рассчитываем средние значения
        foreach ($managerStats as &$stat) {
            $responseCalls = $stat['leads_with_outgoing'];
            if ($responseCalls > 0) {
                $totalMinutes = ($stat['fast_response'] * 2.5) + // примерно 2.5 минуты
                                ($stat['medium_response'] * 10) + // примерно 10 минут
                                ($stat['slow_response'] * 30); // примерно 30 минут
                $stat['avg_response_time'] = round($totalMinutes / $responseCalls, 1);
            }
        }

        // Сортируем по количеству лидов
        usort($managerStats, function($a, $b) {
            return $b['total_leads'] <=> $a['total_leads'];
        });

        return $managerStats;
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
     * Форматировать длительность звонка в читаемый вид
     *
     * @param int $seconds Длительность в секундах
     * @return string Форматированная строка
     */
    public static function formatDuration($seconds)
    {
        if (empty($seconds)) {
            return '0 сек';
        }

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ' ч';
        }
        if ($minutes > 0) {
            $parts[] = $minutes . ' мин';
        }
        if ($secs > 0 || empty($parts)) {
            $parts[] = $secs . ' сек';
        }

        return implode(' ', $parts);
    }

    /**
     * Проверить наличие таблицы телефонии
     *
     * @return bool
     */
    public static function isTelephonyAvailable()
    {
        $connection = Application::getConnection();
        // Пробуем разные варианты названия таблицы
        return $connection->isTableExists('b_telephony_call') ||
               $connection->isTableExists('b_voximplant_statistic');
    }

    /**
     * Получить название таблицы телефонии
     *
     * @return string|null
     */
    private static function getTelephonyTableName()
    {
        $connection = Application::getConnection();
        // b_telephony_call - основная таблица телефонии Битрикс24
        if ($connection->isTableExists('b_telephony_call')) {
            return 'b_telephony_call';
        }
        // Старая таблица voximplant (если есть)
        if ($connection->isTableExists('b_voximplant_statistic')) {
            return 'b_voximplant_statistic';
        }
        return null;
    }
}
