<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Sales\Progress\SettingsTable;

if (!$USER->IsAdmin()) {
    $APPLICATION->AuthForm(Loc::getMessage("ACCESS_DENIED"));
}

$module_id = "sales.progress";

Loader::includeModule($module_id);

$aTabs = array(
    array(
        "DIV" => "edit1",
        "TAB" => "Основные настройки",
        "ICON" => "",
        "TITLE" => "Настройки модуля прогресса продаж"
    ),
);

$tabControl = new CAdminTabControl("tabControl", $aTabs);

if ($REQUEST_METHOD == "POST" && strlen($Update) > 0 && check_bitrix_sessid()) {
    $companyPlan = floatval($_POST["company_plan"]);
    SettingsTable::setValue('COMPANY_PLAN', $companyPlan);
}

$companyPlan = SettingsTable::getValue('COMPANY_PLAN') ?: 0;
?>

<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= htmlspecialchars($module_id) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>

    <?php $tabControl->Begin(); ?>

    <?php $tabControl->BeginNextTab(); ?>

    <tr>
        <td width="40%">План компании на месяц (₽):</td>
        <td width="60%">
            <input type="number" name="company_plan" value="<?= $companyPlan ?>" min="0" step="0.01" style="width: 200px;">
            <br><small>Общий план продаж компании на текущий месяц</small>
        </td>
    </tr>

    <?php $tabControl->Buttons(); ?>
    <input type="submit" name="Update" value="Сохранить">
    <input type="reset" name="reset" value="Сбросить">
    <?php $tabControl->End(); ?>

</form>

<div style="margin-top: 20px;">
    <a href="/bitrix/admin/sales_progress_plans.php" class="adm-btn">Управление планами продаж</a>
    <a href="/bitrix/admin/sales_progress_settings.php" class="adm-btn">Настройки модуля</a>
</div>