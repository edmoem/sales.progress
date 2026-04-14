<?php if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die(); ?>

<div class="ui-popupcomponentmaker__content--section sales-progress-section">
    <div class="ui-popupcomponentmaker__content--section-item">
        <div class="sales-progress-widget">
            <div class="sales-progress-title">💰 Прогресс продаж</div>
            <div class="sales-progress-stats">
                <span>План: <?= $arResult['FORMATTED_PLAN'] ?> ₽</span>
                <span>Факт: <?= $arResult['FORMATTED_FACT'] ?> ₽</span>
            </div>
            <div class="sales-progress-bar">
                <div class="sales-progress-fill" style="width: <?= min($arResult['PERCENT'], 100) ?>%;"></div>
            </div>
            <div class="sales-progress-percent"><?= $arResult['PERCENT'] ?>% выполнено</div>
            <div style="font-size: 10px; color: #999; margin-top: 5px;">
                Обновлено: <?= $arResult['LAST_UPDATE'] ?> | ID: <?= $arResult['USER_ID'] ?>
            </div>
        </div>
    </div>
</div>