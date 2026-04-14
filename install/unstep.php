<?php
if (!check_bitrix_sessid()) return;

echo CAdminMessage::ShowNote("Модуль успешно удален. Все данные о планах продаж удалены из базы данных.");