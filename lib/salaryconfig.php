<?php

namespace Sales\Progress;

/**
 * Класс с конфигурацией расчета зарплаты на основе формулы UBI
 */
class SalaryConfig
{
    /**
     * Получить параметры расчета зарплаты
     * @return array
     */
    public static function getParams()
    {
        // Дефолтные параметры
        $defaults = [
            'BASE_SALARY' => 100000,           // Фиксированный оклад
            'PLAN_PER_MANAGER' => 2000000,     // План на одного менеджера
            'BANK_PLAN_ACHIEVED' => 180000,    // Банк при выполнении плана
            'BANK_PLAN_NOT_ACHIEVED' => 150000, // Банк при недовыполнении
            'RATE_PLAN' => 0.03,                // Ставка при выполнении плана (3%)
            'RATE_OVER_PLAN' => 0.02,           // Ставка сверх плана (2%)
            'MANAGERS_COUNT' => 3                // Количество менеджеров в отделе
        ];

        // Загружаем настройки из базы данных
        $params = $defaults;
        foreach ($defaults as $key => $defaultValue) {
            $savedValue = SettingsTable::getValue($key);
            if ($savedValue !== null) {
                $params[$key] = is_numeric($savedValue) ? (float)$savedValue : $savedValue;
            }
        }

        return $params;
    }

    /**
     * Расчет примерной зарплаты сотрудника
     * @param float $personalSales Личные продажи сотрудника
     * @param float $departmentSales Общие продажи отдела
     * @param float $departmentPlan План отдела
     * @return float
     */
    public static function calculateSalary($personalSales, $departmentSales, $departmentPlan = null)
    {
        $params = self::getParams();

        // Если план отдела не указан, рассчитываем на основе количества менеджеров
        if (!$departmentPlan) {
            $departmentPlan = $params['PLAN_PER_MANAGER'] * $params['MANAGERS_COUNT'];
        }

        // Рассчитываем премию на весь отдел
        $departmentBonus = 0;

        if ($departmentPlan > 0) {
            if ($departmentSales >= $departmentPlan) {
                // План выполнен или перевыполнен
                $departmentBonus = $departmentPlan * $params['RATE_PLAN'] +
                                   ($departmentSales - $departmentPlan) * $params['RATE_OVER_PLAN'];
            } else {
                // План недовыполнен
                $completionRatio = $departmentSales / $departmentPlan;
                $departmentBonus = $params['BANK_PLAN_NOT_ACHIEVED'] * $completionRatio;
            }
        }

        // Рассчитываем долю сотрудника в отделе
        $employeeShare = $departmentSales > 0 ? $personalSales / $departmentSales : 0;

        // Рассчитываем личную премию
        $personalBonus = $departmentBonus * $employeeShare;

        // Итоговая зарплата = Оклад + Премия
        $totalSalary = $params['BASE_SALARY'] + $personalBonus;

        return round($totalSalary);
    }

    /**
     * Получить детальный расчет зарплаты с пояснениями
     * @param float $personalSales Личные продажи сотрудника
     * @param float $departmentSales Общие продажи отдела
     * @param float $departmentPlan План отдела
     * @return array
     */
    public static function getDetailedCalculation($personalSales, $departmentSales, $departmentPlan = null)
    {
        $params = self::getParams();

        if (!$departmentPlan) {
            $departmentPlan = $params['PLAN_PER_MANAGER'] * $params['MANAGERS_COUNT'];
        }

        // Рассчитываем все компоненты
        $departmentBonus = 0;
        $bonusType = '';

        if ($departmentPlan > 0) {
            $completionPercent = round(($departmentSales / $departmentPlan) * 100, 2);

            if ($departmentSales >= $departmentPlan) {
                $bonusType = 'achieved';
                $departmentBonus = $departmentPlan * $params['RATE_PLAN'] +
                                   ($departmentSales - $departmentPlan) * $params['RATE_OVER_PLAN'];
            } else {
                $bonusType = 'not_achieved';
                $completionRatio = $departmentSales / $departmentPlan;
                $departmentBonus = $params['BANK_PLAN_NOT_ACHIEVED'] * $completionRatio;
            }
        } else {
            $completionPercent = 0;
        }

        $employeeShare = $departmentSales > 0 ? $personalSales / $departmentSales : 0;
        $personalBonus = $departmentBonus * $employeeShare;
        $totalSalary = $params['BASE_SALARY'] + $personalBonus;

        return [
            'base_salary' => $params['BASE_SALARY'],
            'personal_sales' => $personalSales,
            'department_sales' => $departmentSales,
            'department_plan' => $departmentPlan,
            'completion_percent' => $completionPercent,
            'employee_share' => round($employeeShare * 100, 2),
            'department_bonus' => round($departmentBonus),
            'personal_bonus' => round($personalBonus),
            'total_salary' => round($totalSalary),
            'bonus_type' => $bonusType,
            'params' => $params
        ];
    }
}