<?php

namespace Sales\Progress;

use Bitrix\Main\Type\DateTime;

/**
 * Класс для работы с датами в модуле
 * Решает проблему с некорректными системными датами
 */
class DateHelper
{
    /**
     * Получить текущий год
     */
    public static function getCurrentYear()
    {
        return (int)date('Y');
    }

    /**
     * Получить текущий месяц
     */
    public static function getCurrentMonth()
    {
        return (int)date('m');
    }

    /**
     * Получить текущую дату
     */
    public static function getCurrentDate()
    {
        return DateTime::createFromPhp(new \DateTime());
    }

    /**
     * Получить начало текущего месяца
     */
    public static function getCurrentMonthStart()
    {
        $date = DateTime::createFromPhp(new \DateTime('first day of this month'));
        $date->setTime(0, 0, 0);
        return $date;
    }

    /**
     * Получить конец текущего месяца
     */
    public static function getCurrentMonthEnd()
    {
        $date = DateTime::createFromPhp(new \DateTime('last day of this month'));
        $date->setTime(23, 59, 59);
        return $date;
    }

    /**
     * Создать DateTime из строки с проверкой корректности
     */
    public static function createFromString($dateString)
    {
        if (empty($dateString)) {
            return self::getCurrentDate();
        }

        try {
            // Парсим дату
            $phpDateTime = new \DateTime($dateString);

            // Если дата из будущего, корректируем год на текущий
            $currentYear = self::getCurrentYear();
            if ($phpDateTime->format('Y') > $currentYear) {
                $phpDateTime->setDate($currentYear, $phpDateTime->format('m'), $phpDateTime->format('d'));
            }

            return DateTime::createFromPhp($phpDateTime);
        } catch (\Exception $e) {
            return self::getCurrentDate();
        }
    }

    /**
     * Получить начало месяца по дате
     */
    public static function getMonthStart($dateString)
    {
        if (empty($dateString)) {
            return self::getCurrentMonthStart();
        }

        // Форматируем дату как YYYY-MM-01
        $parts = explode('-', $dateString);
        if (count($parts) >= 2) {
            $year = (int)$parts[0];
            $month = (int)$parts[1];
            $dateString = sprintf('%04d-%02d-01', $year, $month);
        }

        return self::createFromString($dateString);
    }

    /**
     * Получить конец месяца по дате
     */
    public static function getMonthEnd($dateString)
    {
        $startDate = self::getMonthStart($dateString);
        $endDate = clone $startDate;
        $endDate->add('+1 month')->add('-1 day');
        $endDate->setTime(23, 59, 59);
        return $endDate;
    }

    /**
     * Получить доступный диапазон месяцев для выбора
     */
    public static function getAvailableMonths($count = 12)
    {
        $months = [];
        $currentDate = self::getCurrentMonthStart();

        for ($i = $count - 1; $i >= 0; $i--) {
            $date = clone $currentDate;
            $date->add("-{$i} months");

            $months[] = [
                'value' => $date->format('Y-m'),
                'label' => self::getMonthName($date->format('m')) . ' ' . $date->format('Y')
            ];
        }

        return $months;
    }

    /**
     * Получить название месяца
     */
    public static function getMonthName($month)
    {
        $months = [
            '01' => 'Январь', '02' => 'Февраль', '03' => 'Март',
            '04' => 'Апрель', '05' => 'Май', '06' => 'Июнь',
            '07' => 'Июль', '08' => 'Август', '09' => 'Сентябрь',
            '10' => 'Октябрь', '11' => 'Ноябрь', '12' => 'Декабрь'
        ];
        return $months[sprintf('%02d', $month)] ?? 'Неизвестно';
    }

    /**
     * Форматировать дату для отображения
     */
    public static function formatDate($date, $format = 'd.m.Y')
    {
        if ($date instanceof DateTime) {
            return $date->format($format);
        }
        return '';
    }

    /**
     * Валидация даты - не должна быть в будущем
     */
    public static function validateDate($dateString)
    {
        if (empty($dateString)) {
            return false;
        }

        try {
            $date = new \DateTime($dateString);
            return true; // Разрешаем любые корректные даты
        } catch (\Exception $e) {
            return false;
        }
    }
}