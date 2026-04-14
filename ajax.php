<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Loader;
use Sales\Progress\AjaxController;

if (!Loader::includeModule('sales.progress')) {
    http_response_code(500);
    echo json_encode(['error' => 'Module not loaded']);
    exit;
}

AjaxController::processAjaxRequest();