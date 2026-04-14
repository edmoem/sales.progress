<?php

namespace Sales\Progress;

use Bitrix\Main\Application;

/**
 * Класс для аналитики звонков из таблицы b_voximplant_statistic
 *
 * Маппинг полей:
 * - CALL_START_DATE = дата/время звонка
 * - PHONE_NUMBER = телефон
 * - INCOMING = тип звонка ('2' = входящий, '1' = исходящий)
 * - CALL_DURATION = длительность в секундах
 * - PORTAL_USER_ID = ID пользователя
 * - CALL_STATUS = статус (1 = успешный, 0 = неуспешный)
 * - CALL_FAILED_CODE = код результата ('200' = успешный, '304' = пропущенный)
 */
class TelephonyAnalytics
{
    /**
     * Получить общую статистику по звонкам (для первого листа)
     */
    public static function getCallsOverviewStats($startDate, $endDate)
    {
        $connection = Application::getConnection();

        $startTimestamp = date('Y-m-d 00:00:00', strtotime($startDate));
        $endTimestamp = date('Y-m-d 23:59:59', strtotime($endDate));

        $stats = [];

        // 1. Кол-во звонков всего
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'";
        $result = $connection->query($sql)->fetch();
        $stats['count_all'] = $result['count'] ?? 0;

        // 2. Эфирное время (минуты)
        $sql = "SELECT SUM(CALL_DURATION)/60 as airtime
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'";
        $result = $connection->query($sql)->fetch();
        $stats['airtime'] = round($result['airtime'] ?? 0, 2);

        // 3. Средняя продолжительность звонка (минуты)
        $sql = "SELECT AVG(CALL_DURATION)/60 as avg_duration
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'";
        $result = $connection->query($sql)->fetch();
        $stats['avg_duration'] = round($result['avg_duration'] ?? 0, 2);

        // 4. Кол-во входящих звонков (INCOMING = '2')
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '2'";
        $result = $connection->query($sql)->fetch();
        $stats['count_in'] = $result['count'] ?? 0;

        // 5. Кол-во входящих эффективных звонков (>30 сек)
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '2'
                  AND CALL_DURATION > 30";
        $result = $connection->query($sql)->fetch();
        $stats['count_effective_in'] = $result['count'] ?? 0;

        // 6. Кол-во входящих пропущенных звонков (INCOMING='2' AND CALL_FAILED_CODE='304')
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '2'
                  AND CALL_FAILED_CODE = '304'";
        $result = $connection->query($sql)->fetch();
        $stats['count_fail_in'] = $result['count'] ?? 0;

        // 7. Кол-во успешных звонков (CALL_FAILED_CODE = '200')
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND CALL_FAILED_CODE = '200'";
        $result = $connection->query($sql)->fetch();
        $stats['count_won'] = $result['count'] ?? 0;

        // 8. Кол-во исходящих звонков (INCOMING = '1')
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '1'";
        $result = $connection->query($sql)->fetch();
        $stats['count_out'] = $result['count'] ?? 0;

        // 9. Кол-во исходящих эффективных звонков (>30 сек)
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '1'
                  AND CALL_DURATION > 30";
        $result = $connection->query($sql)->fetch();
        $stats['count_effective_out'] = $result['count'] ?? 0;

        // 10. Кол-во исходящих недозвонов (INCOMING='1' AND CALL_FAILED_CODE != '200')
        $sql = "SELECT COUNT(*) as count
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND INCOMING = '1'
                  AND CALL_FAILED_CODE != '200'";
        $result = $connection->query($sql)->fetch();
        $stats['count_fail_out'] = $result['count'] ?? 0;

        return $stats;
    }

    /**
     * Получить статистику по менеджерам (для второго листа)
     */
    public static function getManagersCallStats($startDate, $endDate)
    {
        $connection = Application::getConnection();

        $startTimestamp = date('Y-m-d 00:00:00', strtotime($startDate));
        $endTimestamp = date('Y-m-d 23:59:59', strtotime($endDate));

        $managers = [];

        // Получаем список всех менеджеров
        $sql = "SELECT DISTINCT PORTAL_USER_ID
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                  AND PORTAL_USER_ID IS NOT NULL
                  AND PORTAL_USER_ID > 0";
        $usersResult = $connection->query($sql);

        while ($user = $usersResult->fetch()) {
            $userId = $user['PORTAL_USER_ID'];
            $stats = [];

            // 1. Всего звонков
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}";
            $result = $connection->query($sql)->fetch();
            $stats['count_all'] = $result['count'] ?? 0;

            // 2. Исходящих (INCOMING = '1')
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}
                      AND INCOMING = '1'";
            $result = $connection->query($sql)->fetch();
            $stats['count_out'] = $result['count'] ?? 0;

