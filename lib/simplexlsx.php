<?php

namespace Sales\Progress;

/**
 * Простой XLSX генератор
 * Использует HTML формат, который Excel отлично открывает
 */
class SimpleXLSX
{
    private $sheets = [];

    /**
     * Добавить лист с данными
     * @param string $name Название листа
     * @param array $data Данные таблицы
     * @param array|null $charts Массив графиков: [['title' => 'График 1', 'labels' => [...], 'values' => [...]], ...]
     */
    public function addSheet($name, $data, $charts = null)
    {
        $this->sheets[] = [
            'name' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            'data' => $data,
            'charts' => is_array($charts) ? $charts : ($charts ? [$charts] : [])
        ];
    }

    /**
     * Добавить лист с графиком
     */
    public function addChartSheet($name, $chartData)
    {
        $this->sheets[] = [
            'name' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            'data' => [],
            'charts' => is_array($chartData) && isset($chartData[0]) ? $chartData : [$chartData]
        ];
    }

    /**
     * Сгенерировать файл и отдать в браузер
     */
    public function output($filename)
    {
        // Меняем расширение на .xls для HTML формата
        $filename = str_replace('.xlsx', '.xls', $filename);

        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        echo $this->generateHTML();
        exit();
    }

    /**
     * Генерация HTML с поддержкой вкладок Excel
     */
    private function generateHTML()
    {
        $html = '<?xml version="1.0"?>' . "\n";
        $html .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $html .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $html .= ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n";
        $html .= ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n";
        $html .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
        $html .= ' xmlns:html="http://www.w3.org/TR/REC-html40">' . "\n";

        // Стили
        $html .= '<Styles>' . "\n";
        $html .= '<Style ss:ID="Header">' . "\n";
        $html .= '<Font ss:Bold="1" ss:Color="#FFFFFF"/>' . "\n";
        $html .= '<Interior ss:Color="#4CAF50" ss:Pattern="Solid"/>' . "\n";
        $html .= '<Borders>' . "\n";
        $html .= '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>' . "\n";
        $html .= '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>' . "\n";
        $html .= '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>' . "\n";
        $html .= '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CCCCCC"/>' . "\n";
        $html .= '</Borders>' . "\n";
        $html .= '</Style>' . "\n";
        $html .= '<Style ss:ID="Default">' . "\n";
        $html .= '<Borders>' . "\n";
        $html .= '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '</Borders>' . "\n";
        $html .= '</Style>' . "\n";
        $html .= '<Style ss:ID="Number">' . "\n";
        $html .= '<Alignment ss:Horizontal="Right"/>' . "\n";
        $html .= '<Borders>' . "\n";
        $html .= '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '<Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#EEEEEE"/>' . "\n";
        $html .= '</Borders>' . "\n";
        $html .= '</Style>' . "\n";
        $html .= '</Styles>' . "\n";

        // Генерируем каждый лист как отдельный Worksheet
        foreach ($this->sheets as $index => $sheet) {
            $html .= $this->generateWorksheet($sheet['name'], $sheet['data'], $sheet['charts'] ?? []);
        }

        $html .= '</Workbook>';
        return $html;
    }

    /**
     * Генерация отдельного листа (Worksheet)
     */
    private function generateWorksheet($name, $data, $charts = [])
    {
        $html = '<Worksheet ss:Name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '">' . "\n";

        $rowCount = 0;
        $colCount = 0;

        // Если есть данные - выводим таблицу
        if (!empty($data)) {
            $html .= '<Table>' . "\n";

            foreach ($data as $rowIndex => $rowData) {
                if (!is_array($rowData)) {
                    continue;
                }

                $html .= '<Row>' . "\n";
                $rowCount++;

                // Определяем заголовок
                $isHeader = false;
                if ($rowIndex < 5) {
                    $textCount = 0;
                    $numCount = 0;
                    foreach ($rowData as $value) {
                        if (is_numeric($value)) {
                            $numCount++;
                        } else {
                            $textCount++;
                        }
                    }
                    if ($textCount > $numCount && $rowIndex <= 3) {
                        $isHeader = true;
                    }
                }

                $cellIndex = 0;
                foreach ($rowData as $value) {
                    $styleID = $isHeader ? 'Header' : (is_numeric($value) ? 'Number' : 'Default');
                    $type = is_numeric($value) ? 'Number' : 'String';

                    $html .= '<Cell ss:StyleID="' . $styleID . '">';
                    $html .= '<Data ss:Type="' . $type . '">' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</Data>';
                    $html .= '</Cell>' . "\n";
                    $cellIndex++;
                }
                if ($cellIndex > $colCount) {
                    $colCount = $cellIndex;
                }

                $html .= '</Row>' . "\n";
            }

            $html .= '</Table>' . "\n";
        }

        // Если есть графики - добавляем их данные
        if (!empty($charts)) {
            foreach ($charts as $chartData) {
                $html .= $this->generateChartHTML($chartData);
            }
        }

        $html .= '</Worksheet>' . "\n";

        return $html;
    }

