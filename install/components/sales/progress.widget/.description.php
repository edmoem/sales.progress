<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

$arComponentDescription = [
    "NAME" => "Виджет прогресса продаж",
    "DESCRIPTION" => "Отображает прогресс выполнения плана продаж",
    "ICON" => "/images/icon.gif",
    "SORT" => 10,
    "CACHE_PATH" => "Y",
    "PATH" => [
        "ID" => "sales",
        "NAME" => "Продажи",
        "CHILD" => [
            "ID" => "progress",
            "NAME" => "Прогресс продаж"
        ]
    ],
];