            // 3. Входящих (INCOMING = '2')
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}
                      AND INCOMING = '2'";
            $result = $connection->query($sql)->fetch();
            $stats['count_in'] = $result['count'] ?? 0;

            // 4. Эффективных (>30 сек)
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}
                      AND CALL_DURATION > 30";
            $result = $connection->query($sql)->fetch();
            $stats['count_effective'] = $result['count'] ?? 0;

            // 5. Эффективных исходящих (INCOMING = '1')
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}
                      AND INCOMING = '1'
                      AND CALL_DURATION > 30";
            $result = $connection->query($sql)->fetch();
            $stats['count_effective_out'] = $result['count'] ?? 0;

            // 6. Эффективных входящих (INCOMING = '2')
            $sql = "SELECT COUNT(*) as count
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}
                      AND INCOMING = '2'
                      AND CALL_DURATION > 30";
            $result = $connection->query($sql)->fetch();
            $stats['count_effective_in'] = $result['count'] ?? 0;

            // 7. Эфирное время (минуты)
            $sql = "SELECT SUM(CALL_DURATION)/60 as airtime
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}";
            $result = $connection->query($sql)->fetch();
            $stats['airtime'] = round($result['airtime'] ?? 0, 2);

            // 8. Эфирное время исходящих (INCOMING = '1')
            $sql = "SELECT SUM(CASE WHEN INCOMING = '1' THEN CALL_DURATION ELSE 0 END)/60 as airtime
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}";
            $result = $connection->query($sql)->fetch();
            $stats['airtime_out'] = round($result['airtime'] ?? 0, 2);

            // 9. Эфирное время входящих (INCOMING = '2')
            $sql = "SELECT SUM(CASE WHEN INCOMING = '2' THEN CALL_DURATION ELSE 0 END)/60 as airtime
                    FROM b_voximplant_statistic
                    WHERE CALL_START_DATE >= '{$startTimestamp}'
                      AND CALL_START_DATE <= '{$endTimestamp}'
                      AND PORTAL_USER_ID = {$userId}";
            $result = $connection->query($sql)->fetch();
            $stats['airtime_in'] = round($result['airtime'] ?? 0, 2);

            // Получаем имя пользователя
            $userName = self::getUserName($userId);

            $managers[] = [
                'portal_user' => $userName,
                'stats' => $stats
            ];
        }

        // Сортируем по количеству звонков
        usort($managers, function($a, $b) {
            return $b['stats']['count_all'] <=> $a['stats']['count_all'];
        });

        return $managers;
    }

    /**
     * Получить детализацию по звонкам (для третьего листа)
     */
    public static function getCallsDetails($startDate, $endDate, $limit = 50)
    {
        $connection = Application::getConnection();

        $startTimestamp = date('Y-m-d 00:00:00', strtotime($startDate));
        $endTimestamp = date('Y-m-d 23:59:59', strtotime($endDate));

        $sql = "SELECT
                    CALL_START_DATE,
                    PHONE_NUMBER,
                    CASE WHEN CALL_FAILED_CODE = '200' THEN 'Успешный' ELSE 'Неуспешный' END as status,
                    PORTAL_USER_ID,
                    CASE WHEN INCOMING = '2' THEN 'Входящий' ELSE 'Исходящий' END as type,
                    CALL_DURATION
                FROM b_voximplant_statistic
                WHERE CALL_START_DATE >= '{$startTimestamp}'
                  AND CALL_START_DATE <= '{$endTimestamp}'
                ORDER BY CALL_START_DATE DESC
                LIMIT {$limit}";

        $result = $connection->query($sql);
        $calls = [];

        while ($row = $result->fetch()) {
            // Получаем имя пользователя
            $userName = self::getUserName($row['PORTAL_USER_ID']);
            $row['portal_user'] = $userName;
            $row['call_start_time'] = $row['CALL_START_DATE'];
            $row['phone_number'] = $row['PHONE_NUMBER'];
            $row['call_duration'] = $row['CALL_DURATION'];

            $calls[] = $row;
        }

        // Получаем общее количество
        $sqlCount = "SELECT COUNT(*) as total
                     FROM b_voximplant_statistic
                     WHERE CALL_START_DATE >= '{$startTimestamp}'
                       AND CALL_START_DATE <= '{$endTimestamp}'";
        $totalResult = $connection->query($sqlCount)->fetch();

        return [
            'calls' => $calls,
            'total' => $totalResult['total'] ?? 0
        ];
    }

    /**
     * Получить имя пользователя по ID
     */
    private static function getUserName($userId)
    {
        static $cache = [];

        if (!isset($cache[$userId])) {
            $user = \CUser::GetByID($userId)->Fetch();
            $cache[$userId] = $user ? trim($user['NAME'] . ' ' . $user['LAST_NAME']) : "Пользователь #{$userId}";
        }

        return $cache[$userId];
    }
}