    /**
     * Генерация данных графика с инструкцией
     */
    private function generateChartHTML($chartData)
    {
        $html = "\n";
        $html .= '<Table>' . "\n";

        // Заголовок графика + ИНСТРУКЦИЯ
        if (isset($chartData['title'])) {
            $html .= '<Row><Cell ss:MergeAcross="2" ss:StyleID="Header">';
            $html .= '<Data ss:Type="String">📊 ' . htmlspecialchars($chartData['title'], ENT_QUOTES, 'UTF-8') . '</Data>';
            $html .= '</Cell></Row>' . "\n";

            // Инструкция по созданию графика
            $html .= '<Row><Cell ss:MergeAcross="2">';
            $html .= '<Data ss:Type="String">💡 Для создания графика: выделите данные ниже → Вставка → Диаграмма → ' . ($chartData['type'] ?? 'Линейчатая') . '</Data>';
            $html .= '</Cell></Row>' . "\n";

            // Пустая строка для отступа
            $html .= '<Row><Cell><Data ss:Type="String"></Data></Cell></Row>' . "\n";
        }

        if (isset($chartData['labels']) && isset($chartData['values'])) {
            // Заголовки колонок - ЖИРНЫЕ для удобства выделения
            $html .= '<Row>';
            $html .= '<Cell ss:StyleID="Header"><Data ss:Type="String">Период</Data></Cell>';
            $html .= '<Cell ss:StyleID="Header"><Data ss:Type="String">Значение</Data></Cell>';

            // Если есть второй массив значений (для сравнения)
            if (isset($chartData['values2'])) {
                $html .= '<Cell ss:StyleID="Header"><Data ss:Type="String">' . ($chartData['series2Name'] ?? 'Сравнение') . '</Data></Cell>';
            }
            $html .= '</Row>' . "\n";

            // Данные
            foreach ($chartData['labels'] as $index => $label) {
                $value = $chartData['values'][$index] ?? 0;
                $html .= '<Row>';
                $html .= '<Cell><Data ss:Type="String">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</Data></Cell>';
                $html .= '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . $value . '</Data></Cell>';

                // Вторая серия данных если есть
                if (isset($chartData['values2'])) {
                    $value2 = $chartData['values2'][$index] ?? 0;
                    $html .= '<Cell ss:StyleID="Number"><Data ss:Type="Number">' . $value2 . '</Data></Cell>';
                }

                $html .= '</Row>' . "\n";
            }
        }

        // Пустые строки между графиками
        $html .= '<Row><Cell><Data ss:Type="String"></Data></Cell></Row>' . "\n";
        $html .= '<Row><Cell><Data ss:Type="String"></Data></Cell></Row>' . "\n";
        $html .= '<Row><Cell><Data ss:Type="String"></Data></Cell></Row>' . "\n";

        $html .= '</Table>' . "\n";
        return $html;
    }

    /**
     * Генерация HTML таблицы из данных (старый метод, не используется)
     */
    private function generateTableOld($data)
    {
        if (empty($data)) {
            return '<p>Нет данных</p>';
        }

        $html = '<table border="1" cellpadding="5" cellspacing="0">';

        $headerRowsCount = 0;
        foreach ($data as $rowIndex => $rowData) {
            if (!is_array($rowData)) {
                continue;
            }

            // Определяем заголовок: если строка содержит в основном текст (не числа)
            $isHeader = false;
            if ($rowIndex < 5) { // Проверяем только первые 5 строк
                $textCount = 0;
                $numCount = 0;
                foreach ($rowData as $value) {
                    if (is_numeric($value)) {
                        $numCount++;
                    } else {
                        $textCount++;
                    }
                }
                // Если больше половины - текст, и это одна из первых строк
                if ($textCount > $numCount && $rowIndex <= 3) {
                    $isHeader = true;
                }
            }

            if ($isHeader) {
                $html .= '<tr class="header">';
                foreach ($rowData as $value) {
                    $html .= '<th>' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</th>';
                }
                $html .= '</tr>';
            } else {
                $html .= '<tr>';
                foreach ($rowData as $value) {
                    // Определяем выравнивание: числа - вправо, текст - влево
                    $align = is_numeric($value) ? 'right' : 'left';
                    $html .= '<td align="' . $align . '">' . htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $html .= '</tr>';
            }
        }

        $html .= '</table>';
        return $html;
    }
}
