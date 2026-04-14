<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

$arComponentParameters = [
    "GROUPS" => [],
    "PARAMETERS" => [
        "CACHE_TIME" => ["DEFAULT" => 3600],
        "POSITION" => [
            "PARENT" => "BASE",
            "NAME" => "Позиция виджета",
            "TYPE" => "LIST",
            "VALUES" => [
                "profile_menu" => "В меню профиля",
                "header" => "В шапке сайта",
                "sidebar" => "В боковой панели"
            ],
            "DEFAULT" => "profile_menu"
        ],
        "UPDATE_INTERVAL" => [
            "PARENT" => "BASE",
            "NAME" => "Интервал обновления (сек)",
            "TYPE" => "STRING",
            "DEFAULT" => "30"
        ]
    ]
];