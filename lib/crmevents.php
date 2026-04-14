<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;

class CrmEvents
{
    // Обработчик изменения сделки
    public static function onCrmDealUpdate($dealId, $fields, $oldFields = [])
    {
        try {
            if (!Loader::includeModule('sales.progress') || !Loader::includeModule('crm')) {
                return;
            }

            // Проверяем включены ли события CRM в настройках
            if (!\Sales\Progress\SettingsTable::getValue('ENABLE_CRM_EVENTS', 'N') === 'Y') {
                return;
            }

            // Проверяем изменился ли статус на успешный или дата закрытия
            $needUpdate = false;

            // Если изменился семантический статус на успешный
            if (isset($fields['STAGE_SEMANTIC_ID']) && $fields['STAGE_SEMANTIC_ID'] === 'S') {
                $needUpdate = true;
            }

            // Если изменилась дата закрытия только для успешных сделок
            if (isset($fields['CLOSEDATE']) && isset($fields['STAGE_SEMANTIC_ID']) && $fields['STAGE_SEMANTIC_ID'] === 'S') {
                $needUpdate = true;
            }

            // Если изменилась валовая прибыль только для успешных сделок
            if (isset($fields['UF_CRM_1757843066715']) && isset($fields['STAGE_SEMANTIC_ID']) && $fields['STAGE_SEMANTIC_ID'] === 'S') {
                $needUpdate = true;
            }

            // Если изменился ответственный для успешных сделок
            if (isset($fields['ASSIGNED_BY_ID']) && isset($fields['STAGE_SEMANTIC_ID']) && $fields['STAGE_SEMANTIC_ID'] === 'S') {
                $needUpdate = true;

                // Обновляем статистику старого ответственного
                if (isset($oldFields['ASSIGNED_BY_ID']) && $oldFields['ASSIGNED_BY_ID'] > 0) {
                    self::scheduleStatsUpdate($oldFields['ASSIGNED_BY_ID']);
                }
            }

            if ($needUpdate) {
                // Получаем текущего ответственного
                $userId = isset($fields['ASSIGNED_BY_ID']) ? $fields['ASSIGNED_BY_ID'] :
                         (isset($oldFields['ASSIGNED_BY_ID']) ? $oldFields['ASSIGNED_BY_ID'] : null);

                if ($userId > 0) {
                    // Планируем обновление статистики пользователя (отложенно)
                    self::scheduleStatsUpdate($userId);
                }

                // Планируем обновление общей статистики компании
                self::scheduleCompanyStatsUpdate();
            }

        } catch (\Exception $e) {
            // Логируем ошибку, но не прерываем работу CRM
            error_log("Sales Progress CRM Event Error: " . $e->getMessage());
        }
    }

    // Отложенное обновление статистики (чтобы не замедлять CRM)
    private static function scheduleStatsUpdate($userId)
    {
        // Используем агент для отложенного обновления
        $agentName = "Sales\\Progress\\CrmEvents::updateUserStatsAgent({$userId});";

        // Проверяем есть ли уже такой агент
        $existing = \CAgent::GetList([], ['NAME' => $agentName])->Fetch();
        if (!$existing) {
            \CAgent::AddAgent(
                $agentName,
                'sales.progress',
                'N',
                300, // через 5 минут
                '',
                'Y',
                date('d.m.Y H:i:s', time() + 300)
            );
        }
    }

    // Отложенное обновление статистики компании
    private static function scheduleCompanyStatsUpdate()
    {
        $agentName = "Sales\\Progress\\CrmEvents::updateCompanyStatsAgent();";

        $existing = \CAgent::GetList([], ['NAME' => $agentName])->Fetch();
        if (!$existing) {
            \CAgent::AddAgent(
                $agentName,
                'sales.progress',
                'N',
                300, // через 5 минут
                '',
                'Y',
                date('d.m.Y H:i:s', time() + 300)
            );
        }
    }

    // Агент для обновления статистики пользователя
    public static function updateUserStatsAgent($userId)
    {
        try {
            if (Loader::includeModule('sales.progress')) {
                HistoryTable::saveUserStats($userId);

                // Очищаем кеш
                $cache = \Bitrix\Main\Data\Cache::createInstance();
                $cache->cleanDir('/sales_progress/deals/');
            }
        } catch (\Exception $e) {
            error_log("Sales Progress User Stats Agent Error: " . $e->getMessage());
        }

        return ""; // Агент выполнился один раз
    }

    // Агент для обновления статистики компании
    public static function updateCompanyStatsAgent()
    {
        try {
            if (Loader::includeModule('sales.progress')) {
                HistoryTable::saveCompanyStats();

                // Очищаем кеш
                $cache = \Bitrix\Main\Data\Cache::createInstance();
                $cache->cleanDir('/sales_progress/deals/');
            }
        } catch (\Exception $e) {
            error_log("Sales Progress Company Stats Agent Error: " . $e->getMessage());
        }

        return ""; // Агент выполнился один раз
    }

    // Обработчик добавления сделки
    public static function onCrmDealAdd($dealId, $fields)
    {
        self::onCrmDealUpdate($dealId, $fields);
    }

    // Обработчик удаления сделки
    public static function onCrmDealDelete($dealId, $fields)
    {
        try {
            if (!Loader::includeModule('sales.progress')) {
                return;
            }

            // Если удаляется успешная сделка - обновляем статистику
            if (isset($fields['STAGE_SEMANTIC_ID']) && $fields['STAGE_SEMANTIC_ID'] === 'S') {
                $userId = isset($fields['ASSIGNED_BY_ID']) ? $fields['ASSIGNED_BY_ID'] : 0;

                if ($userId > 0) {
                    HistoryTable::saveUserStats($userId);
                }

                // Обновляем общую статистику
                HistoryTable::saveCompanyStats();
            }

        } catch (\Exception $e) {
            error_log("Sales Progress CRM Delete Event Error: " . $e->getMessage());
        }
    }
}
?>