<?php

namespace Sales\Progress;

use Bitrix\Main\Entity;
use Bitrix\Main\Type\DateTime;

class PlansTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'b_sales_progress_plans';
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
            'MONTH_STR' => [
                'data_type' => 'string',
                'required' => true
            ],
            'PERSONAL_PLAN' => [
                'data_type' => 'float',
                'default_value' => 0
            ],
            'SHOW_WIDGET' => [
                'data_type' => 'string',
                'default_value' => 'Y'
            ],
            'EXCLUDE_FROM_CALCULATIONS' => [
                'data_type' => 'string',
                'default_value' => 'N'
            ],
            'SHOW_ADMIN_WIDGET' => [
                'data_type' => 'string',
                'default_value' => 'N'
            ],
            'EMOJI' => [
                'data_type' => 'string',
                'default_value' => ''
            ]
        ];
    }

    public static function getUserPlan($userId, $month = null)
    {
        // Если месяц не указан, используем текущий месяц
        if (empty($month) || $month === '' || $month === false || $month === null || trim($month) === '') {
            $month = date('Y-m-01');
        }

        $month = trim($month);

        // Если формат месяца неверный, используем текущий месяц
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $month)) {
            $month = date('Y-m-01');
        }

        // Проверяем существование таблицы
        self::ensureTableExists();

        try {
            // Пробуем с MONTH_STR
            $result = self::getList([
                'filter' => [
                    'USER_ID' => intval($userId),
                    'MONTH_STR' => $month
                ],
                'select' => ['PERSONAL_PLAN'],
                'limit' => 1
            ])->fetch();

            return $result ? floatval($result['PERSONAL_PLAN']) : 0;
        } catch (\Exception $e) {
            // Если не получилось с MONTH_STR, пробуем со старым MONTH
            try {
                $result = self::getList([
                    'filter' => [
                        'USER_ID' => intval($userId),
                        'MONTH' => $month
                    ],
                    'select' => ['PERSONAL_PLAN'],
                    'limit' => 1
                ])->fetch();

                return $result ? floatval($result['PERSONAL_PLAN']) : 0;
            } catch (\Exception $e2) {
                return 0;
            }
        }
    }

    public static function setUserPlan($userId, $month, $plan)
    {
        // Детальная отладка входных параметров
        error_log("DEBUG setUserPlan: userId=" . var_export($userId, true) . ", month=" . var_export($month, true) . ", plan=" . var_export($plan, true));

        // Строгая валидация входных данных
        if (empty($month) || $month === '' || $month === false || $month === null || trim($month) === '') {
            throw new \Exception("Месяц не может быть пустым. Получено: " . var_export($month, true));
        }

        $month = trim($month);
        error_log("DEBUG setUserPlan: month after trim=" . var_export($month, true));

        // Приводим к формату YYYY-MM-DD если пришел YYYY-MM
        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = $month . '-01';
        }

        // Проверяем итоговый формат YYYY-MM-DD
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $month)) {
            throw new \Exception("Неверный формат месяца: '" . $month . "'. Ожидается YYYY-MM или YYYY-MM-DD");
        }

        $userId = intval($userId);
        $plan = floatval($plan);

        if ($userId < 0) {
            throw new \Exception("Неверный ID пользователя: " . $userId);
        }

        error_log("DEBUG setUserPlan: validated - userId=$userId, month=$month, plan=$plan");

        // Сначала проверяем и создаем таблицу если нужно
        self::ensureTableExists();

        try {
            // Проверяем, есть ли уже запись (сначала пробуем MONTH_STR)
            $existing = null;
            $useMonthStr = true;

            try {
                $existing = self::getList([
                    'filter' => [
                        'USER_ID' => $userId,
                        'MONTH_STR' => $month
                    ],
                    'select' => ['ID'],
                    'limit' => 1
                ])->fetch();
            } catch (\Exception $e) {
                // Если MONTH_STR не работает, пробуем старое поле MONTH
                $useMonthStr = false;
                try {
                    $existing = self::getList([
                        'filter' => [
                            'USER_ID' => $userId,
                            'MONTH' => $month
                        ],
                        'select' => ['ID'],
                        'limit' => 1
                    ])->fetch();
                } catch (\Exception $e2) {
                    throw new \Exception("Не удалось найти записи. Возможно таблица не мигрирована. Запустите /bitrix/admin/sales_progress_migrate.php");
                }
            }

            if ($existing) {
                // Обновляем существующую запись - БЕЗ полей дат
                error_log("DEBUG setUserPlan: updating existing record ID=" . $existing['ID']);
                $updateData = [
                    'PERSONAL_PLAN' => $plan
                ];
                error_log("DEBUG setUserPlan: updateData=" . var_export($updateData, true));
                $result = self::update($existing['ID'], $updateData);
            } else {
                // Создаем новую запись - БЕЗ полей дат
                error_log("DEBUG setUserPlan: creating new record");

                if ($useMonthStr) {
                    $addData = [
                        'USER_ID' => $userId,
                        'MONTH_STR' => $month,
                        'PERSONAL_PLAN' => $plan
                    ];
                } else {
                    $addData = [
                        'USER_ID' => $userId,
                        'MONTH' => $month,
                        'PERSONAL_PLAN' => $plan
                    ];
                }

                error_log("DEBUG setUserPlan: addData=" . var_export($addData, true));
                $result = self::add($addData);
            }

            error_log("DEBUG setUserPlan: operation result isSuccess=" . ($result ? $result->isSuccess() : 'null'));

            // Проверяем результат операции
            if ($result->isSuccess()) {
                return true;
            } else {
                $errors = $result->getErrorMessages();
                throw new \Exception("Ошибка БД: " . implode(', ', $errors));
            }

        } catch (\Exception $e) {
            throw new \Exception("Ошибка сохранения плана: " . $e->getMessage());
        }
    }

    /**
     * Проверяет существование таблицы и создает ее если нужно
     */
    public static function ensureTableExists()
    {
        $connection = \Bitrix\Main\Application::getConnection();

        try {
            // Проверяем существование таблицы
            if (!$connection->isTableExists('b_sales_progress_plans')) {
                // Создаем таблицу с правильной структурой
                $connection->queryExecute("
                    CREATE TABLE `b_sales_progress_plans` (
                        `ID` int(11) NOT NULL AUTO_INCREMENT,
                        `USER_ID` int(11) NOT NULL,
                        `MONTH_STR` varchar(10) NOT NULL,
                        `PERSONAL_PLAN` decimal(18,2) DEFAULT 0.00,
                        `SHOW_WIDGET` varchar(1) DEFAULT 'Y',
                        `EXCLUDE_FROM_CALCULATIONS` varchar(1) DEFAULT 'N',
                        PRIMARY KEY (`ID`),
                        KEY `IX_USER_MONTH` (`USER_ID`, `MONTH_STR`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;
                ");
                return;
            }

            // Простая проверка через попытку запроса к полю MONTH_STR
            try {
                $connection->queryExecute("SELECT MONTH_STR FROM b_sales_progress_plans LIMIT 1");
                // Если дошли сюда, то поле MONTH_STR уже есть
                error_log("DEBUG ensureTableExists: MONTH_STR field exists");
            } catch (\Exception $e) {
                // Поле MONTH_STR не существует, пробуем миграцию
                error_log("DEBUG ensureTableExists: MONTH_STR field not found, trying migration");

                try {
                    // Проверяем есть ли старое поле MONTH
                    $connection->queryExecute("SELECT MONTH FROM b_sales_progress_plans LIMIT 1");

                    // Если дошли сюда, значит есть MONTH, делаем миграцию
                    error_log("DEBUG ensureTableExists: migrating MONTH to MONTH_STR");

                    // Добавляем новое поле
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `MONTH_STR` varchar(10)");

                    // Копируем данные
                    $connection->queryExecute("UPDATE `b_sales_progress_plans` SET `MONTH_STR` = `MONTH` WHERE `MONTH` IS NOT NULL");

                    // Устанавливаем NOT NULL
                    $connection->queryExecute("UPDATE `b_sales_progress_plans` SET `MONTH_STR` = '2024-01-01' WHERE `MONTH_STR` IS NULL OR `MONTH_STR` = ''");
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` MODIFY COLUMN `MONTH_STR` varchar(10) NOT NULL");

                    // Удаляем старое поле
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `MONTH`");

                } catch (\Exception $e2) {
                    // Нет ни MONTH_STR, ни MONTH - добавляем MONTH_STR
                    error_log("DEBUG ensureTableExists: adding MONTH_STR field");
                    try {
                        $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `MONTH_STR` varchar(10) NOT NULL DEFAULT '2024-01-01'");
                    } catch (\Exception $e3) {
                        error_log("DEBUG ensureTableExists: failed to add MONTH_STR: " . $e3->getMessage());
                    }
                }
            }

            // Удаляем проблемные поля дат если есть
            try {
                $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_CREATE`");
            } catch (\Exception $e) {}

            try {
                $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` DROP COLUMN `DATE_UPDATE`");
            } catch (\Exception $e) {}

            // Добавляем SHOW_WIDGET если его нет
            try {
                $connection->queryExecute("SELECT SHOW_WIDGET FROM b_sales_progress_plans LIMIT 1");
            } catch (\Exception $e) {
                try {
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `SHOW_WIDGET` varchar(1) DEFAULT 'Y'");
                } catch (\Exception $e2) {}
            }

            // Добавляем EXCLUDE_FROM_CALCULATIONS если его нет
            try {
                $connection->queryExecute("SELECT EXCLUDE_FROM_CALCULATIONS FROM b_sales_progress_plans LIMIT 1");
            } catch (\Exception $e) {
                try {
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `EXCLUDE_FROM_CALCULATIONS` varchar(1) DEFAULT 'N'");
                } catch (\Exception $e2) {}
            }

            // Добавляем SHOW_ADMIN_WIDGET если его нет
            try {
                $connection->queryExecute("SELECT SHOW_ADMIN_WIDGET FROM b_sales_progress_plans LIMIT 1");
            } catch (\Exception $e) {
                try {
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `SHOW_ADMIN_WIDGET` varchar(1) DEFAULT 'N'");
                } catch (\Exception $e2) {}
            }

            // Добавляем EMOJI если его нет
            try {
                $connection->queryExecute("SELECT EMOJI FROM b_sales_progress_plans LIMIT 1");
            } catch (\Exception $e) {
                try {
                    $connection->queryExecute("ALTER TABLE `b_sales_progress_plans` ADD COLUMN `EMOJI` varchar(10) DEFAULT ''");
                } catch (\Exception $e2) {}
            }

        } catch (\Exception $e) {
            error_log("DEBUG ensureTableExists error: " . $e->getMessage());
        }
    }

    /**
     * Проверяет, должен ли показываться виджет для пользователя
     */
    public static function shouldShowWidget($userId)
    {
        if (empty($userId)) {
            return false;
        }

        $month = date('Y-m-01');

        try {
            $record = self::getList([
                'filter' => [
                    'USER_ID' => intval($userId),
                    'MONTH_STR' => $month
                ],
                'select' => ['SHOW_WIDGET'],
                'limit' => 1
            ])->fetch();

            // Если записи нет - показываем виджет по умолчанию
            if (!$record) {
                return true;
            }

            return $record['SHOW_WIDGET'] === 'Y';
        } catch (\Exception $e) {
            // В случае ошибки показываем виджет
            return true;
        }
    }

    /**
     * Устанавливает видимость виджета для пользователя
     */
    public static function setWidgetVisibility($userId, $showWidget, $month = null)
    {
        if (empty($month)) {
            $month = date('Y-m-01');
        }

        $userId = intval($userId);
        $showWidget = $showWidget ? 'Y' : 'N';

        // Проверяем существование записи
        try {
            $existing = self::getList([
                'filter' => [
                    'USER_ID' => $userId,
                    'MONTH_STR' => $month
                ],
                'select' => ['ID'],
                'limit' => 1
            ])->fetch();

            if ($existing) {
                // Обновляем существующую запись
                $result = self::update($existing['ID'], [
                    'SHOW_WIDGET' => $showWidget
                ]);
            } else {
                // Создаем новую запись
                $result = self::add([
                    'USER_ID' => $userId,
                    'MONTH_STR' => $month,
                    'PERSONAL_PLAN' => 0,
                    'SHOW_WIDGET' => $showWidget
                ]);
            }

            return $result->isSuccess();
        } catch (\Exception $e) {
            error_log("Error setting widget visibility: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Получает настройки видимости для всех пользователей в текущем месяце
     */
    public static function getWidgetVisibilitySettings($month = null)
    {
        if (empty($month)) {
            $month = date('Y-m-01');
        }

        try {
            $records = self::getList([
                'filter' => [
                    'MONTH_STR' => $month
                ],
                'select' => ['USER_ID', 'SHOW_WIDGET']
            ])->fetchAll();

            $settings = [];
            foreach ($records as $record) {
                $settings[$record['USER_ID']] = $record['SHOW_WIDGET'] === 'Y';
            }

            return $settings;
        } catch (\Exception $e) {
            error_log("Error getting widget visibility settings: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Проверяет, должен ли показываться административный виджет для пользователя
     */
    public static function shouldShowAdminWidget($userId)
    {
        if (empty($userId)) {
            return false;
        }

        $month = date('Y-m-01');

        try {
            $record = self::getList([
                'filter' => [
                    'USER_ID' => intval($userId),
                    'MONTH_STR' => $month
                ],
                'select' => ['SHOW_ADMIN_WIDGET'],
                'limit' => 1
            ])->fetch();

            // Если записи нет - не показываем административный виджет по умолчанию
            if (!$record) {
                return false;
            }

            return $record['SHOW_ADMIN_WIDGET'] === 'Y';
        } catch (\Exception $e) {
            // В случае ошибки не показываем административный виджет
            return false;
        }
    }
}