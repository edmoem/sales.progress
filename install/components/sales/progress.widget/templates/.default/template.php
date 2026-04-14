<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

/** @var array $arResult */
/** @var CBitrixComponentTemplate $this */

// Подключаем CSS и JS
$this->addExternalCss("/local/modules/sales.progress/assets/css/widget.css");
$this->addExternalJs("/local/modules/sales.progress/assets/js/widget-component.js");
?>

<div class="sales-progress-widget-container"
     data-user-id="<?= $arResult['USER_ID'] ?>"
     data-ajax-url="<?= $arResult['AJAX_URL'] ?>">

    <div class="sales-progress-widget">
        <div class="sales-progress-widget__header">
            <span class="sales-progress-widget__title">
                📊 Прогресс <?= $arResult['MONTH_NAME'] ?>
            </span>
            <button class="sales-progress-widget__refresh" title="Обновить">
                ↻
            </button>
        </div>

        <div class="sales-progress-widget__content">
            <!-- Личный план -->
            <div class="sales-progress-widget__progress-item">
                <div class="sales-progress-widget__progress-label">
                    <span>💼 Личный план</span>
                    <span class="sales-progress-widget__progress-value">
                        <?= number_format($arResult['PERSONAL_FACT'], 0, ',', ' ') ?> /
                        <?= number_format($arResult['PERSONAL_PLAN'], 0, ',', ' ') ?>₽
                    </span>
                </div>
                <div class="sales-progress-widget__progress-bar">
                    <div class="sales-progress-widget__progress-fill personal"
                         style="width: <?= min(100, $arResult['PERSONAL_PERCENT']) ?>%">
                        <span><?= $arResult['PERSONAL_PERCENT'] ?>%</span>
                    </div>
                </div>
            </div>

            <!-- План компании -->
            <div class="sales-progress-widget__progress-item">
                <div class="sales-progress-widget__progress-label">
                    <span>🏢 План компании</span>
                    <span class="sales-progress-widget__progress-value">
                        <?= number_format($arResult['COMPANY_FACT'], 0, ',', ' ') ?> /
                        <?= number_format($arResult['COMPANY_PLAN'], 0, ',', ' ') ?>₽
                    </span>
                </div>
                <div class="sales-progress-widget__progress-bar">
                    <div class="sales-progress-widget__progress-fill company"
                         style="width: <?= min(100, $arResult['COMPANY_PERCENT']) ?>%">
                        <span><?= $arResult['COMPANY_PERCENT'] ?>%</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="sales-progress-widget__footer">
            <span class="sales-progress-widget__update-time">
                Обновлено: <?= date('H:i:s') ?>
            </span>
        </div>
    </div>
</div>