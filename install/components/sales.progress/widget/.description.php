<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true) die();

$arComponentDescription = array(
    "NAME" => "Виджет прогресса продаж",
    "DESCRIPTION" => "Виджет для отображения прогресса продаж в профиле пользователя",
    "PATH" => array(
        "ID" => "sales",
        "NAME" => "Продажи",
        "CHILD" => array(
            "ID" => "progress",
            "NAME" => "Прогресс продаж"
        )
    ),
);
?>