<?php

namespace Sales\Progress;

use Bitrix\Main\Entity;

class SettingsTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return 'b_sales_progress_settings';
    }

    public static function getMap()
    {
        return [
            'ID' => [
                'data_type' => 'integer',
                'primary' => true,
                'autocomplete' => true
            ],
            'NAME' => [
                'data_type' => 'string',
                'required' => true
            ],
            'VALUE' => [
                'data_type' => 'text'
            ]
        ];
    }

    public static function getValue($name)
    {
        try {
            $result = self::getList([
                'filter' => ['NAME' => $name],
                'select' => ['VALUE'],
                'limit' => 1
            ])->fetch();

            return $result ? $result['VALUE'] : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function setValue($name, $value)
    {
        try {
            $existing = self::getList([
                'filter' => ['NAME' => $name],
                'select' => ['ID'],
                'limit' => 1
            ])->fetch();

            if ($existing) {
                $result = self::update($existing['ID'], ['VALUE' => $value]);
            } else {
                $result = self::add(['NAME' => $name, 'VALUE' => $value]);
            }

            return $result->isSuccess();
        } catch (\Exception $e) {
            return false;
        }
    }
}