<?php

namespace Sales\Progress;

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Data\Cache;

class AjaxController
{
    const CACHE_TIME = 60; // 1 минута кэша
    const CACHE_DIR = '/sales.progress/ajax/';

    public static function getWidgetData($forceUpdate = false)
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return ['error' => 'Not authorized'];
        }

        $userId = $USER->GetID();

        // Регистрируем пользователя в Pull watch для получения эмодзи
        if (Loader::includeModule('pull') && class_exists('\CPullWatch')) {
            $tag = 'SALES_PROGRESS_USER_' . $userId;
            \CPullWatch::Add($userId, $tag, true);
        }

        // Проверяем, должен ли показываться административный виджет
        if (PlansTable::shouldShowAdminWidget($userId)) {
            return self::getAdminWidgetData($forceUpdate);
        }

        // Проверяем, должен ли показываться виджет для этого пользователя
        if (!PlansTable::shouldShowWidget($userId)) {
            return ['error' => 'Widget disabled for user'];
        }

        try {
            if (!Loader::includeModule('sales.progress') || !Loader::includeModule('crm')) {
                return ['error' => 'Module not loaded'];
            }

            $currentMonth = date('Y-m-01');
            $userId = $USER->GetID();

            // Уникальный ключ кэша для пользователя
            $cacheId = 'widget_data_' . $userId . '_' . $currentMonth;
            $cache = Cache::createInstance();

            // Проверяем кэш, если не требуется принудительное обновление
            if (!$forceUpdate && $cache->initCache(self::CACHE_TIME, $cacheId, self::CACHE_DIR)) {
                $result = $cache->getVars();
                $result['cached'] = true;
                return $result;
            }

            // Начинаем кэширование
            $cache->startDataCache();

            // Получаем актуальные данные из БД
            $personalPlan = PlansTable::getUserPlan($userId, $currentMonth);
            $currentSum = CrmHelper::getUserDealsSum($userId);
            $personalPercent = $personalPlan > 0 ? round(($currentSum / $personalPlan) * 100, 1) : 0;

            $companyPlan = PlansTable::getUserPlan(0, $currentMonth);
            $companySum = CrmHelper::getCompanyDealsSum(null, null, $currentMonth);
            $companyPercent = $companyPlan > 0 ? round(($companySum / $companyPlan) * 100, 1) : 0;

            // Проверяем, исключён ли пользователь из расчётов
            $excludedFromCalc = false;
            try {
                $userPlanRecord = PlansTable::getList([
                    'filter' => [
                        'USER_ID' => intval($userId),
                        'MONTH_STR' => $currentMonth
                    ],
                    'select' => ['EXCLUDE_FROM_CALCULATIONS'],
                    'limit' => 1
                ])->fetch();

                if ($userPlanRecord && $userPlanRecord['EXCLUDE_FROM_CALCULATIONS'] === 'Y') {
                    $excludedFromCalc = true;
                }
            } catch (\Exception $e) {
                // В случае ошибки считаем, что не исключён
            }

            // Сохраняем в историю для быстрого доступа
            HistoryTable::saveUserStats($userId, $currentMonth);
            HistoryTable::saveCompanyStats($currentMonth);

            // Получаем параметры расчета зарплаты
            $salaryParams = \Sales\Progress\SalaryConfig::getParams();

            $result = [
                'success' => true,
                'data' => [
                    'month' => self::getMonthName(date('n')),
                    'personal' => [
                        'current' => $currentSum,
                        'plan' => $personalPlan,
                        'percent' => $personalPercent
                    ],
                    'company' => [
                        'current' => $companySum,
                        'plan' => $companyPlan,
                        'percent' => $companyPercent
                    ],
                    'lastUpdate' => date('H:i:s'),
                    'salaryParams' => $salaryParams,
                    'excludedFromCalc' => $excludedFromCalc
                ],
                'cached' => false
            ];

            // Сохраняем в кэш
            $cache->endDataCache($result);

            return $result;

        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function getAdminWidgetData($forceUpdate = false)
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return ['error' => 'Not authorized'];
        }

        $userId = $USER->GetID();

        // Регистрируем пользователя в Pull watch для получения эмодзи
        if (Loader::includeModule('pull') && class_exists('\CPullWatch')) {
            $tag = 'SALES_PROGRESS_USER_' . $userId;
            \CPullWatch::Add($userId, $tag, true);
        }

        try {
            if (!Loader::includeModule('sales.progress') || !Loader::includeModule('crm')) {
                return ['error' => 'Module not loaded'];
            }

            $currentMonth = date('Y-m-01');
            $userId = $USER->GetID();

            // Уникальный ключ кэша для административного виджета
            $cacheId = 'admin_widget_data_' . $userId . '_' . $currentMonth;
            $cache = Cache::createInstance();

            // Проверяем кэш, если не требуется принудительное обновление
            if (!$forceUpdate && $cache->initCache(self::CACHE_TIME, $cacheId, self::CACHE_DIR)) {
                $result = $cache->getVars();
                $result['cached'] = true;
                return $result;
            }

            // Начинаем кэширование
            $cache->startDataCache();

            // Получаем личные данные текущего пользователя
            $personalPlan = PlansTable::getUserPlan($userId, $currentMonth);
            $personalSum = CrmHelper::getUserDealsSum($userId);
            $personalPercent = $personalPlan > 0 ? round(($personalSum / $personalPlan) * 100, 1) : 0;

            // Получаем список всех пользователей с включенным виджетом (кроме себя)
            $managers = CrmHelper::getSalesManagers();
            $usersData = [];

            foreach ($managers as $manager) {
                // Пропускаем текущего пользователя
                if ($manager['ID'] == $userId) {
                    continue;
                }

                // Проверяем, включен ли виджет для этого пользователя
                if (!PlansTable::shouldShowWidget($manager['ID'])) {
                    continue;
                }

                $userPlan = PlansTable::getUserPlan($manager['ID'], $currentMonth);
                $userSum = CrmHelper::getUserDealsSum($manager['ID']);
                $userPercent = $userPlan > 0 ? round(($userSum / $userPlan) * 100, 1) : 0;

                // Получаем эмодзи пользователя
                $userEmoji = '';
                try {
                    $userPlanRecord = PlansTable::getList([
                        'filter' => [
                            'USER_ID' => intval($manager['ID']),
                            'MONTH_STR' => $currentMonth
                        ],
                        'select' => ['EMOJI'],
                        'limit' => 1
                    ])->fetch();

                    if ($userPlanRecord && !empty($userPlanRecord['EMOJI'])) {
                        $userEmoji = $userPlanRecord['EMOJI'];
                    }
                } catch (\Exception $e) {
                    // В случае ошибки пропускаем эмодзи
                }

                $usersData[] = [
                    'userId' => $manager['ID'],
                    'userName' => $manager['NAME'],
                    'current' => $userSum,
                    'plan' => $userPlan,
                    'percent' => $userPercent,
                    'emoji' => $userEmoji
                ];
            }

            // Получаем общие данные компании
            $companyPlan = PlansTable::getUserPlan(0, $currentMonth);
            $companySum = CrmHelper::getCompanyDealsSum(null, null, $currentMonth);
            $companyPercent = $companyPlan > 0 ? round(($companySum / $companyPlan) * 100, 1) : 0;

            // Сохраняем в историю
            HistoryTable::saveCompanyStats($currentMonth);

            // Получаем параметры расчета зарплаты
            $salaryParams = \Sales\Progress\SalaryConfig::getParams();

            $result = [
                'success' => true,
                'isAdminWidget' => true,
                'data' => [
                    'month' => self::getMonthName(date('n')),
                    'personal' => [
                        'current' => $personalSum,
                        'plan' => $personalPlan,
                        'percent' => $personalPercent
                    ],
                    'company' => [
                        'current' => $companySum,
                        'plan' => $companyPlan,
                        'percent' => $companyPercent
                    ],
                    'users' => $usersData,
                    'lastUpdate' => date('H:i:s'),
                    'salaryParams' => $salaryParams
                ],
                'cached' => false
            ];

            // Сохраняем в кэш
            $cache->endDataCache($result);

            return $result;

        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function updatePlan()
    {
        global $USER;

        if (!$USER->IsAdmin()) {
            return ['error' => 'Access denied'];
        }

        $request = Application::getInstance()->getContext()->getRequest();

        $userId = intval($request->getPost('user_id'));
        $monthStr = $request->getPost('month');
        $planAmount = floatval($request->getPost('plan_amount'));

        if (!$monthStr) {
            return ['error' => 'Month not specified'];
        }

        try {
            PlansTable::setUserPlan($userId, $monthStr, $planAmount);

            // Сбрасываем кэш для этого пользователя
            $cacheId = 'widget_data_' . $userId . '_' . $monthStr;
            $cache = Cache::createInstance();
            $cache->clean($cacheId, self::CACHE_DIR);

            // Также сбрасываем общий кэш компании
            $cacheId = 'widget_data_0_' . $monthStr;
            $cache->clean($cacheId, self::CACHE_DIR);

            return [
                'success' => true,
                'message' => 'План успешно обновлен'
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function setWidgetVisibility()
    {
        global $USER;

        if (!$USER->IsAdmin()) {
            return ['error' => 'Access denied'];
        }

        $request = Application::getInstance()->getContext()->getRequest();

        $userId = intval($request->getPost('user_id'));
        $showWidget = $request->getPost('show_widget') === 'Y';
        $monthStr = $request->getPost('month') ?: date('Y-m-01');

        try {
            $success = PlansTable::setWidgetVisibility($userId, $showWidget, $monthStr);

            if ($success) {
                // Сбрасываем кэш для этого пользователя
                $cacheId = 'widget_data_' . $userId . '_' . $monthStr;
                $cache = Cache::createInstance();
                $cache->clean($cacheId, self::CACHE_DIR);

                return [
                    'success' => true,
                    'message' => 'Настройки видимости обновлены'
                ];
            } else {
                return ['error' => 'Ошибка сохранения настроек'];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function toggleSetting()
    {
        global $USER;

        if (!$USER->IsAdmin()) {
            return ['error' => 'Access denied'];
        }

        $request = Application::getInstance()->getContext()->getRequest();

        $userId = intval($request->getPost('user_id'));
        $setting = $request->getPost('setting');
        $value = $request->getPost('value');
        $month = $request->getPost('month') ?: date('Y-m-01');

        if (!in_array($setting, ['show_widget', 'exclude_from_calculations', 'show_admin_widget'])) {
            return ['error' => 'Invalid setting'];
        }

        if (!in_array($value, ['Y', 'N'])) {
            return ['error' => 'Invalid value'];
        }

        try {
            // Получаем или создаем запись плана
            $existing = PlansTable::getList([
                'filter' => [
                    'USER_ID' => $userId,
                    'MONTH_STR' => $month
                ],
                'select' => ['ID'],
                'limit' => 1
            ])->fetch();

            $fieldName = $setting === 'show_widget' ? 'SHOW_WIDGET' : ($setting === 'exclude_from_calculations' ? 'EXCLUDE_FROM_CALCULATIONS' : 'SHOW_ADMIN_WIDGET');

            if ($existing) {
                // Обновляем существующую запись
                $result = PlansTable::update($existing['ID'], [
                    $fieldName => $value
                ]);
            } else {
                // Создаем новую запись
                $result = PlansTable::add([
                    'USER_ID' => $userId,
                    'MONTH_STR' => $month,
                    'PERSONAL_PLAN' => 0,
                    $fieldName => $value
                ]);
            }

            if ($result->isSuccess()) {
                // Сбрасываем кэш
                $cache = Cache::createInstance();
                $cache->cleanDir('/sales.progress/');

                return [
                    'success' => true,
                    'message' => 'Настройка обновлена'
                ];
            } else {
                return ['error' => 'Ошибка сохранения'];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function setUserEmoji()
    {
        global $USER;

        try {
            if (!$USER->IsAuthorized()) {
                return ['error' => 'Not authorized'];
            }

            $request = Application::getInstance()->getContext()->getRequest();

            $targetUserId = intval($request->getPost('target_user_id'));
            $emoji = $request->getPost('emoji');
            $month = $request->getPost('month') ?: date('Y-m-01');

            // Валидация эмодзи (только разрешенные)
            $allowedEmojis = ['😱', '🤥', '🤡', '🚑', '🤮', '👍', '💩', '🔥'];
            if (!in_array($emoji, $allowedEmojis)) {
                return ['error' => 'Invalid emoji'];
            }

            // Проверяем загрузку модуля
            if (!Loader::includeModule('sales.progress')) {
                return ['error' => 'Module not loaded'];
            }

            // Получаем или создаем запись плана
            $existing = PlansTable::getList([
                'filter' => [
                    'USER_ID' => $targetUserId,
                    'MONTH_STR' => $month
                ],
                'select' => ['ID'],
                'limit' => 1
            ])->fetch();

            if ($existing) {
                // Обновляем существующую запись
                $result = PlansTable::update($existing['ID'], [
                    'EMOJI' => $emoji
                ]);
            } else {
                // Создаем новую запись
                $result = PlansTable::add([
                    'USER_ID' => $targetUserId,
                    'MONTH_STR' => $month,
                    'PERSONAL_PLAN' => 0,
                    'EMOJI' => $emoji
                ]);
            }

            if ($result->isSuccess()) {
                // Отправляем push-уведомление получателю для показа эмодзи на весь экран
                try {
                    $pushSent = self::sendEmojiPushNotification($targetUserId, $emoji);
                } catch (\Exception $pushError) {
                    $pushSent = false;
                }

                return [
                    'success' => true,
                    'emoji' => $emoji,
                    'userId' => $targetUserId,
                    'pushSent' => $pushSent
                ];
            } else {
                return ['error' => 'Ошибка сохранения'];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public static function processAjaxRequest()
    {
        $request = Application::getInstance()->getContext()->getRequest();
        $action = $request->getPost('action');

        $result = ['error' => 'Unknown action'];

        switch($action) {
            case 'get_widget_data':
                $forceUpdate = $request->getPost('force_update') === 'Y';
                $result = self::getWidgetData($forceUpdate);
                break;

            case 'update_plan':
                $result = self::updatePlan();
                break;

            case 'set_widget_visibility':
                $result = self::setWidgetVisibility();
                break;

            case 'toggle_setting':
                $result = self::toggleSetting();
                break;

            case 'set_user_emoji':
                $result = self::setUserEmoji();
                break;

            case 'refresh_cache':
                // Принудительное обновление кэша
                $result = self::getWidgetData(true);
                break;
        }

        header('Content-Type: application/json');
        echo Json::encode($result);

        // Отправляем события Push & Pull после вывода JSON
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        // Принудительно отправляем накопленные Pull события
        if (class_exists('\Bitrix\Pull\Event')) {
            \Bitrix\Pull\Event::send();
        }

        die();
    }

    private static function sendEmojiPushNotification($userId, $emoji)
    {
        try {
            if (!Loader::includeModule('pull')) {
                return false;
            }

            if (!class_exists('\Bitrix\Pull\Event')) {
                return false;
            }

            \Bitrix\Pull\Event::add($userId, [
                'module_id' => 'sales.progress',
                'command' => 'show_emoji',
                'params' => [
                    'emoji' => $emoji,
                    'userId' => $userId
                ]
            ]);

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    private static function getMonthName($monthNumber)
    {
        $months = [
            1 => 'Январь',
            2 => 'Февраль',
            3 => 'Март',
            4 => 'Апрель',
            5 => 'Май',
            6 => 'Июнь',
            7 => 'Июль',
            8 => 'Август',
            9 => 'Сентябрь',
            10 => 'Октябрь',
            11 => 'Ноябрь',
            12 => 'Декабрь'
        ];

        return $months[$monthNumber] ?? '';
    }
}